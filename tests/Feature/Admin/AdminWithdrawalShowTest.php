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
        $response->assertSee('aria-label="Approuver"', false);
        $response->assertSee('aria-label="Rejeter"', false);
        $response->assertSee('243800000000', false);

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
        $response->assertSee('#'.$other->id, false);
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
            'method' => 'guichet',
            'status' => 'pending',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.withdrawals'));

        $response->assertOk();
        $response->assertSee(route('admin.withdrawals.show', $withdrawal->id), false);
        $response->assertSee('data-href', false);
        $response->assertSee('admin-wallet-card', false);
        $response->assertSee('Liste Retrait', false);
    }
}
