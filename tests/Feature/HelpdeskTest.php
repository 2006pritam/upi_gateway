<?php

namespace Tests\Feature;

use App\Models\SupportTicket;
use App\Models\User;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HelpdeskTest extends TestCase
{
    use RefreshDatabase;

    private function message(array $over = []): array
    {
        return $over + [
            'name' => 'Visitor',
            'category' => 'payment',
            'email' => 'visitor@example.test',
            'phone' => '+91 90646 62830',
            'message' => 'I paid but the order still shows pending.',
        ];
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    private function actingFresh(User $user): static
    {
        $this->flushSession(); // switching users in one test session would otherwise trip AuthenticateSession

        return $this->actingAs($user);
    }

    public function test_contact_page_shows_the_contact_details_and_problem_types(): void
    {
        $page = $this->get(route('contact.show'))->assertOk()
            ->assertSee('modakpritam06@gmail.com')->assertSee('+919064662830')
            ->assertSee('Kalna, Purba Bardhaman, 713434');

        foreach (SupportTicket::CATEGORIES as $label) {
            $page->assertSee($label);
        }
    }

    public function test_home_page_credits_pritam_and_links_to_contact(): void
    {
        $this->get(route('home'))->assertOk()
            ->assertSee('Pritam Kumar Modak')->assertSee('https://github.com/2006pritam', false)
            ->assertDontSee('Mayank')->assertDontSee('mynkdev')
            ->assertSee(route('contact.show'), false)->assertSee('Kalna, Purba Bardhaman, 713434');
    }

    public function test_a_visitor_can_send_a_message(): void
    {
        $this->post(route('contact.store'), $this->message())
            ->assertRedirect(route('contact.show'))->assertSessionHasNoErrors();

        $ticket = SupportTicket::sole();
        $this->assertNull($ticket->user_id);
        $this->assertSame('Visitor', $ticket->name);
        $this->assertSame('payment', $ticket->category);
        $this->assertSame(SupportTicket::OPEN, $ticket->status);
        $this->get(route('contact.show'))->assertSee($ticket->reference());
    }

    public function test_incomplete_or_invalid_messages_are_rejected(): void
    {
        $bad = [
            'name' => '', 'category' => 'nonsense', 'email' => 'not-an-email', 'message' => 'short',
        ];
        $this->post(route('contact.store'), $bad + ['phone' => '12345'])
            ->assertSessionHasErrors(['name', 'category', 'email', 'phone', 'message']);

        foreach (['', 'call me', '9064662830<script>', str_repeat('9', 20)] as $phone) {
            $this->post(route('contact.store'), $this->message(['phone' => $phone]))->assertSessionHasErrors('phone');
        }

        $this->assertDatabaseCount('support_tickets', 0);
    }

    public function test_bots_filling_the_hidden_field_are_ignored(): void
    {
        $this->post(route('contact.store'), $this->message(['website' => 'http://spam.test']))->assertSessionHasNoErrors();

        $this->assertDatabaseCount('support_tickets', 0);
    }

    public function test_sending_is_rate_limited(): void
    {
        foreach (range(1, 5) as $i) {
            $this->post(route('contact.store'), $this->message())->assertRedirect();
        }

        $this->post(route('contact.store'), $this->message())->assertStatus(429);
        $this->assertDatabaseCount('support_tickets', 5);
    }

    public function test_a_merchant_sends_from_the_dashboard_and_sees_only_their_own_requests(): void
    {
        $merchant = User::factory()->create(['email' => 'shop@example.test', 'phone' => '9876543210', 'name' => 'Real Owner']);
        $other = User::factory()->create();
        SupportTicket::create($this->message(['user_id' => $other->id, 'message' => 'Another merchant private note']));
        // A visitor typing this merchant's email must not appear in their helpdesk.
        $this->post(route('contact.store'), $this->message(['email' => 'shop@example.test', 'message' => 'Pretending to be the shop']));

        $this->actingFresh($merchant)->get(route('helpdesk.index'))->assertOk()
            ->assertSee('shop@example.test')->assertSee('9876543210')
            ->assertSee('Helpdesk')->assertSee('No requests yet')
            ->assertDontSee('Another merchant private note')->assertDontSee('Pretending to be the shop');

        $this->post(route('helpdesk.store'), $this->message(['name' => 'Someone else', 'user_id' => $other->id, 'status' => 'resolved', 'admin_reply' => 'forged']))
            ->assertRedirect(route('helpdesk.index'))->assertSessionHasNoErrors();

        $ticket = SupportTicket::latest('id')->first();
        $this->assertSame($merchant->id, $ticket->user_id);
        $this->assertSame('Real Owner', $ticket->name);
        $this->assertSame(SupportTicket::OPEN, $ticket->status);
        $this->assertNull($ticket->admin_reply);
        $this->get(route('helpdesk.index'))->assertSee($ticket->reference())->assertDontSee('Another merchant private note');
    }

    public function test_merchants_without_a_running_plan_can_still_use_the_helpdesk(): void
    {
        $states = [
            User::SUBSCRIPTION_PENDING, User::SUBSCRIPTION_PAYMENT_DUE,
            User::SUBSCRIPTION_EXPIRED, User::SUBSCRIPTION_REJECTED,
        ];

        foreach ($states as $state) {
            $merchant = User::factory()->create(['subscription_status' => $state, 'subscription_expires_at' => null]);

            $this->actingFresh($merchant)->get(route('subscription.show'))->assertSee('Open helpdesk');
            $this->get(route('helpdesk.index'))->assertOk()->assertSee('My plan')
                ->assertDontSee('New payment link')->assertDontSee(route('orders.index'), false);
            $this->post(route('helpdesk.store'), $this->message(['category' => 'billing']))->assertSessionHasNoErrors();
            // The helpdesk does not open anything else.
            $this->get(route('dashboard'))->assertRedirect(route('subscription.show'));
        }

        $this->assertDatabaseCount('support_tickets', 4);
    }

    public function test_disabled_and_signed_out_people_cannot_use_the_dashboard_helpdesk(): void
    {
        $this->get(route('helpdesk.index'))->assertRedirect(route('login'));
        $this->post(route('helpdesk.store'), $this->message())->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create(['is_active' => false]))
            ->post(route('helpdesk.store'), $this->message())->assertRedirect(route('login'));
        $this->assertDatabaseCount('support_tickets', 0);
    }

    public function test_only_the_admin_can_see_and_answer_all_feedback(): void
    {
        $merchant = User::factory()->create();
        $ticket = SupportTicket::create($this->message(['user_id' => $merchant->id]));

        $this->get(route('admin.feedback'))->assertRedirect(route('login'));
        $this->withoutMiddleware(RequirePassword::class);
        $this->actingFresh($merchant)->get(route('admin.feedback'))->assertForbidden();
        $this->post(route('admin.feedback.update', $ticket), ['action' => 'resolve'])->assertForbidden();
        $this->assertSame(SupportTicket::OPEN, $ticket->refresh()->status);
        $this->get(route('dashboard'))->assertDontSee('Feedback &amp; helpdesk', false);
    }

    public function test_admin_sees_every_merchant_message_and_the_open_count(): void
    {
        $first = User::factory()->create(['business_name' => 'First Shop']);
        $second = User::factory()->create(['business_name' => 'Second Shop']);
        SupportTicket::create($this->message(['user_id' => $first->id, 'message' => 'Message from first shop', 'category' => 'feedback']));
        SupportTicket::create($this->message(['user_id' => $second->id, 'message' => 'Message from second shop', 'phone' => '+91 90000-11111']));
        SupportTicket::create($this->message(['message' => '<script>alert(1)</script> from a visitor']));

        $this->withoutMiddleware(RequirePassword::class);
        $this->actingFresh($this->admin())->get(route('admin.feedback'))->assertOk()
            ->assertSee('First Shop')->assertSee('Second Shop')->assertSee('No signed-in account')
            ->assertSee('Message from first shop')->assertSee('Message from second shop')
            ->assertSee('mailto:visitor@example.test', false)->assertSee('tel:+919000011111', false)
            ->assertSee('title="Open helpdesk requests">3<', false)
            ->assertDontSee('<script>alert(1)</script>', false);

        $this->get(route('admin.feedback', ['category' => 'feedback']))
            ->assertSee('Message from first shop')->assertDontSee('Message from second shop');
        $this->get(route('admin.feedback', ['status' => 'resolved']))->assertSee('Nothing here yet');
        $this->get(route('admin.feedback', ['status' => 'bogus', 'category' => 'bogus']))->assertOk()->assertSee('Message from second shop');
        $this->get(route('helpdesk.index'))->assertRedirect(route('admin.feedback'));
    }

    public function test_admin_reply_reaches_the_merchant_and_tickets_can_be_resolved_and_reopened(): void
    {
        $merchant = User::factory()->create();
        $ticket = SupportTicket::create($this->message(['user_id' => $merchant->id]));
        $this->withoutMiddleware(RequirePassword::class);
        $this->actingFresh($this->admin());

        $this->post(route('admin.feedback.update', $ticket), ['action' => 'reply', 'reply' => ''])->assertSessionHasErrors('reply');
        $this->post(route('admin.feedback.update', $ticket), ['action' => 'delete'])->assertSessionHasErrors('action');

        $this->post(route('admin.feedback.update', $ticket), ['action' => 'reply', 'reply' => 'We verified your payment.'])->assertSessionHasNoErrors();
        $ticket->refresh();
        $this->assertSame(SupportTicket::REPLIED, $ticket->status);
        $this->assertNotNull($ticket->replied_at);

        $this->post(route('admin.feedback.update', $ticket), ['action' => 'resolve'])->assertSessionHasNoErrors();
        $this->assertSame(SupportTicket::RESOLVED, $ticket->refresh()->status);
        $this->assertSame('We verified your payment.', $ticket->admin_reply);

        $this->actingFresh($merchant)->get(route('helpdesk.index'))->assertSee('We verified your payment.')->assertSee('Resolved');

        $this->actingFresh($this->admin())->post(route('admin.feedback.update', $ticket), ['action' => 'reopen']);
        $this->assertSame(SupportTicket::OPEN, $ticket->refresh()->status);
    }
}
