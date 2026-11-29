@extends('layouts.app')
@section('title', 'Feedback & helpdesk')
@section('subtitle', 'Messages from every merchant and from the website contact form.')

@section('content')
<div class="mb-5 grid gap-3 sm:grid-cols-3">
    @foreach (\App\Models\SupportTicket::STATUSES as $key => $label)
        <div class="card p-4"><div class="text-xs font-medium uppercase tracking-wide text-slate-500">{{ $label }}</div><div class="mt-1 text-2xl font-bold text-slate-900">{{ $counts[$key] ?? 0 }}</div></div>
    @endforeach
</div>

<div class="card overflow-hidden">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-3">
        <nav class="flex gap-1 overflow-x-auto" aria-label="Filter by status">
            @foreach (['' => 'All'] + \App\Models\SupportTicket::STATUSES as $value => $label)
                <a href="{{ route('admin.feedback', array_filter(['status' => $value, 'category' => $category])) }}" @class([
                    'whitespace-nowrap rounded-lg px-3 py-1.5 text-sm font-medium transition',
                    'bg-slate-900 text-white' => $status === $value,
                    'text-slate-600 hover:bg-slate-100' => $status !== $value,
                ])>{{ $label }}</a>
            @endforeach
        </nav>
        <form method="GET" action="{{ route('admin.feedback') }}" class="flex w-full gap-2 sm:w-auto">
            @if ($status)<input type="hidden" name="status" value="{{ $status }}">@endif
            <label class="sr-only" for="filter-category">Type of problem</label>
            <select id="filter-category" name="category" class="input py-2" data-submit-on-change>
                <option value="">All problem types</option>
                @foreach (\App\Models\SupportTicket::CATEGORIES as $key => $label)
                    <option value="{{ $key }}" @selected($category === $key)>{{ $label }}</option>
                @endforeach
            </select>
            <noscript><button class="btn btn-secondary">Filter</button></noscript>
        </form>
    </div>

    @forelse ($tickets as $ticket)
        <article class="border-b border-slate-100 p-5 last:border-0">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                <span class="font-semibold text-slate-900">{{ $ticket->categoryLabel() }}</span>
                @include('helpdesk._status')
                <span class="text-xs text-slate-500">{{ $ticket->reference() }} · {{ $ticket->created_at->format('d M Y, h:i A') }}</span>
            </div>
            <div class="mt-2 text-sm text-slate-600">
                <span class="font-medium text-slate-900">{{ $ticket->name }}</span>
                @if ($ticket->user)
                    · Merchant: {{ $ticket->user->displayName() }} ({{ $ticket->user->email }})
                @else
                    · No signed-in account
                @endif
            </div>
            <div class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-sm">
                <a href="mailto:{{ $ticket->email }}?subject={{ rawurlencode(config('app.brand_name', 'eMudra').' helpdesk '.$ticket->reference()) }}" class="inline-flex items-center gap-1.5 break-all font-medium text-brand-700 hover:underline"><x-icon name="envelope" class="w-4 h-4" /> {{ $ticket->email }}</a>
                <a href="tel:{{ preg_replace('/[^0-9+]/', '', $ticket->phone) }}" class="inline-flex items-center gap-1.5 font-medium text-brand-700 hover:underline"><x-icon name="phone" class="w-4 h-4" /> {{ $ticket->phone }}</a>
            </div>
            <p class="mt-3 whitespace-pre-line break-words rounded-lg bg-slate-50 px-4 py-3 text-sm text-slate-800">{{ $ticket->message }}</p>

            <form method="POST" action="{{ route('admin.feedback.update', $ticket) }}" class="mt-3">
                @csrf
                <label class="sr-only" for="reply-{{ $ticket->id }}">Reply to {{ $ticket->reference() }}</label>
                <textarea id="reply-{{ $ticket->id }}" name="reply" rows="2" maxlength="3000" class="input" placeholder="{{ $ticket->user ? 'Write a reply. The merchant sees it in their helpdesk.' : 'Note your answer here, and send it to them by email or phone.' }}">{{ $ticket->admin_reply }}</textarea>
                <div class="mt-2 flex flex-wrap gap-2">
                    <button name="action" value="reply" class="btn btn-sm btn-primary">{{ $ticket->user ? 'Send reply' : 'Save reply note' }}</button>
                    @if ($ticket->status === \App\Models\SupportTicket::RESOLVED)
                        <button name="action" value="reopen" class="btn btn-sm btn-secondary">Reopen</button>
                    @else
                        <button name="action" value="resolve" class="btn btn-sm btn-secondary">Mark resolved</button>
                    @endif
                </div>
            </form>
        </article>
    @empty
        <x-empty icon="chat" title="Nothing here yet" text="Helpdesk requests and feedback from merchants will appear here." />
    @endforelse
    @if ($tickets->hasPages())<div class="border-t border-slate-100 px-5 py-3">{{ $tickets->links() }}</div>@endif
</div>
@endsection
