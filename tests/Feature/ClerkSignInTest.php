<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ClerkSignInTest extends TestCase
{
    use RefreshDatabase;

    private const HOST = 'demo-app-12.clerk.accounts.dev';

    private $key;

    private string $kid = 'ins_test_key';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config([
            'services.clerk.publishable_key' => 'pk_test_'.base64_encode(self::HOST.'$'),
            'services.clerk.secret_key' => 'sk_test_secret',
        ]);
        $this->key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    }

    private function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    private function token(array $claims = [], ?string $kid = null): string
    {
        $claims += ['sub' => 'user_abc', 'iss' => 'https://'.self::HOST, 'exp' => time() + 60, 'nbf' => time() - 5, 'azp' => config('app.url')];
        $head = $this->b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT', 'kid' => $kid ?? $this->kid]));
        $body = $this->b64(json_encode($claims));
        openssl_sign("$head.$body", $sig, $this->key, OPENSSL_ALGO_SHA256);

        return "$head.$body.".$this->b64($sig);
    }

    private function fakeClerk(string $email = 'ravi@example.com', string $status = 'verified', string $first = 'Ravi'): void
    {
        $details = openssl_pkey_get_details($this->key);
        Http::fake([
            self::HOST.'/.well-known/jwks.json' => Http::response(['keys' => [[
                'kty' => 'RSA', 'kid' => $this->kid, 'alg' => 'RS256', 'use' => 'sig',
                'n' => $this->b64($details['rsa']['n']), 'e' => $this->b64($details['rsa']['e']),
            ]]]),
            'api.clerk.com/v1/users/*' => Http::response([
                'id' => 'user_abc', 'first_name' => $first, 'last_name' => 'Kumar',
                'primary_email_address_id' => 'idn_1',
                'email_addresses' => [['id' => 'idn_1', 'email_address' => $email, 'verification' => ['status' => $status]]],
            ]),
        ]);
    }

    private function signIn(?string $token = null, string $intent = 'login')
    {
        return $this->postJson('/auth/clerk', ['token' => $token ?? $this->token(), 'intent' => $intent]);
    }

    public function test_login_page_is_clerk_only(): void
    {
        $response = $this->get('/login')->assertOk()
            ->assertSee('id="clerk-auth"', false)->assertDontSee('name="password"', false);
        $this->get('/register')->assertOk()->assertSee('data-mode="signup"', false)->assertDontSee('name="password"', false);
        $csp = $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString('script-src \'self\' \'nonce-', $csp);
        $this->assertStringContainsString('https://'.self::HOST, $csp);
    }

    public function test_without_clerk_keys_the_page_says_sign_in_is_not_set_up(): void
    {
        config(['services.clerk.publishable_key' => null, 'services.clerk.secret_key' => null]);

        $response = $this->get('/login')->assertOk()->assertDontSee('id="clerk-auth"', false)->assertSee('not set up');
        $this->assertStringNotContainsString('clerk', (string) $response->headers->get('Content-Security-Policy'));
        $this->signIn()->assertNotFound();
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_clerk_scripts_are_not_allowed_on_other_pages(): void
    {
        $this->assertStringNotContainsString('clerk', (string) $this->get('/')->headers->get('Content-Security-Policy'));
    }

    public function test_existing_merchant_is_matched_by_verified_email_and_keeps_data(): void
    {
        $this->fakeClerk();
        $user = User::factory()->create(['email' => 'Ravi@Example.com', 'subscription_status' => User::SUBSCRIPTION_ACTIVE, 'subscription_expires_at' => now()->addMonth()]);

        $this->signIn()->assertOk()->assertJson(['redirect' => route('dashboard')]);

        $this->assertAuthenticatedAs($user);
        $this->assertSame('user_abc', $user->fresh()->clerk_user_id);
        $this->assertSame(1, User::count());
        $this->get('/dashboard')->assertOk();
    }

    public function test_admin_keeps_the_admin_role_and_reaches_admin_pages(): void
    {
        $this->fakeClerk('owner@example.com');
        $admin = User::factory()->create(['email' => 'owner@example.com']);
        $admin->forceFill(['role' => 'admin'])->save();

        $this->signIn()->assertOk();

        $this->get('/admin/merchants')->assertOk();   // no password re-confirmation needed right after Clerk sign-in
    }

    public function test_returning_clerk_user_is_found_by_clerk_id_even_if_email_changed(): void
    {
        $this->fakeClerk('new-address@example.com');
        $user = User::factory()->create(['email' => 'old@example.com', 'subscription_status' => User::SUBSCRIPTION_ACTIVE, 'subscription_expires_at' => now()->addMonth()]);
        $user->forceFill(['clerk_user_id' => 'user_abc'])->save();

        $this->signIn()->assertOk();

        $this->assertAuthenticatedAs($user);
        $this->assertSame(1, User::count());
    }

    public function test_new_person_gets_a_merchant_account_waiting_for_approval(): void
    {
        $this->fakeClerk('fresh@example.com');

        $this->signIn()->assertOk()->assertJson(['redirect' => route('subscription.show')]);

        $user = User::where('email', 'fresh@example.com')->firstOrFail();
        $this->assertSame('merchant', $user->role);
        $this->assertSame(User::SUBSCRIPTION_PENDING, $user->subscription_status);
        $this->assertSame('user_abc', $user->clerk_user_id);
        $this->get('/dashboard')->assertRedirect(route('subscription.show'));
    }

    public function test_disabled_account_cannot_sign_in(): void
    {
        $this->fakeClerk();
        User::factory()->create(['email' => 'ravi@example.com', 'is_active' => false]);

        $this->signIn()->assertForbidden();
        $this->assertGuest();
    }

    public function test_unverified_clerk_email_is_refused_so_nobody_can_take_over_an_account(): void
    {
        $this->fakeClerk('ravi@example.com', 'unverified');
        User::factory()->create(['email' => 'ravi@example.com']);

        $this->signIn()->assertUnauthorized();
        $this->assertGuest();
    }

    public function test_email_linked_to_a_different_clerk_user_is_refused(): void
    {
        $this->fakeClerk();
        $user = User::factory()->create(['email' => 'ravi@example.com']);
        $user->forceFill(['clerk_user_id' => 'user_other'])->save();

        $this->signIn()->assertForbidden();
        $this->assertGuest();
    }

    public function test_forged_expired_and_foreign_tokens_are_refused(): void
    {
        $this->fakeClerk();
        User::factory()->create(['email' => 'ravi@example.com']);

        $parts = explode('.', $this->token());
        $forged = $parts[0].'.'.$this->b64(json_encode(['sub' => 'user_abc', 'iss' => 'https://'.self::HOST, 'exp' => time() + 60])).'.'.$parts[2];

        foreach ([
            'forged payload' => $forged,
            'expired' => $this->token(['exp' => time() - 120]),
            'wrong issuer' => $this->token(['iss' => 'https://evil.example.com']),
            'other website' => $this->token(['azp' => 'https://evil.example.com']),
            'unknown key' => $this->token([], 'other_kid'),
            'not a token' => 'abc.def',
        ] as $label => $token) {
            $this->signIn($token)->assertUnauthorized();
            $this->assertGuest();
        }
    }

    public function test_admin_reconfirmation_accepts_only_the_logged_in_person(): void
    {
        $this->fakeClerk('owner@example.com');
        $admin = User::factory()->create(['email' => 'owner@example.com']);
        $admin->forceFill(['role' => 'admin'])->save();

        $this->actingAs($admin)->signIn(null, 'confirm')->assertOk();
        $this->assertNotNull(session('auth.password_confirmed_at'));

        $this->flushSession();
        $other = User::factory()->create(['email' => 'someone@else.com']);
        $this->actingAs($other)->signIn(null, 'confirm')->assertForbidden();
        $this->assertNull(session('auth.password_confirmed_at'));
    }

    public function test_the_old_password_login_and_sign_up_are_gone(): void
    {
        $user = User::factory()->create(['email' => 'pw@example.com', 'password' => 'password-12345']);

        $this->post('/login', ['email' => 'pw@example.com', 'password' => 'password-12345'])->assertStatus(405);
        $this->post('/register', ['name' => 'X', 'email' => 'x@example.com', 'password' => 'password-12345', 'password_confirmation' => 'password-12345', 'plan' => 'monthly'])->assertStatus(405);
        $this->actingAs($user)->post('/confirm-password', ['password' => 'password-12345'])->assertStatus(405);
        $this->actingAs($user)->get('/settings/password')->assertNotFound();
        $this->assertDatabaseMissing('users', ['email' => 'x@example.com']);
    }

    public function test_logging_out_asks_the_login_page_to_end_the_clerk_session_too(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/logout')->assertRedirect(route('login', ['signed_out' => 1]));
        $this->get('/login?signed_out=1')->assertSee('data-signed-out="1"', false);
    }
}
