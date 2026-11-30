<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Admin and merchant payment URLs are told apart by how their order numbers start. */
class OrderNumberPrefixTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role = 'merchant'): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role])->save();
        $user->paymentAccounts()->create([
            'provider' => 'manual', 'label' => 'Main', 'upi_id' => 'shop@upi', 'payee_name' => 'Shop',
            'is_active' => true, 'is_default' => true,
        ]);

        return $user;
    }

    private function order(User $user, string $environment = Order::LIVE): Order
    {
        return app(OrderService::class)->create($user, ['amount' => 10], $environment);
    }

    public function test_admin_payment_urls_start_with_adm(): void
    {
        $order = $this->order($this->user('admin'));

        $this->assertMatchesRegularExpression('/^ADM[A-Z0-9]{16}$/', $order->order_no);
        $this->assertStringEndsWith('/pay/'.$order->order_no, $order->paymentUrl());
        $this->get($order->paymentUrl())->assertOk()->assertSee($order->order_no);
    }

    public function test_merchant_payment_urls_start_with_mer(): void
    {
        $merchant = $this->user();
        $link = $merchant->paymentLinks()->create(['title' => 'Fee', 'amount' => 10]);

        $location = $this->post("/p/{$link->code}")->assertRedirect()->headers->get('Location');
        $order = Order::firstOrFail();

        $this->assertMatchesRegularExpression('/^MER[A-Z0-9]{16}$/', $order->order_no);
        $this->assertStringEndsWith('/pay/'.$order->order_no, $location);
        $this->get($location)->assertOk();
    }

    public function test_sandbox_numbers_still_start_with_tst(): void
    {
        foreach (['admin', 'merchant'] as $role) {
            $this->assertStringStartsWith('TST', $this->order($this->user($role), Order::SANDBOX)->order_no);
        }
    }

    public function test_links_to_older_ord_orders_keep_working(): void
    {
        $order = $this->order($this->user());
        $order->forceFill(['order_no' => 'ORDRUDYZVFXR0LN43ZW'])->save();

        $this->get('/pay/ORDRUDYZVFXR0LN43ZW')->assertOk()->assertSee('ORDRUDYZVFXR0LN43ZW');
        $this->getJson('/pay/ORDRUDYZVFXR0LN43ZW/status')->assertOk()->assertJson(['status' => 'pending']);
    }

    public function test_every_kind_of_live_number_is_found_in_text(): void
    {
        $text = 'for ordAAAAAAAAAAAAAAAA, ADMBBBBBBBBBBBBBBBB and MERCCCCCCCCCCCCCCCC. Not TSTDDDDDDDDDDDDDDDD';

        $this->assertSame(
            ['ORDAAAAAAAAAAAAAAAA', 'ADMBBBBBBBBBBBBBBBB', 'MERCCCCCCCCCCCCCCCC'],
            Order::numbersIn($text)
        );
    }
}
