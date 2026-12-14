<?php

namespace Tests\Feature\Withdrawal;

use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Models\Withdrawal;
use App\Notifications\WithdrawalDualApprovalAdminNotification;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class DualApprovalWithdrawalTest extends TestCase
{
    use RefreshDatabase;

    private User $adminA;

    private User $adminB;

    private User $member;

    private Wallet $wallet;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        config(['payment.limits.dual_approval_threshold' => 200]);

        $this->adminA = User::factory()->create(['is_active' => true, 'name' => 'Admin A']);
        $this->adminA->assignRole('admin');
        $this->adminB = User::factory()->create(['is_active' => true, 'name' => 'Admin B']);
        $this->adminB->assignRole('admin');

        $this->member = User::factory()->create([
            'is_active' => true,
            'kyc_status' => 'verified',
        ]);
        $this->member->assignRole('user');

        $this->wallet = Wallet::create([
            'user_id' => $this->member->id,
            'balance' => 100,
            'pending_balance' => 250,
            'total_withdrawn' => 0,
            'total_deposited' => 400,
            'currency' => 'USD',
            'is_active' => true,
        ]);
    }

    private function largePendingWithdrawal(): Withdrawal
    {
        $withdrawal = Withdrawal::create([
            'user_id' => $this->member->id,
            'wallet_id' => $this->wallet->id,
            'amount' => 250,
            'fee' => 0,
            'net_amount' => 250,
            'method' => 'mobile_money',
            'status' => 'pending',
        ]);

        Transaction::create([
            'user_id' => $this->member->id,
            'wallet_id' => $this->wallet->id,
            'type' => 'withdrawal',
            'amount' => -250,
            'fee' => 0,
            'net_amount' => -250,
            'balance_before' => 350,
            'balance_after' => 100,
            'status' => 'pending',
            'description' => 'Demande retrait',
            'metadata' => ['withdrawal_id' => $withdrawal->id],
        ]);

        return $withdrawal;
    }

    public function test_first_approval_does_not_pay_large_withdrawal(): void
    {
        Notification::fake();
        $withdrawal = $this->largePendingWithdrawal();

        $this->actingAs($this->adminA)
            ->post(route('admin.withdrawals.approve', $withdrawal->id))
            ->assertRedirect(route('admin.withdrawals'));

        $fresh = $withdrawal->fresh();
        $this->assertSame('approved', $fresh->status);
        $this->assertSame($this->adminA->id, $fresh->firstApproverId());
        $this->assertEqualsWithDelta(100.0, (float) $this->wallet->fresh()->balance, 0.01);
        $this->assertEqualsWithDelta(250.0, (float) $this->wallet->fresh()->pending_balance, 0.01);
        $this->assertSame('pending', Transaction::where('metadata->withdrawal_id', $withdrawal->id)->value('status'));

        Notification::assertSentTo($this->adminB, WithdrawalDualApprovalAdminNotification::class);
        Notification::assertNotSentTo($this->adminA, WithdrawalDualApprovalAdminNotification::class);
    }

    public function test_same_admin_cannot_second_approve(): void
    {
        $withdrawal = $this->largePendingWithdrawal();

        $this->actingAs($this->adminA)
            ->post(route('admin.withdrawals.approve', $withdrawal->id));

        $this->actingAs($this->adminA)
            ->from(route('admin.withdrawals.show', $withdrawal->id))
            ->post(route('admin.withdrawals.approve', $withdrawal->id))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame('approved', $withdrawal->fresh()->status);
        $this->assertEqualsWithDelta(250.0, (float) $this->wallet->fresh()->pending_balance, 0.01);
    }

    public function test_second_admin_pays_large_withdrawal(): void
    {
        $withdrawal = $this->largePendingWithdrawal();

        $this->actingAs($this->adminA)
            ->post(route('admin.withdrawals.approve', $withdrawal->id));

        $this->actingAs($this->adminB)
            ->post(route('admin.withdrawals.approve', $withdrawal->id))
            ->assertRedirect(route('admin.withdrawals'));

        $fresh = $withdrawal->fresh();
        $this->assertSame('completed', $fresh->status);
        $this->assertSame($this->adminB->id, (int) data_get($fresh->metadata, 'second_approver_id'));
        $this->assertEqualsWithDelta(100.0, (float) $this->wallet->fresh()->balance, 0.01);
        $this->assertEqualsWithDelta(0.0, (float) $this->wallet->fresh()->pending_balance, 0.01);
        $this->assertEqualsWithDelta(250.0, (float) $this->wallet->fresh()->total_withdrawn, 0.01);
        $this->assertSame('completed', Transaction::where('metadata->withdrawal_id', $withdrawal->id)->value('status'));
    }

    public function test_below_threshold_pays_on_first_approve(): void
    {
        $this->wallet->update(['balance' => 50, 'pending_balance' => 50]);

        $withdrawal = Withdrawal::create([
            'user_id' => $this->member->id,
            'wallet_id' => $this->wallet->id,
            'amount' => 50,
            'fee' => 0,
            'net_amount' => 50,
            'method' => 'mobile_money',
            'status' => 'pending',
        ]);

        Transaction::create([
            'user_id' => $this->member->id,
            'wallet_id' => $this->wallet->id,
            'type' => 'withdrawal',
            'amount' => -50,
            'fee' => 0,
            'net_amount' => -50,
            'balance_before' => 100,
            'balance_after' => 50,
            'status' => 'pending',
            'metadata' => ['withdrawal_id' => $withdrawal->id],
        ]);

        $this->actingAs($this->adminA)
            ->post(route('admin.withdrawals.approve', $withdrawal->id))
            ->assertRedirect(route('admin.withdrawals'));

        $this->assertSame('completed', $withdrawal->fresh()->status);
        $this->assertEqualsWithDelta(0.0, (float) $this->wallet->fresh()->pending_balance, 0.01);
    }
}
