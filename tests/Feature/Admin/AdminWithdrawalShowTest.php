<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Models\Wallet;
use App\Models\Withdrawal;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminWithdrawalShowTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_withdrawal_show_uses_binance_style_layout(): void
    {
        $this->seed(PermissionSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $member = User::factory()->create([
            'name' => 'Membre Retrait',
            'email' => 'membre-retrait@test.com',
            'sponsor_id' => 'SL-WD-01',
        ]);

        $wallet = Wallet::create([
            'user_id' => $member->id,
            'balance' => 500,
            'pending_balance' => 0,
            'currency' => 'USD',
            'is_active' => true,
        ]);

        $withdrawal = Withdrawal::create([
            'user_id' => $member->id,
            'wallet_id' => $wallet->id,
            'amount' => 120.50,
            'fee' => 3.01,
            'net_amount' => 117.49,
            'method' => 'mobile_money',
            'phone_number' => '243800000000',
            'status' => 'pending',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.withdrawals.show', $withdrawal->id));

        $response->assertOk();
        $response->assertSee('Montant demandé', false);
        $response->assertSee('120.50', false);
        $response->assertSee('SL-WD-01', false);
        $response->assertSee('admin-wallet-show-banner', false);
        $response->assertSee('admin-wallet-hero', false);
        $response->assertSee('admin-wd-detail', false);
        $response->assertDontSee('is-mobile-banner', false);
        $response->assertSee('aria-label="Autoriser le transfert"', false);
        $response->assertSee('aria-label="Rejeter"', false);
        $response->assertSee('243800000000', false);
        $response->assertSee('Mobile Money', false);

        $withdrawal->update(['payment_address' => 'mpesa']);
        $this->actingAs($admin)
            ->get(route('admin.withdrawals.show', $withdrawal->id))
            ->assertOk()
            ->assertSee('Opérateur', false)
            ->assertSee('M-Pesa', false);

        $other = Withdrawal::create([
            'user_id' => $member->id,
            'wallet_id' => $wallet->id,
            'amount' => 40,
            'fee' => 1,
            'net_amount' => 39,
            'method' => 'guichet',
            'status' => 'completed',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.withdrawals.show', $withdrawal->id));
        $response->assertOk();
        $response->assertSee('Autres retraits', false);
        $response->assertSee('data-wallet-tx-open', false);
        $response->assertSee('data-wallet-tx-sheet', false);
        $response->assertSee('data-wallet-tx-action', false);
        $response->assertSee('Guichet', false);
        $response->assertDontSee('#'.$other->id, false);
    }

    public function test_admin_withdrawal_show_parses_guichet_notes_into_facts(): void
    {
        $this->seed(PermissionSeeder::class);

        $admin = User::factory()->create(['name' => 'Administrator']);
        $admin->assignRole('admin');

        $member = User::factory()->create();
        $wallet = Wallet::create([
            'user_id' => $member->id,
            'balance' => 300,
            'currency' => 'USD',
            'is_active' => true,
        ]);

        $withdrawal = Withdrawal::create([
            'user_id' => $member->id,
            'wallet_id' => $wallet->id,
            'cashier_id' => $admin->id,
            'amount' => 80,
            'fee' => 0,
            'net_amount' => 80,
            'method' => 'guichet',
            'status' => 'completed',
            'notes' => "Retrait guichet · paiement Indirect & Leadership · initié au comptoir par Administrator (sans demande smartphone) · date paiement 02/12/2026\n[bonus_phase=il]\n[paid_on=2026-12-02] | Remis au guichet par Administrator le 02/12/2026",
            'metadata' => [
                'bonus_phase' => 'il',
                'paid_on' => '2026-12-02',
                'source' => 'guichet_cashier',
            ],
        ]);

        $response = $this->actingAs($admin)->get(route('admin.withdrawals.show', $withdrawal->id));

        $response->assertOk();
        $response->assertSee('Indirect &amp; Leadership', false);
        $response->assertSee('02/12/2026', false);
        $response->assertSee('Remis au guichet par Administrator', false);
        $response->assertDontSee('[bonus_phase=il]', false);
        $response->assertDontSee('[paid_on=', false);
    }

    public function test_admin_withdrawals_index_rows_link_to_show(): void
    {
        $this->seed(PermissionSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $member = User::factory()->create(['name' => 'Liste Retrait']);
        $wallet = Wallet::create([
            'user_id' => $member->id,
            'balance' => 200,
            'currency' => 'USD',
            'is_active' => true,
        ]);

        $withdrawal = Withdrawal::create([
            'user_id' => $member->id,
            'wallet_id' => $wallet->id,
            'amount' => 50,
            'fee' => 1.25,
            'net_amount' => 48.75,
            'method' => 'mobile_money',
            'payment_address' => 'mpesa',
            'status' => 'pending',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.withdrawals'));

        $response->assertOk();
        $response->assertSee(route('admin.withdrawals.show', $withdrawal->id), false);
        $response->assertSee('data-href', false);
        $response->assertSee('admin-wallet-card', false);
        $response->assertSee('Liste Retrait', false);
        $response->assertSee('Mobile Money', false);
        $response->assertDontSee('Mobile_money', false);
    }
}
