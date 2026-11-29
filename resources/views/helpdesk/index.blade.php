@extends('layouts.app')
@section('title', 'Helpdesk')
@section('subtitle', 'Report a problem or send feedback to the admin.')

@section('content')
<div class="grid items-start gap-6 lg:grid-cols-3">
    <div class="card p-5 sm:p-6 lg:col-span-2">
        <h2 class="mb-4 font-semibold text-slate-900">New request</h2>
        @include('helpdesk._form', ['action' => route('helpdesk.store')])
    </div>
    <div class="card p-5 sm:p-6">
        <h2 class="mb-4 font-semibold text-slate-900">Contact us</h2>
        @include('helpdesk._details')
    </div>
</div>

<div class="card mt-6 overflow-hidden">
    <div class="card-header"><h2 class="card-title">My requests</h2></div>
    @forelse ($tickets as $ticket)
        <article class="border-b border-slate-100 p-5 last:border-0">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                <span class="font-semibold text-slate-900">{{ $ticket->categoryLabel() }}</span>
                @include('helpdesk._status')
                <span class="text-xs text-slate-500">{{ $ticket->reference() }} · {{ $ticket->created_at->format('d M Y, h:i A') }}</span>
            </div>
            <p class="mt-2 whitespace-pre-line break-words text-sm text-slate-700">{{ $ticket->message }}</p>
            @if ($ticket->admin_reply)
                <div class="mt-3 rounded-lg bg-indigo-50 px-4 py-3 text-sm text-indigo-950">
                    <div class="text-xs font-semibold uppercase tracking-wide text-indigo-700">Admin reply · {{ $ticket->replied_at?->format('d M Y, h:i A') }}</div>
                    <p class="mt-1 whitespace-pre-line break-words">{{ $ticket->admin_reply }}</p>
                </div>
            @endif
        </article>
    @empty
        <x-empty icon="chat" title="No requests yet" text="Messages you send appear here, with the admin's reply." />
    @endforelse
    @if ($tickets->hasPages())<div class="border-t border-slate-100 px-5 py-3">{{ $tickets->links() }}</div>@endif
</div>
@endsection
