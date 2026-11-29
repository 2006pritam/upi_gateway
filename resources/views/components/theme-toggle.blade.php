@props(['placement' => 'floating'])
{{--
    placement="header": icon button inside a page's top bar, phones and tablets only.
    placement="floating" (default): labelled pill pinned bottom-right on desktop. Below the
    lg breakpoint it is an icon button in the top-right corner that scrolls away with the
    page, so it never sits on top of content; it is hidden when the page has a header one.
--}}
@php $inHeader = $placement === 'header'; @endphp
<button type="button" {{ $attributes->class([
    'site-theme-toggle inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-full border border-slate-200 bg-white text-sm font-semibold text-slate-700 transition hover:bg-slate-50 focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2',
    'theme-toggle-header lg:hidden' => $inHeader,
    'theme-toggle-floating absolute top-3 right-3 z-20 shadow-md lg:fixed lg:top-auto lg:bottom-6 lg:right-6 lg:z-[60] lg:h-auto lg:w-auto lg:gap-2 lg:px-3 lg:py-2.5 lg:shadow-lg' => ! $inHeader,
]) }} data-theme-toggle aria-label="Switch to dark mode" aria-pressed="false" title="Switch to dark mode">
    <span class="grid h-7 w-7 place-items-center rounded-full bg-brand-50 text-brand-700">
        <svg data-theme-moon class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.2 15.2A8.5 8.5 0 0 1 8.8 3.8 8.5 8.5 0 1 0 20.2 15.2Z"/></svg>
        <svg data-theme-sun class="hidden h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M4.93 4.93l1.42 1.42m11.3 11.3 1.42 1.42M2 12h2m16 0h2M4.93 19.07l1.42-1.42m11.3-11.3 1.42-1.42"/></svg>
    </span>
    @unless ($inHeader)<span data-theme-label class="hidden lg:inline">Dark mode</span>@endunless
</button>
