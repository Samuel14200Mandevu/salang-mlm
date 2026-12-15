<?php

namespace Tests\Feature\Admin;

use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminWalletShowTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_wallet_show_uses_binance_style_layout(): void
    {
        $this->seed(PermissionSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $member = User::factory()->create([
            'name' => 'Membre Wallet',
            'email' => 'membre-wallet@test.com',
            'sponsor_id' => 'SL-WALLET-01',
        ]);

        $wallet = Wallet::create([
            'user_id' => $member->id,
            'balance' => 125.50,
            'pending_balance' => 10,
            'total_withdrawn' => 20,
            'total_deposited' => 50,
            'currency' => 'USD',
            'is_active' => true,
        ]);

        Transaction::create([
            'user_id' => $member->id,
            'wallet_id' => $wallet->id,
            'type' => 'commission',
            'amount' => 25,
            'fee' => 0,
            'net_amount' => 25,
            'balance_before' => 100,
            'balance_after' => 125,
            'status' => 'completed',
            'description' => 'Bonus test',
            'completed_at' => now(),
        ]);

        $response = $this->actingAs($admin)->get(route('admin.wallets.show', $wallet->id));

        $response->assertOk();
        $response->assertSee('Solde disponible', false);
        $response->assertSee('125.50', false);
        $response->assertSee('SL-WALLET-01', false);
        $response->assertSee('aria-label="Ajuster"', false);
        $response->assertSee('Historique', false);
        $response->assertSee('admin-wallet-hero', false);
        $response->assertSee('admin-wallet-show-banner', false);
        $response->assertSee('admin-wallet-show-banner__back', false);
        $response->assertDontSee('is-mobile-banner', false);
        $response->assertDontSee('admin-wallet-detail__identity', false);
        $response->assertDontSee('admin-wallet-actions', false);
        $response->assertSee(route('admin.wallets.adjust', $wallet->id), false);
        $response->assertSee('data-wallet-tx-open', false);
        $response->assertSee('data-wallet-tx-sheet', false);
    }

    public function test_admin_can_adjust_wallet_and_stay_on_show(): void
    {
        $this->seed(PermissionSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $member = User::factory()->create();
        $wallet = Wallet::create([
            'user_id' => $member->id,
            'balance' => 100,
            'pending_balance' => 0,
            'currency' => 'USD',
            'is_active' => true,
        ]);

        $response = $this->actingAs($admin)->post(route('admin.wallets.adjust', $wallet->id), [
            'type' => 'credit',
            'amount' => 15,
            'reason' => 'Correction manuelle test',
        ]);

        $response->assertRedirect(route('admin.wallets.show', $wallet->id));
        $this->assertEquals(115.0, (float) $wallet->fresh()->balance);
    }
}
