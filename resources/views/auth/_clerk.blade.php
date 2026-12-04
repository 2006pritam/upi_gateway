@php $clerk = app(\App\Services\Clerk\ClerkClient::class); @endphp
@if ($clerk->enabled())
    <div id="clerk-auth" class="mb-6"
         data-host="{{ $clerk->frontendHost() }}" data-key="{{ $clerk->publishableKey() }}"
         data-url="{{ route('clerk.login') }}" data-intent="{{ $intent ?? 'login' }}" data-mode="{{ $mode ?? 'signin' }}"
         @if (request()->boolean('signed_out')) data-signed-out="1" @endif>
        <div data-clerk-box class="flex justify-center"></div>
        <p data-clerk-loading class="text-center text-sm text-slate-500">Loading secure sign-in…</p>
        <p data-clerk-note hidden class="mt-3 text-center text-sm text-red-600" role="alert"></p>
        @if (($intent ?? 'login') === 'login')
            <p class="mt-3 text-center text-sm text-slate-500">
                <button type="button" data-clerk-switch="signup" class="font-semibold text-brand-600 hover:text-brand-700">New here? Create an account</button>
                <button type="button" data-clerk-switch="signin" hidden class="font-semibold text-brand-600 hover:text-brand-700">Already have an account? Sign in</button>
            </p>
        @endif
        <div class="relative my-6 text-center text-xs uppercase tracking-wide text-slate-400"><span class="relative bg-white px-3">{{ $divider ?? 'or use your password' }}</span><span class="absolute inset-x-0 top-1/2 -z-0 border-t border-slate-200"></span></div>
    </div>
    <script src="{{ asset('js/clerk-auth.js') }}" defer></script>
@endif
