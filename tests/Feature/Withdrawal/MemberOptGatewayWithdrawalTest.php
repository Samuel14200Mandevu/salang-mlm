<?php

namespace Tests\Feature\Withdrawal;

use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Models\Withdrawal;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MemberOptGatewayWithdrawalTest extends TestCase
{
    use RefreshDatabase;

    private User $member;

    private Wallet $wallet;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);

        $this->member = User::factory()->create([
            'email' => 'member-withdraw@test.com',
            'is_active' => true,
            'kyc_status' => 'verified',
        ]);
        $this->member->assignRole('user');

        $this->wallet = Wallet::create([
            'user_id' => $this->member->id,
            'balance' => 100,
            'pending_balance' => 0,
            'total_withdrawn' => 0,
            'total_deposited' => 50,
            'currency' => 'USD',
            'is_active' => true,
        ]);
    }

    public function test_member_can_request_optgateway_mobile_money_withdrawal(): void
    {
        $response = $this->actingAs($this->member)->post(route('withdrawal.store'), [
            'amount' => 25,
            'method' => 'mobile_money',
            'provider' => 'mpesa',
            'phone' => '243810000111',
        ]);

        $response->assertRedirect(route('withdrawal.index'));
        $response->assertSessionHas('withdrawal_result');

        $withdrawal = Withdrawal::query()->where('user_id', $this->member->id)->first();
        $this->assertNotNull($withdrawal);
        $this->assertSame('mobile_money', $withdrawal->method);
        $this->assertSame('pending', $withdrawal->status);
        $this->assertSame('mpesa', $withdrawal->payment_address);
        $this->assertSame('243810000111', $withdrawal->phone_number);
        $this->assertSame('optgateway', data_get($withdrawal->metadata, 'gateway'));

        $this->wallet->refresh();
        $this->assertEquals(75.0, (float) $this->wallet->balance);
        $this->assertEquals(25.0, (float) $this->wallet->pending_balance);

        $this->assertDatabaseHas('transactions', [
            'user_id' => $this->member->id,
            'type' => 'withdrawal',
            'status' => 'pending',
            'provider' => 'optgateway',
        ]);
    }

    public function test_member_cannot_use_disabled_crypto_withdrawal(): void
    {
        $response = $this->actingAs($this->member)->post(route('withdrawal.store'), [
            'amount' => 20,
            'method' => 'crypto',
            'address' => 'TXxxxxxxxx',
        ]);

        $response->assertRedirect(route('withdrawal.index'));
        $this->assertSame(0, Withdrawal::count());
        $this->wallet->refresh();
        $this->assertEquals(100.0, (float) $this->wallet->balance);
    }

    public function test_member_can_cancel_pending_withdrawal_with_refund(): void
    {
        $withdrawal = Withdrawal::create([
            'user_id' => $this->member->id,
            'wallet_id' => $this->wallet->id,
            'amount' => 30,
            'fee' => 0,
            'net_amount' => 30,
            'method' => 'mobile_money',
            'payment_address' => 'orange',
            'phone_number' => '243890000222',
            'status' => 'pending',
            'notes' => 'Retrait Mobile Money OPTGateway',
            'metadata' => [
                'provider' => 'orange',
                'gateway' => 'optgateway',
            ],
        ]);

        $this->wallet->update([
            'balance' => 70,
            'pending_balance' => 30,
        ]);

        Transaction::create([
            'user_id' => $this->member->id,
            'wallet_id' => $this->wallet->id,
            'type' => 'withdrawal',
            'amount' => -30,
            'fee' => 0,
            'net_amount' => -30,
            'balance_before' => 100,
            'balance_after' => 70,
            'status' => 'pending',
            'provider' => 'optgateway',
            'description' => 'Demande retrait Mobile Money',
            'metadata' => ['withdrawal_id' => $withdrawal->id],
        ]);

        $response = $this->actingAs($this->member)
            ->post(route('withdrawal.cancel', $withdrawal->id));

        $response->assertRedirect(route('withdrawal.index'));
        $response->assertSessionHas('success');

        $this->assertSame('cancelled', $withdrawal->fresh()->status);
        $this->wallet->refresh();
        $this->assertEquals(100.0, (float) $this->wallet->balance);
        $this->assertEquals(0.0, (float) $this->wallet->pending_balance);

        $this->assertDatabaseHas('transactions', [
            'user_id' => $this->member->id,
            'type' => 'refund',
            'status' => 'completed',
            'amount' => 30,
        ]);
    }

    public function test_member_can_hide_cancelled_withdrawal_from_history(): void
    {
        $withdrawal = Withdrawal::create([
            'user_id' => $this->member->id,
            'wallet_id' => $this->wallet->id,
            'amount' => 10,
            'fee' => 0,
            'net_amount' => 10,
            'method' => 'guichet',
            'status' => 'cancelled',
            'notes' => 'Annulé',
            'metadata' => [],
        ]);

        $response = $this->actingAs($this->member)
            ->post(route('withdrawal.cancel', $withdrawal->id));

        $response->assertRedirect(route('withdrawal.index'));
        $this->assertTrue((bool) data_get($withdrawal->fresh()->metadata, 'hidden_by_member'));

        $this->actingAs($this->member)
            ->get(route('withdrawal.index'))
            ->assertOk()
            ->assertDontSee('Annulé', false);
    }

    public function test_member_cannot_withdraw_mpesa_with_orange_prefix(): void
    {
        $response = $this->actingAs($this->member)->post(route('withdrawal.store'), [
            'amount' => 25,
            'method' => 'mobile_money',
            'provider' => 'mpesa',
            'phone' => '243890000111',
        ]);

        $response->assertRedirect(route('withdrawal.index'));
        $this->assertSame(0, Withdrawal::count());
        $this->wallet->refresh();
        $this->assertEquals(100.0, (float) $this->wallet->balance);
    }

    public function test_member_cannot_cancel_processing_withdrawal(): void
    {
        $withdrawal = Withdrawal::create([
            'user_id' => $this->member->id,
            'wallet_id' => $this->wallet->id,
            'amount' => 30,
            'fee' => 0,
            'net_amount' => 30,
            'method' => 'mobile_money',
            'status' => 'processing',
            'metadata' => ['payout_authorized' => true],
        ]);

        $this->wallet->update(['balance' => 70, 'pending_balance' => 30]);

        $this->actingAs($this->member)
            ->post(route('withdrawal.cancel', $withdrawal->id))
            ->assertRedirect();

        $this->assertSame('processing', $withdrawal->fresh()->status);
        $this->wallet->refresh();
        $this->assertEquals(70.0, (float) $this->wallet->balance);
        $this->assertEquals(30.0, (float) $this->wallet->pending_balance);
    }

    public function test_daily_cap_includes_completed_withdrawals(): void
    {
        Withdrawal::create([
            'user_id' => $this->member->id,
            'wallet_id' => $this->wallet->id,
            'amount' => 4990,
            'fee' => 0,
            'net_amount' => 4990,
            'method' => 'mobile_money',
            'status' => 'completed',
        ]);

        $this->wallet->update(['balance' => 100]);

        $response = $this->actingAs($this->member)->post(route('withdrawal.store'), [
            'amount' => 20,
            'method' => 'mobile_money',
            'provider' => 'mpesa',
            'phone' => '243810000111',
        ]);

        $response->assertRedirect(route('withdrawal.index'));
        $this->assertSame(1, Withdrawal::count());
        $this->wallet->refresh();
        $this->assertEquals(100.0, (float) $this->wallet->balance);
    }

    public function test_monthly_cap_includes_completed_withdrawals(): void
    {
        config(['payment.limits.monthly_withdrawal_limit' => 50]);

        Withdrawal::create([
            'user_id' => $this->member->id,
            'wallet_id' => $this->wallet->id,
            'amount' => 40,
            'fee' => 0,
            'net_amount' => 40,
            'method' => 'mobile_money',
            'status' => 'completed',
        ]);

        $response = $this->actingAs($this->member)->post(route('withdrawal.store'), [
            'amount' => 20,
            'method' => 'mobile_money',
            'provider' => 'mpesa',
            'phone' => '243810000111',
        ]);

        $response->assertRedirect(route('withdrawal.index'));
        $this->assertSame(1, Withdrawal::count());
        $this->wallet->refresh();
        $this->assertEquals(100.0, (float) $this->wallet->balance);
    }

    public function test_withdrawal_page_shows_zero_fees(): void
    {
        $this->actingAs($this->member)
            ->get(route('withdrawal.index'))
            ->assertOk()
            ->assertSee('0%', false)
            ->assertDontSee('2.5%', false)
            ->assertDontSee('2,5 %', false);
    }
}
