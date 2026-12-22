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
            ->assertRedirect(route('admin.withdrawals.show', $withdrawal->id));

        $fresh = $withdrawal->fresh();
        $this->assertSame('processing', $fresh->status);
        $this->assertTrue($fresh->awaitsTransferConfirmation());
        $this->assertSame($this->adminB->id, (int) data_get($fresh->metadata, 'second_approver_id'));
        $this->assertEqualsWithDelta(100.0, (float) $this->wallet->fresh()->balance, 0.01);
        $this->assertEqualsWithDelta(250.0, (float) $this->wallet->fresh()->pending_balance, 0.01);
        $this->assertEqualsWithDelta(0.0, (float) $this->wallet->fresh()->total_withdrawn, 0.01);
        $this->assertSame('pending', Transaction::where('metadata->withdrawal_id', $withdrawal->id)->value('status'));

        $this->actingAs($this->adminB)
            ->post(route('admin.withdrawals.confirm', $withdrawal->id), [
                'transfer_reference' => 'MM-REF-250',
            ])
            ->assertRedirect(route('admin.withdrawals'));

        $fresh = $withdrawal->fresh();
        $this->assertSame('completed', $fresh->status);
        $this->assertSame('MM-REF-250', data_get($fresh->metadata, 'transfer_reference'));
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
            ->assertRedirect(route('admin.withdrawals.show', $withdrawal->id));

        $this->assertSame('processing', $withdrawal->fresh()->status);
        $this->assertTrue($withdrawal->fresh()->awaitsTransferConfirmation());
        $this->assertEqualsWithDelta(50.0, (float) $this->wallet->fresh()->pending_balance, 0.01);

        $this->actingAs($this->adminA)
            ->post(route('admin.withdrawals.confirm', $withdrawal->id), [
                'transfer_reference' => 'MM-REF-50',
            ])
            ->assertRedirect(route('admin.withdrawals'));

        $this->assertSame('completed', $withdrawal->fresh()->status);
        $this->assertEqualsWithDelta(0.0, (float) $this->wallet->fresh()->pending_balance, 0.01);
    }

    public function test_cannot_reject_after_transfer_authorized(): void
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

        $this->actingAs($this->adminA)
            ->post(route('admin.withdrawals.approve', $withdrawal->id));

        $this->assertTrue($withdrawal->fresh()->awaitsTransferConfirmation());

        $this->actingAs($this->adminA)
            ->from(route('admin.withdrawals.show', $withdrawal->id))
            ->post(route('admin.withdrawals.reject', $withdrawal->id), [
                'reason' => 'Tentative de rejet trop tardive',
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame('processing', $withdrawal->fresh()->status);
        $this->assertEqualsWithDelta(50.0, (float) $this->wallet->fresh()->pending_balance, 0.01);
        $this->assertEqualsWithDelta(50.0, (float) $this->wallet->fresh()->balance, 0.01);
    }

    public function test_duplicate_transfer_reference_is_rejected(): void
    {
        $this->wallet->update(['balance' => 20, 'pending_balance' => 40]);

        $first = Withdrawal::create([
            'user_id' => $this->member->id,
            'wallet_id' => $this->wallet->id,
            'amount' => 20,
            'fee' => 0,
            'net_amount' => 20,
            'method' => 'mobile_money',
            'status' => 'pending',
        ]);
        $second = Withdrawal::create([
            'user_id' => $this->member->id,
            'wallet_id' => $this->wallet->id,
            'amount' => 20,
            'fee' => 0,
            'net_amount' => 20,
            'method' => 'mobile_money',
            'status' => 'pending',
        ]);

        foreach ([$first, $second] as $withdrawal) {
            Transaction::create([
                'user_id' => $this->member->id,
                'wallet_id' => $this->wallet->id,
                'type' => 'withdrawal',
                'amount' => -20,
                'fee' => 0,
                'net_amount' => -20,
                'balance_before' => 60,
                'balance_after' => 20,
                'status' => 'pending',
                'metadata' => ['withdrawal_id' => $withdrawal->id],
            ]);
        }

        $this->actingAs($this->adminA)->post(route('admin.withdrawals.approve', $first->id));
        $this->actingAs($this->adminA)->post(route('admin.withdrawals.confirm', $first->id), [
            'transfer_reference' => 'MM-DUP-1',
        ])->assertRedirect(route('admin.withdrawals'));

        $this->actingAs($this->adminA)->post(route('admin.withdrawals.approve', $second->id));
        $this->actingAs($this->adminA)
            ->from(route('admin.withdrawals.show', $second->id))
            ->post(route('admin.withdrawals.confirm', $second->id), [
                'transfer_reference' => 'MM-DUP-1',
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame('completed', $first->fresh()->status);
        $this->assertSame('processing', $second->fresh()->status);
        $this->assertEqualsWithDelta(20.0, (float) $this->wallet->fresh()->pending_balance, 0.01);
    }
}
