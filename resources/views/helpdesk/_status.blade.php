<span @class([
    'rounded-full px-2 py-0.5 text-xs font-medium',
    'bg-amber-50 text-amber-800' => $ticket->status === \App\Models\SupportTicket::OPEN,
    'bg-sky-50 text-sky-800' => $ticket->status === \App\Models\SupportTicket::REPLIED,
    'bg-emerald-50 text-emerald-800' => $ticket->status === \App\Models\SupportTicket::RESOLVED,
])>{{ \App\Models\SupportTicket::STATUSES[$ticket->status] ?? $ticket->status }}</span>
