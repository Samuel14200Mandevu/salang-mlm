<?php

namespace Tests\Feature\Withdrawal;

use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Models\Withdrawal;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class WithdrawalLedgerSafetyTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $cashier;

    private User $member;

    private Wallet $wallet;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Role::firstOrCreate(['name' => 'cashier', 'guard_name' => 'web']);

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole('admin');

        $this->cashier = User::factory()->create([
            'is_active' => true,
            'phone' => 'cashier-'.Str::random(8),
        ]);
        $this->cashier->assignRole('cashier');

        $this->member = User::factory()->create([
            'is_active' => true,
            'kyc_status' => 'verified',
            'sponsor_id' => '511999',
            'phone' => 'member-'.Str::random(8),
        ]);
        $this->member->assignRole('user');

        $this->wallet = Wallet::create([
            'user_id' => $this->member->id,
            'balance' => 70,
            'pending_balance' => 30,
            'total_withdrawn' => 0,
            'total_deposited' => 100,
            'currency' => 'USD',
            'is_active' => true,
        ]);
    }

    public function test_admin_approve_aligns_pending_ledger_without_duplicate(): void
    {
        $withdrawal = Withdrawal::create([
            'user_id' => $this->member->id,
            'wallet_id' => $this->wallet->id,
            'amount' => 30,
            'fee' => 0,
            'net_amount' => 30,
            'method' => 'mobile_money',
            'status' => 'pending',
            'metadata' => ['gateway' => 'optgateway'],
        ]);

        $pending = Transaction::create([
            'user_id' => $this->member->id,
            'wallet_id' => $this->wallet->id,
            'type' => 'withdrawal',
            'amount' => -30,
            'fee' => 0,
            'net_amount' => -30,
            'balance_before' => 100,
            'balance_after' => 70,
            'status' => 'pending',
            'description' => 'Demande retrait',
            'metadata' => ['withdrawal_id' => $withdrawal->id],
        ]);

        $this->actingAs($this->admin)
            ->post(route('admin.withdrawals.approve', $withdrawal->id))
            ->assertRedirect(route('admin.withdrawals.show', $withdrawal->id));

        $this->assertSame('processing', $withdrawal->fresh()->status);
        $this->assertSame('pending', $pending->fresh()->status);
        $this->wallet->refresh();
        $this->assertEqualsWithDelta(30.0, (float) $this->wallet->pending_balance, 0.01);

        $this->actingAs($this->admin)
            ->post(route('admin.withdrawals.confirm', $withdrawal->id), [
                'transfer_reference' => 'MM-LEDGER-30',
            ])
            ->assertRedirect(route('admin.withdrawals'));

        $this->assertSame('completed', $withdrawal->fresh()->status);
        $this->assertSame('completed', $pending->fresh()->status);
        $this->assertSame(
            1,
            Transaction::query()
                ->where('user_id', $this->member->id)
                ->where('type', 'withdrawal')
                ->where('amount', -30)
                ->count()
        );

        $this->wallet->refresh();
        $this->assertEqualsWithDelta(70.0, (float) $this->wallet->balance, 0.01);
        $this->assertEqualsWithDelta(0.0, (float) $this->wallet->pending_balance, 0.01);
        $this->assertEqualsWithDelta(30.0, (float) $this->wallet->total_withdrawn, 0.01);
    }

    public function test_admin_reject_is_idempotent_when_already_refunded(): void
    {
        $withdrawal = Withdrawal::create([
            'user_id' => $this->member->id,
            'wallet_id' => $this->wallet->id,
            'amount' => 30,
            'fee' => 0,
            'net_amount' => 30,
            'method' => 'mobile_money',
            'status' => 'pending',
        ]);

        Transaction::create([
            'user_id' => $this->member->id,
            'wallet_id' => $this->wallet->id,
            'type' => 'withdrawal',
            'amount' => -30,
            'fee' => 0,
            'net_amount' => -30,
            'status' => 'pending',
            'balance_before' => 100,
            'balance_after' => 70,
            'metadata' => ['withdrawal_id' => $withdrawal->id],
        ]);

        Transaction::create([
            'user_id' => $this->member->id,
            'wallet_id' => $this->wallet->id,
            'type' => 'refund',
            'amount' => 30,
            'fee' => 0,
            'net_amount' => 30,
            'status' => 'completed',
            'balance_before' => 70,
            'balance_after' => 100,
            'description' => 'Recréditation retrait annulé #'.$withdrawal->id,
            'metadata' => ['withdrawal_id' => $withdrawal->id],
        ]);

        $this->wallet->update(['balance' => 100, 'pending_balance' => 30]);

        $this->actingAs($this->admin)
            ->post(route('admin.withdrawals.reject', $withdrawal->id), [
                'reason' => 'Déjà remboursé côté membre',
            ])
            ->assertRedirect(route('admin.withdrawals'));

        $this->assertSame('failed', $withdrawal->fresh()->status);
        $this->assertSame(
            1,
            Transaction::query()
                ->where('user_id', $this->member->id)
                ->where('type', 'refund')
                ->where('status', 'completed')
                ->count()
        );
        $this->wallet->refresh();
        $this->assertEqualsWithDelta(100.0, (float) $this->wallet->balance, 0.01);
        $this->assertEqualsWithDelta(0.0, (float) $this->wallet->pending_balance, 0.01);
    }

    public function test_guichet_cancel_does_not_double_refund(): void
    {
        $withdrawal = Withdrawal::create([
            'user_id' => $this->member->id,
            'wallet_id' => $this->wallet->id,
            'amount' => 30,
            'fee' => 0,
            'net_amount' => 30,
            'method' => 'guichet',
            'status' => 'pending',
            'cashier_id' => $this->cashier->id,
        ]);

        Transaction::create([
            'user_id' => $this->member->id,
            'wallet_id' => $this->wallet->id,
            'type' => 'withdrawal',
            'amount' => -30,
            'fee' => 0,
            'net_amount' => -30,
            'status' => 'pending',
            'balance_before' => 100,
            'balance_after' => 70,
            'description' => 'Retrait guichet #'.$withdrawal->id,
            'metadata' => ['withdrawal_id' => $withdrawal->id, 'source' => 'guichet_cashier'],
        ]);

        Transaction::create([
            'user_id' => $this->member->id,
            'wallet_id' => $this->wallet->id,
            'type' => 'refund',
            'amount' => 30,
            'fee' => 0,
            'net_amount' => 30,
            'status' => 'completed',
            'balance_before' => 70,
            'balance_after' => 100,
            'description' => 'Recréditation retrait annulé #'.$withdrawal->id,
            'metadata' => ['withdrawal_id' => $withdrawal->id],
        ]);

        $this->wallet->update(['balance' => 100, 'pending_balance' => 30]);

        $this->actingAs($this->cashier)
            ->post(route('cashier.guichet.cancel', $withdrawal->id), [
                'reason' => 'Annulation après refund membre',
            ])
            ->assertRedirect();

        $this->assertSame('cancelled', $withdrawal->fresh()->status);
        $this->assertSame(
            1,
            Transaction::query()
                ->where('user_id', $this->member->id)
                ->where('type', 'refund')
                ->where('status', 'completed')
                ->count()
        );
        $this->wallet->refresh();
        $this->assertEqualsWithDelta(100.0, (float) $this->wallet->balance, 0.01);
        $this->assertEqualsWithDelta(0.0, (float) $this->wallet->pending_balance, 0.01);
    }
}
