<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Clerk\ClerkClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Turns a Clerk sign-in into the same Laravel session the password login makes, so
 * every middleware, role and subscription rule keeps working unchanged.
 */
class ClerkAuthController extends Controller
{
    public function login(Request $request, ClerkClient $clerk)
    {
        abort_unless($clerk->enabled(), 404);

        $data = $request->validate([
            'token' => ['required', 'string', 'max:4096'],
            'intent' => ['nullable', 'in:login,confirm'],
        ]);

        try {
            $claims = $clerk->verify($data['token']);
            $profile = $clerk->profile($claims['sub']);
        } catch (RuntimeException $e) {
            report($e);

            return response()->json(['message' => 'We could not verify your sign-in. Please try again.'], 401);
        }

        // Re-verification for sensitive admin pages: must be the person already logged in.
        if (($data['intent'] ?? 'login') === 'confirm') {
            $current = $request->user();
            if (! $current || ($current->clerk_user_id !== $profile['id'] && strcasecmp($current->email, $profile['email']) !== 0)) {
                return response()->json(['message' => 'Please sign in with the account you are logged in with.'], 403);
            }
            $request->session()->put('auth.password_confirmed_at', time());
            $request->session()->regenerate();

            return response()->json(['redirect' => redirect()->intended(route('dashboard'))->getTargetUrl()]);
        }

        $user = $this->resolveUser($profile);

        if (! $user->is_active) {
            return response()->json(['message' => 'Your account has been disabled.'], 403);
        }

        Auth::login($user, true);
        $request->session()->regenerate();
        // A fresh Clerk sign-in counts as a recent password confirmation for admin pages.
        $request->session()->put('auth.password_confirmed_at', time());

        return response()->json([
            'redirect' => $user->hasSubscriptionAccess()
                ? redirect()->intended(route('dashboard'))->getTargetUrl()
                : route('subscription.show'),
        ]);
    }

    /** @param  array{id: string, email: string, name: string}  $profile */
    private function resolveUser(array $profile): User
    {
        $user = User::where('clerk_user_id', $profile['id'])->first();
        if ($user) {
            return $user;
        }

        // Existing account with the same (Clerk-verified) e-mail: link it, keep its data.
        $user = User::whereRaw('LOWER(email) = ?', [$profile['email']])->first();
        if ($user) {
            if ($user->clerk_user_id !== null && $user->clerk_user_id !== $profile['id']) {
                abort(403, 'This e-mail is linked to another sign-in.');
            }
            $user->forceFill(['clerk_user_id' => $profile['id']])->save();

            return $user;
        }

        // New person: same rules as the sign-up form. They wait for admin approval.
        $user = new User([
            'name' => Str::limit($profile['name'], 100, ''),
            'business_name' => Str::limit($profile['name'], 100, ''),
            'email' => $profile['email'],
            'password' => Str::random(48),
            'role' => 'merchant',
            'is_active' => true,
            'subscription_status' => User::SUBSCRIPTION_PENDING,
            'subscription_requested_plan' => 'monthly',
        ]);
        $user->forceFill(['clerk_user_id' => $profile['id']])->save();

        return $user;
    }
}
