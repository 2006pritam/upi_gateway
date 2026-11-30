<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\PaymentAccount;
use App\Models\User;
use App\Services\Imap\SimpleImapClient;
use App\Services\OrderService;
use App\Services\Verifiers\FamPayEmailVerifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

/** Customers paying at the same time must never block, or be mistaken for, each other. */
class PaymentCollisionTest extends TestCase
{
    use RefreshDatabase;

    private function merchant(string $provider = 'fam_email', string $upi = 'shop@fam'): User
    {
        $user = User::factory()->create();
        $user->regenerateApiCredentials();
        $this->account($user, $provider, $upi);

        return $user;
    }

    private function account(User $user, string $provider, string $upi): PaymentAccount
    {
        return $user->paymentAccounts()->create([
            'provider' => $provider, 'label' => 'Main', 'upi_id' => $upi, 'payee_name' => 'Shop',
            'is_active' => true, 'is_default' => true,
            'credentials' => ['imap_username' => 'shop@gmail.com', 'imap_password' => 'app-password'],
        ]);
    }

    private function order(User $merchant, array $data = []): Order
    {
        return app(OrderService::class)->create($merchant, ['amount' => 25] + $data);
    }

    private function upiQuery(Order $order): array
    {
        parse_str((string) parse_url($order->upiIntentUrl(), PHP_URL_QUERY), $query);

        return $query;
    }

    public function test_every_payment_gets_its_own_upi_link_even_with_the_same_note(): void
    {
        $merchant = $this->merchant('manual');
        $note = 'Java Web Development Course admission fees for 2026';
        $first = $this->order($merchant, ['note' => $note]);
        $second = $this->order($merchant, ['note' => $note]);

        $a = $this->upiQuery($first);
        $b = $this->upiQuery($second);

        $this->assertNotSame($a['tn'], $b['tn']);
        $this->assertStringStartsWith($first->order_no.' Java', $a['tn']);
        $this->assertLessThanOrEqual(50, strlen($a['tn']));
        $this->assertSame($first->order_no, $a['tr']);
        $this->assertSame($note, $first->note);
    }

    public function test_upi_note_is_just_the_order_number_without_a_note(): void
    {
        $order = $this->order($this->merchant('manual'));

        $this->assertSame($order->order_no, $this->upiQuery($order)['tn']);
    }

    public function test_a_waiting_customer_does_not_block_another_on_the_same_network(): void
    {
        $merchant = $this->merchant();
        $link = $merchant->paymentLinks()->create(['title' => 'Fee', 'amount' => 25]);

        $this->post("/p/{$link->code}")->assertRedirect();
        $first = Order::firstOrFail();
        for ($i = 0; $i < 25; $i++) {
            $this->getJson("/pay/{$first->order_no}/status")->assertOk();
        }

        $this->post("/p/{$link->code}")->assertRedirect();
        $second = Order::latest('id')->firstOrFail();
        $this->getJson("/pay/{$second->order_no}/status")->assertOk();
        $this->assertNotSame($first->payableAmount(), $second->payableAmount());
    }

    public function test_each_payment_url_still_has_its_own_limit(): void
    {
        $merchant = $this->merchant();
        $busy = $this->order($merchant);
        $other = $this->order($merchant);

        for ($i = 0; $i < 40; $i++) {
            $this->getJson("/pay/{$busy->order_no}/status")->assertOk();
        }

        $this->getJson("/pay/{$busy->order_no}/status")->assertTooManyRequests();
        $this->getJson("/pay/{$other->order_no}/status")->assertOk();
    }

    public function test_one_address_cannot_create_unlimited_orders(): void
    {
        $link = $this->merchant('manual')->paymentLinks()->create(['title' => 'Fee', 'amount' => 25]);

        for ($i = 0; $i < 30; $i++) {
            $this->post("/p/{$link->code}")->assertRedirect();
        }

        $this->post("/p/{$link->code}")->assertTooManyRequests();
    }

    public function test_merchants_sharing_a_upi_id_never_get_the_same_amount(): void
    {
        $first = $this->order($this->merchant('fam_email', 'shared@fam'));
        $second = $this->order($this->merchant('fampay_email', 'Shared@FAM'));
        $elsewhere = $this->order($this->merchant('fam_email', 'other@fam'));

        $this->assertSame('25.00', $first->payableAmount());
        $this->assertSame('25.01', $second->payableAmount());
        $this->assertSame('25.00', $elsewhere->payableAmount());
    }

    public function test_hand_confirmed_amount_is_held_until_its_alert_is_stale(): void
    {
        $merchant = $this->merchant();
        $first = $this->order($merchant);
        app(OrderService::class)->markPaid($first, '412345678901', null, [], 'manual');

        $this->assertSame('25.01', $this->order($merchant)->payableAmount());

        $this->travel(11)->minutes();
        $this->assertSame('25.00', $this->order($merchant)->payableAmount());
    }

    public function test_automatically_confirmed_amount_is_free_at_once(): void
    {
        $merchant = $this->merchant();
        $first = $this->order($merchant);
        app(OrderService::class)->markPaid($first, '412345678901', 'mail-1@famapp.in', [], 'email');

        $this->assertSame('25.00', $this->order($merchant)->payableAmount());
    }

    public function test_alert_naming_another_order_does_not_pay_this_one(): void
    {
        $merchant = $this->merchant('fampay_email');
        $waiting = $this->order($merchant);
        $other = $this->order($merchant);

        $imap = Mockery::mock(SimpleImapClient::class);
        $imap->shouldReceive('fetchRecentFromSender')->andReturn([[
            'seq' => 1,
            'headers' => "From: FamApp <no-reply@famapp.in>\r\nSubject: Money received\r\nDate: ".now()->toRfc2822String()
                ."\r\nMessage-ID: <m-9@famapp.in>\r\nAuthentication-Results: mx.google.com; dkim=pass header.i=@famapp.in; spf=pass\r\n",
            'body' => "You received ₹{$waiting->payableAmount()} via UPI. Note: {$other->order_no}. UPI Ref No: 432512345678.",
        ]]);

        $this->assertFalse((new FamPayEmailVerifier($imap))->check($waiting->load('paymentAccount'))->paid);
    }
}
