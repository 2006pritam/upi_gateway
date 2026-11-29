{{-- Shared by the public contact page and the merchant helpdesk. --}}
@php $sender = auth()->user(); @endphp
<form method="POST" action="{{ $action }}" class="space-y-4">
    @csrf
    <div class="hidden" aria-hidden="true">
        <label for="f-website">Leave this empty</label>
        <input id="f-website" type="text" name="website" tabindex="-1" autocomplete="off">
    </div>

    @guest
        <div>
            <label for="f-name" class="label">Your name</label>
            <input id="f-name" type="text" name="name" value="{{ old('name') }}" class="input" maxlength="100" required autocomplete="name">
        </div>
    @endguest

    <div>
        <label for="f-category" class="label">Type of problem</label>
        <select id="f-category" name="category" class="input py-2.5" required>
            <option value="" disabled @selected(! old('category'))>Select a problem area</option>
            @foreach (\App\Models\SupportTicket::CATEGORIES as $key => $label)
                <option value="{{ $key }}" @selected(old('category') === $key)>{{ $label }}</option>
            @endforeach
        </select>
    </div>

    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <label for="f-email" class="label">Email ID</label>
            <input id="f-email" type="email" name="email" value="{{ old('email', $sender?->email) }}" class="input" maxlength="255" required autocomplete="email" placeholder="you@gmail.com">
        </div>
        <div>
            <label for="f-phone" class="label">Phone number</label>
            <input id="f-phone" type="tel" name="phone" value="{{ old('phone', $sender?->phone) }}" class="input" maxlength="32" required autocomplete="tel" placeholder="+91 98765 43210">
        </div>
    </div>

    <div>
        <label for="f-message" class="label">Describe the problem</label>
        <textarea id="f-message" name="message" rows="5" class="input" minlength="10" maxlength="3000" required placeholder="What happened? For payment problems, include the order number or UTR.">{{ old('message') }}</textarea>
        <p class="help">Never share your UPI PIN, OTP or password.</p>
    </div>

    <button class="btn btn-primary w-full sm:w-auto"><x-icon name="envelope" class="w-4 h-4" /> Send message</button>
</form>
