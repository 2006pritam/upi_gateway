<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SupportTicket;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The admin's view of every helpdesk request and feedback message. */
class FeedbackController extends Controller
{
    public function index(Request $request)
    {
        $status = (string) $request->query('status', '');
        $category = (string) $request->query('category', '');

        $tickets = SupportTicket::with('user')
            ->when(isset(SupportTicket::STATUSES[$status]), fn ($q) => $q->where('status', $status))
            ->when(isset(SupportTicket::CATEGORIES[$category]), fn ($q) => $q->where('category', $category))
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('admin.feedback', [
            'tickets' => $tickets,
            'status' => $status,
            'category' => $category,
            'counts' => SupportTicket::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
        ]);
    }

    public function update(Request $request, SupportTicket $ticket)
    {
        $data = $request->validate([
            'reply' => ['nullable', 'string', 'max:3000', 'required_if:action,reply'],
            'action' => ['required', Rule::in(['reply', 'resolve', 'reopen'])],
        ], ['reply.required_if' => 'Write a reply first.']);

        $changes = ['status' => [
            'reply' => SupportTicket::REPLIED,
            'resolve' => SupportTicket::RESOLVED,
            'reopen' => SupportTicket::OPEN,
        ][$data['action']]];

        $reply = trim((string) ($data['reply'] ?? ''));

        if ($reply !== '' && $reply !== $ticket->admin_reply) {
            $changes += ['admin_reply' => $reply, 'replied_at' => now()];
        }

        $ticket->forceFill($changes)->save();

        $done = ['reply' => 'Reply saved', 'resolve' => 'Marked as resolved', 'reopen' => 'Reopened'][$data['action']];

        return back()->with('status', "{$done}: {$ticket->reference()}.");
    }
}
