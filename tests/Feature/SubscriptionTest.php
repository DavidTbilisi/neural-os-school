<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Resources\SubscriptionResource\Widgets\RevenueOverview;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class SubscriptionTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'https://api.tbcbank.ge';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.tbc.base_url' => self::API, 'services.tbc.price' => '25.00']);
    }

    /** Fakes TBC: token, create, and a status lookup that answers $status. */
    private function fakeTbc(string $status = 'Succeeded', array $extra = []): void
    {
        // Specific URLs first: the first matching pattern wins.
        Http::fake(array_merge($extra, [
            self::API.'/v1/tpay/access-token' => Http::response(['access_token' => 'tok', 'expires_in' => 86400]),
            self::API.'/v1/tpay/payments' => Http::response([
                'payId' => 'pay-1', 'status' => 'Created',
                'links' => [['uri' => 'https://tpay.tbcbank.ge/checkout/choose-payment-method/pay-1', 'method' => 'REDIRECT', 'rel' => 'approval_url']],
            ]),
            self::API.'/v1/tpay/payments/*' => Http::response(['status' => $status, 'recurringCard' => ['recId' => 'rec-9']]),
        ]));
    }

    private function learnerWithStartedPayment(): User
    {
        $user = User::factory()->create(['role' => UserRole::Learner]);
        Payment::create(['user_id' => $user->id, 'tbc_pay_id' => 'pay-1', 'amount' => '25.00', 'status' => 'Created']);

        return $user;
    }

    public function test_subscribe_redirects_to_tbc_and_records_the_payment(): void
    {
        $this->fakeTbc();
        $user = User::factory()->create(['role' => UserRole::Learner]);

        $this->actingAs($user)->post('/subscribe')
            ->assertRedirect('https://tpay.tbcbank.ge/checkout/choose-payment-method/pay-1');

        $this->assertDatabaseHas('payments', ['user_id' => $user->id, 'tbc_pay_id' => 'pay-1', 'status' => 'Created']);
        Http::assertSent(fn ($r) => $r->url() === self::API.'/v1/tpay/payments'
            && $r['amount'] == ['currency' => 'GEL', 'total' => '25.00'] && $r['saveCard'] === true);
        $this->assertFalse($user->fresh()->hasActivePlan());
    }

    public function test_valid_callback_turns_the_user_active_for_a_month(): void
    {
        $this->fakeTbc('Succeeded');
        $user = $this->learnerWithStartedPayment();

        $this->postJson('/webhooks/tbc', ['PaymentId' => 'pay-1'])->assertOk();

        $sub = $user->fresh()->subscription;
        $this->assertTrue($user->fresh()->hasActivePlan());
        $this->assertSame('rec-9', $sub->tbc_rec_id);
        $this->assertTrue($sub->current_period_end->between(now()->addMonthNoOverflow()->subMinute(), now()->addMonthNoOverflow()->addMinute()));
        $this->assertDatabaseHas('payments', ['tbc_pay_id' => 'pay-1', 'status' => 'Succeeded']);
    }

    public function test_forged_callback_does_not_activate(): void
    {
        // Callbacks are unsigned: anyone can post one. TBC's own answer decides.
        $this->fakeTbc('Failed');
        $user = $this->learnerWithStartedPayment();

        $this->postJson('/webhooks/tbc', ['PaymentId' => 'pay-1'])->assertOk();

        $this->assertFalse($user->fresh()->hasActivePlan());
        $this->assertDatabaseHas('payments', ['tbc_pay_id' => 'pay-1', 'status' => 'Failed']);
    }

    public function test_callback_for_an_unknown_or_missing_payment_is_rejected(): void
    {
        $this->fakeTbc();

        $this->postJson('/webhooks/tbc', ['PaymentId' => 'never-started'])->assertNotFound();
        $this->postJson('/webhooks/tbc', [])->assertStatus(400);
        $this->assertSame(0, Subscription::count());
        Http::assertNothingSent();
    }

    public function test_repeated_callback_credits_one_month_only(): void
    {
        $this->fakeTbc('Succeeded');
        $user = $this->learnerWithStartedPayment();

        $this->postJson('/webhooks/tbc', ['PaymentId' => 'pay-1'])->assertOk();
        $end = $user->fresh()->subscription->current_period_end;
        $this->postJson('/webhooks/tbc', ['PaymentId' => 'pay-1'])->assertOk();

        $this->assertEquals($end, $user->fresh()->subscription->current_period_end);
        Http::assertSentCount(2); // token + one status lookup
    }

    public function test_cancelled_plan_keeps_access_until_period_end(): void
    {
        $user = User::factory()->create(['role' => UserRole::Learner]);
        Subscription::create(['user_id' => $user->id, 'status' => Subscription::ACTIVE, 'current_period_end' => now()->addDays(10)]);

        $this->actingAs($user)->post('/subscription/cancel')->assertRedirect(route('dashboard'));

        $this->assertSame(Subscription::CANCELLED, $user->fresh()->subscription->status);
        $this->assertTrue($user->fresh()->hasActivePlan());
        $this->travel(11)->days();
        $this->assertFalse($user->fresh()->hasActivePlan());
    }

    public function test_renewal_charges_the_saved_card(): void
    {
        $this->fakeTbc(extra: [
            self::API.'/v1/tpay/payments/execution' => Http::response(['payId' => 'pay-2', 'status' => 'Succeeded']),
        ]);
        $user = User::factory()->create(['role' => UserRole::Learner]);
        $end = now()->addHours(5);
        Subscription::create(['user_id' => $user->id, 'status' => Subscription::ACTIVE, 'current_period_end' => $end, 'tbc_rec_id' => 'rec-9']);

        $this->artisan('subscriptions:renew')->assertSuccessful();

        $sub = $user->fresh()->subscription;
        $this->assertEquals($end->copy()->addMonthNoOverflow()->timestamp, $sub->current_period_end->timestamp);
        $this->assertDatabaseHas('payments', ['tbc_pay_id' => 'pay-2', 'status' => 'Succeeded']);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/payments/execution') && $r['recId'] === 'rec-9');
    }

    public function test_failed_renewal_means_past_due_and_no_access(): void
    {
        $this->fakeTbc(extra: [
            self::API.'/v1/tpay/payments/execution' => Http::response(['payId' => 'pay-3', 'status' => 'Failed']),
        ]);
        $user = User::factory()->create(['role' => UserRole::Learner]);
        Subscription::create(['user_id' => $user->id, 'status' => Subscription::ACTIVE, 'current_period_end' => now()->addHours(5), 'tbc_rec_id' => 'rec-9']);

        $this->artisan('subscriptions:renew')->assertSuccessful();

        $this->assertSame(Subscription::PAST_DUE, $user->fresh()->subscription->status);
        $this->assertFalse($user->fresh()->hasActivePlan());
    }

    public function test_cancelled_plans_are_not_renewed(): void
    {
        Http::fake();
        $user = User::factory()->create(['role' => UserRole::Learner]);
        Subscription::create(['user_id' => $user->id, 'status' => Subscription::CANCELLED, 'current_period_end' => now()->addHours(5), 'tbc_rec_id' => 'rec-9']);

        $this->artisan('subscriptions:renew')->assertSuccessful();

        Http::assertNothingSent();
    }

    public function test_admin_subscriptions_page_renders(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        Subscription::create(['user_id' => $admin->id, 'status' => Subscription::ACTIVE, 'current_period_end' => now()->addMonth()]);
        Payment::create(['user_id' => $admin->id, 'tbc_pay_id' => 'p', 'amount' => '25.00', 'status' => 'Succeeded', 'paid_at' => now()]);

        $this->actingAs($admin)->get('/admin/subscriptions')->assertOk();
        Livewire::test(RevenueOverview::class)->assertSee('25.00 GEL')->assertSee('Paying learners');
    }
}
