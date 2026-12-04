@php $clerk = app(\App\Services\Clerk\ClerkClient::class); @endphp
@if (! $clerk->enabled())
    @include('auth._clerk-missing')
@else
    <div id="clerk-auth"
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
    </div>
    <script src="{{ asset('js/clerk-auth.js') }}?v={{ @filemtime(public_path('js/clerk-auth.js')) }}" defer></script>
@endif
