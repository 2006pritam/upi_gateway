<?php

namespace App\Http\Controllers;

use App\Models\SupportTicket;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class HelpdeskController extends Controller
{
    /** Public "Contact us" page. */
    public function contact()
    {
        return view('helpdesk.contact');
    }

    /** The helpdesk inside the merchant dashboard: new request and past requests. */
    public function index(Request $request)
    {
        if ($request->user()->isAdmin()) {
            return redirect()->route('admin.feedback');
        }

        return view('helpdesk.index', [
            'tickets' => SupportTicket::where('user_id', $request->user()->id)->latest('id')->paginate(10),
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $page = $request->routeIs('helpdesk.store') ? 'helpdesk.index' : 'contact.show';

        // Hidden field that people never see; form-filling bots do. Pretend it worked.
        if ($request->filled('website')) {
            return redirect()->route($page)->with('status', 'Your message has been sent.');
        }

        $data = $request->validate([
            'name' => [$user ? 'nullable' : 'required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:255'],
            // 10 to 15 digits, optionally with a leading + and spaces or dashes.
            'phone' => ['required', 'string', 'max:32', 'regex:/^\+?(?:[0-9][ -]?){9,14}[0-9]$/'],
            'category' => ['required', 'string', Rule::in(array_keys(SupportTicket::CATEGORIES))],
            'message' => ['required', 'string', 'min:10', 'max:3000'],
        ], [
            'phone.regex' => 'Enter a phone number with 10 to 15 digits.',
            'category.required' => 'Choose the type of problem.',
        ]);

        $ticket = SupportTicket::create([
            ...$data,
            'user_id' => $user?->id,
            'name' => $user ? $user->name : $data['name'],
        ]);

        return redirect()->route($page)->with('status', $user
            ? "Your request {$ticket->reference()} has been sent. The reply will appear in your helpdesk."
            : "Your message {$ticket->reference()} has been sent. We will contact you by email or phone.");
    }
}
