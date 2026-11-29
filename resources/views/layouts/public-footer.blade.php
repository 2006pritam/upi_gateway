    <footer class="bg-slate-950 text-slate-400">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 py-14 grid sm:grid-cols-2 lg:grid-cols-5 gap-10">
            <div class="lg:col-span-2">
                <x-logo dark />
                <p class="mt-4 text-sm leading-relaxed max-w-sm">{{ config('app.brand_name', 'eMudra') }} is a dynamic QR and payment verification service. Not a payment aggregator — payments go directly to your own UPI account.</p>
                <div class="mt-6 flex gap-3">
                    <a href="{{ route('register') }}" class="btn btn-primary btn-sm">Get started</a>
                    <a href="{{ route('docs') }}" class="btn bg-white/10 text-white hover:bg-white/20 btn-sm">API Docs</a>
                </div>
            </div>
            <div>
                <div class="text-xs font-semibold uppercase tracking-widest text-slate-500 mb-4">Product</div>
                <ul class="space-y-3 text-sm">
                    <li><a href="{{ route('home') }}#features" class="hover:text-white transition-colors">Features</a></li>
                    <li><a href="{{ route('home') }}#pricing" class="hover:text-white transition-colors">Pricing</a></li>
                    <li><a href="{{ route('home') }}#how" class="hover:text-white transition-colors">How it works</a></li>
                    <li><a href="{{ route('docs') }}" class="hover:text-white transition-colors">API Docs</a></li>
                </ul>
            </div>
            <div>
                <div class="text-xs font-semibold uppercase tracking-widest text-slate-500 mb-4">Account</div>
                <ul class="space-y-3 text-sm">
                    <li><a href="{{ route('login') }}" class="hover:text-white transition-colors">Log in</a></li>
                    <li><a href="{{ route('register') }}" class="hover:text-white transition-colors">Request account</a></li>
                    <li><a href="{{ route('dashboard') }}" class="hover:text-white transition-colors">Dashboard</a></li>
                </ul>
            </div>
            <div>
                <div class="text-xs font-semibold uppercase tracking-widest text-slate-500 mb-4">Contact us</div>
                <ul class="space-y-3 text-sm">
                    <li><a href="{{ route('contact.show') }}" class="hover:text-white transition-colors">Helpdesk form</a></li>
                    <li><a href="mailto:{{ config('support.email') }}" class="break-all hover:text-white transition-colors">{{ config('support.email') }}</a></li>
                    <li><a href="tel:{{ config('support.phone') }}" class="hover:text-white transition-colors">{{ config('support.phone') }}</a></li>
                    <li>{{ config('support.address') }}</li>
                </ul>
            </div>
        </div>
        <div class="border-t border-slate-800 pt-5 pb-6 lg:pb-24">
            <div class="mx-auto max-w-6xl px-4 sm:px-6 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs text-slate-500">
                <span>© {{ date('Y') }} {{ config('app.brand_name', 'eMudra') }}. All rights reserved.</span>
                <span>Built with <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="inline w-4 h-4 text-red-500 align-text-bottom" aria-hidden="true"><path d="M11.645 20.91l-.007-.003-.022-.012a15.247 15.247 0 0 1-.383-.218 25.18 25.18 0 0 1-4.244-3.17C4.688 15.36 2.25 12.174 2.25 8.25 2.25 5.322 4.714 3 7.688 3A5.5 5.5 0 0 1 12 5.052 5.5 5.5 0 0 1 16.313 3c2.973 0 5.437 2.322 5.437 5.25 0 3.925-2.438 7.111-4.739 9.256a25.175 25.175 0 0 1-4.244 3.17 15.247 15.247 0 0 1-.383.219l-.022.012-.007.004-.003.001a.752.752 0 0 1-.704 0l-.003-.001Z"/></svg> for Indian merchants by <a href="https://github.com/2006pritam" target="_blank" rel="noopener" class="text-slate-400 hover:text-white transition-colors font-medium">Pritam Kumar Modak</a></span>
            </div>
        </div>
    </footer>
