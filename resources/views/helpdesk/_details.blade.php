<ul class="space-y-4 text-sm">
    @foreach ([
        ['envelope', 'Email', config('support.email'), 'mailto:'.config('support.email')],
        ['phone', 'Phone', config('support.phone'), 'tel:'.config('support.phone')],
        ['map-pin', 'Address', config('support.address'), null],
    ] as [$icon, $label, $value, $href])
        <li class="flex items-start gap-3">
            <span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-brand-50 text-brand-600"><x-icon :name="$icon" class="w-5 h-5" /></span>
            <span class="min-w-0">
                <span class="block text-xs font-medium uppercase tracking-wide text-slate-500">{{ $label }}</span>
                @if ($href)
                    <a href="{{ $href }}" class="break-all font-semibold text-slate-900 hover:text-brand-700">{{ $value }}</a>
                @else
                    <span class="font-semibold text-slate-900">{{ $value }}</span>
                @endif
            </span>
        </li>
    @endforeach
</ul>
