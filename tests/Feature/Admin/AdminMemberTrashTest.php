<?php

namespace Tests\Feature\Admin;

use App\Models\MemberTrashItem;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Models\Withdrawal;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminMemberTrashTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $member;

    private Wallet $wallet;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);

        $this->admin = User::factory()->create(['email' => 'admin-trash@test.com']);
        $this->admin->assignRole('admin');

        $this->member = User::factory()->create([
            'email' => 'member-trash@test.com',
            'is_active' => true,
            'kyc_status' => 'verified',
        ]);
        $this->member->assignRole('user');

        $this->wallet = Wallet::create([
            'user_id' => $this->member->id,
            'balance' => 80,
            'pending_balance' => 20,
            'total_withdrawn' => 0,
            'total_deposited' => 100,
            'currency' => 'USD',
            'is_active' => true,
        ]);
    }

    public function test_member_deposit_cancel_goes_to_admin_trash(): void
    {
        $tx = Transaction::create([
            'user_id' => $this->member->id,
            'wallet_id' => $this->wallet->id,
            'type' => 'deposit',
            'amount' => 15,
            'fee' => 0,
            'net_amount' => 15,
            'balance_before' => 80,
            'balance_after' => 80,
            'status' => 'pending',
            'reference' => 'OG-TRASH-DEP-1',
            'provider' => 'optgateway',
            'description' => 'Dépôt test',
            'metadata' => ['channel' => 'mpesa'],
        ]);

        $this->actingAs($this->member)
            ->post(route('wallet.deposits.cancel', $tx))
            ->assertRedirect();

        $this->assertDatabaseHas('member_trash_items', [
            'user_id' => $this->member->id,
            'item_type' => 'deposit',
            'action' => 'cancelled',
            'reference' => 'OG-TRASH-DEP-1',
        ]);
    }

    public function test_member_withdrawal_cancel_goes_to_admin_trash(): void
    {
        $withdrawal = Withdrawal::create([
            'user_id' => $this->member->id,
            'wallet_id' => $this->wallet->id,
            'amount' => 20,
            'fee' => 0,
            'net_amount' => 20,
            'method' => 'mobile_money',
            'payment_address' => 'orange',
            'phone_number' => '243890000111',
            'status' => 'pending',
            'notes' => 'Retrait test',
            'metadata' => ['provider' => 'orange', 'gateway' => 'optgateway'],
        ]);

        Transaction::create([
            'user_id' => $this->member->id,
            'wallet_id' => $this->wallet->id,
            'type' => 'withdrawal',
            'amount' => -20,
            'fee' => 0,
            'net_amount' => -20,
            'balance_before' => 100,
            'balance_after' => 80,
            'status' => 'pending',
            'provider' => 'optgateway',
            'description' => 'Demande retrait',
            'metadata' => ['withdrawal_id' => $withdrawal->id],
        ]);

        $this->actingAs($this->member)
            ->post(route('withdrawal.cancel', $withdrawal->id))
            ->assertRedirect(route('withdrawal.index'));

        $this->assertDatabaseHas('member_trash_items', [
            'user_id' => $this->member->id,
            'item_type' => 'withdrawal',
            'action' => 'cancelled',
            'source_id' => $withdrawal->id,
        ]);
    }

    public function test_admin_can_view_member_trash_and_member_cannot(): void
    {
        MemberTrashItem::create([
            'user_id' => $this->member->id,
            'item_type' => 'deposit',
            'action' => 'hidden',
            'source_type' => Transaction::class,
            'source_id' => 1,
            'amount' => 12.5,
            'currency' => 'USD',
            'reference' => 'OG-VIEW-1',
            'title' => 'Dépôt OG-VIEW-1',
            'summary' => 'Masqué',
            'trashed_at' => now(),
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.member-trash.index'))
            ->assertOk()
            ->assertSee('Poubelle membre')
            ->assertSee('OG-VIEW-1');

        $this->actingAs($this->member)
            ->get(route('admin.member-trash.index'))
            ->assertStatus(403);
    }

    public function test_member_can_hide_completed_withdrawal_from_history(): void
    {
        $this->wallet->update([
            'balance' => 100,
            'pending_balance' => 0,
        ]);

        $withdrawal = Withdrawal::create([
            'user_id' => $this->member->id,
            'wallet_id' => $this->wallet->id,
            'amount' => 18,
            'fee' => 0,
            'net_amount' => 18,
            'method' => 'guichet',
            'status' => 'completed',
            'notes' => 'Remis',
            'metadata' => [],
            'completed_at' => now(),
        ]);

        $walletTx = Transaction::create([
            'user_id' => $this->member->id,
            'wallet_id' => $this->wallet->id,
            'type' => 'withdrawal',
            'amount' => -18,
            'fee' => 0,
            'net_amount' => -18,
            'balance_before' => 118,
            'balance_after' => 100,
            'status' => 'completed',
            'description' => 'Retrait guichet',
            'metadata' => ['withdrawal_id' => $withdrawal->id],
            'completed_at' => now(),
        ]);

        $this->actingAs($this->member)
            ->get(route('withdrawal.index'))
            ->assertOk()
            ->assertSee('aria-label="Supprimer de l’historique"', false)
            ->assertSee(route('withdrawal.cancel', $withdrawal->id), false);

        $this->assertNotNull($walletTx->relatedWithdrawal());
        $this->assertTrue($walletTx->relatedWithdrawal()->is($withdrawal));

        $this->actingAs($this->member)
            ->post(route('withdrawal.cancel', $withdrawal->id))
            ->assertRedirect(route('withdrawal.index'));

        $fresh = $withdrawal->fresh();
        $this->assertSame('completed', $fresh->status);
        $this->assertTrue((bool) data_get($fresh->metadata, 'hidden_by_member'));
        $this->assertEquals(100.0, (float) $this->wallet->fresh()->balance);
        $this->assertTrue((bool) data_get($walletTx->fresh()->metadata, 'hidden_by_member'));
        $this->assertDatabaseHas('member_trash_items', [
            'user_id' => $this->member->id,
            'item_type' => 'withdrawal',
            'action' => 'hidden',
            'source_id' => $withdrawal->id,
        ]);
    }

    public function test_wallet_history_shows_trash_for_orphan_pending_withdrawal(): void
    {
        $this->wallet->update([
            'balance' => 50,
            'pending_balance' => 2,
        ]);

        $orphanTx = Transaction::create([
            'user_id' => $this->member->id,
            'wallet_id' => $this->wallet->id,
            'type' => 'withdrawal',
            'amount' => -2,
            'fee' => 0,
            'net_amount' => -2,
            'balance_before' => 52,
            'balance_after' => 50,
            'status' => 'pending',
            'provider' => 'optgateway',
            'description' => 'Demande retrait Mobile Money OPTGateway (M-Pesa)',
            'metadata' => [
                'provider' => 'mpesa',
                'withdrawal_id' => 999999,
            ],
        ]);

        $this->assertNull($orphanTx->relatedWithdrawal());
        $this->assertTrue($orphanTx->canBeDismissedByMember());

        $this->actingAs($this->member)
            ->post(route('wallet.withdrawals.cancel', $orphanTx))
            ->assertRedirect(route('wallet.index'));

        $orphanTx->refresh();
        $this->wallet->refresh();
        $this->assertSame('cancelled', $orphanTx->status);
        $this->assertEquals(52.0, (float) $this->wallet->balance);
        $this->assertEquals(0.0, (float) $this->wallet->pending_balance);
        $this->assertDatabaseHas('member_trash_items', [
            'user_id' => $this->member->id,
            'item_type' => 'withdrawal',
            'action' => 'cancelled',
            'source_id' => $orphanTx->id,
        ]);
    }

    public function test_wallet_trash_falls_back_when_related_withdrawal_already_hidden(): void
    {
        $this->wallet->update([
            'balance' => 50,
            'pending_balance' => 2,
        ]);

        $hiddenWithdrawal = Withdrawal::create([
            'user_id' => $this->member->id,
            'wallet_id' => $this->wallet->id,
            'amount' => 2,
            'fee' => 0,
            'net_amount' => 2,
            'method' => 'mobile_money',
            'status' => 'failed',
            'notes' => 'Échec',
            'metadata' => [
                'hidden_by_member' => true,
                'hidden_by_member_at' => now()->toIso8601String(),
            ],
        ]);

        $pendingTx = Transaction::create([
            'user_id' => $this->member->id,
            'wallet_id' => $this->wallet->id,
            'type' => 'withdrawal',
            'amount' => -2,
            'fee' => 0,
            'net_amount' => -2,
            'balance_before' => 52,
            'balance_after' => 50,
            'status' => 'pending',
            'provider' => 'optgateway',
            'description' => 'Demande retrait Mobile Money OPTGateway (M-Pesa)',
            'metadata' => [
                'provider' => 'mpesa',
                'withdrawal_id' => $hiddenWithdrawal->id,
            ],
        ]);

        $this->assertTrue($pendingTx->relatedWithdrawal()->is($hiddenWithdrawal));
        $this->assertFalse($hiddenWithdrawal->canBeDismissedByMember());
        $this->assertTrue($pendingTx->canBeDismissedByMember());

        $this->actingAs($this->member)
            ->post(route('wallet.withdrawals.cancel', $pendingTx))
            ->assertRedirect(route('wallet.index'));

        $pendingTx->refresh();
        $this->wallet->refresh();
        $this->assertSame('failed', $pendingTx->status);
        $this->assertTrue((bool) data_get($pendingTx->metadata, 'hidden_by_member'));
        $this->assertEquals(50.0, (float) $this->wallet->balance);
        $this->assertEquals(2.0, (float) $this->wallet->pending_balance);
    }

    public function test_admin_can_purge_trash_item(): void
    {
        $item = MemberTrashItem::create([
            'user_id' => $this->member->id,
            'item_type' => 'withdrawal',
            'action' => 'cancelled',
            'source_type' => Withdrawal::class,
            'source_id' => 99,
            'amount' => 40,
            'currency' => 'USD',
            'reference' => '#WD-000099',
            'title' => 'Retrait #99',
            'trashed_at' => now(),
        ]);

        $this->actingAs($this->admin)
            ->delete(route('admin.member-trash.destroy', $item->id))
            ->assertRedirect(route('admin.member-trash.index'));

        $item->refresh();
        $this->assertNotNull($item->purged_at);
        $this->assertSame($this->admin->id, (int) $item->purged_by);

        $this->actingAs($this->admin)
            ->get(route('admin.member-trash.index'))
            ->assertOk()
            ->assertDontSee('#WD-000099');
    }
}
