<?php

namespace Tests\Feature\Admin;

use App\Models\Commission;
use App\Models\Package;
use App\Models\Rank;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Notifications\CommissionPaidNotification;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AdminAdhesionSponsorCommissionTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->seed(PermissionSeeder::class);

        $this->admin = User::factory()->create([
            'name' => 'Admin',
            'email' => 'admin-adhesion@test.com',
            'is_active' => true,
        ]);
        $this->admin->assignRole('admin');

        Rank::create([
            'level' => 1,
            'name' => 'Distributeur',
            'slug' => 'distributor',
            'min_pv' => 0,
            'min_bv' => 0,
            'bonus_percentage' => 6,
            'is_active' => true,
        ]);
    }

    public function test_admin_create_member_pays_starter_sponsor_bonus_cash_in_history(): void
    {
        Queue::fake();

        $sponsor = User::factory()->create([
            'name' => 'Parrain Starter',
            'email' => 'parrain-starter@test.com',
            'sponsor_id' => 'PARRAIN10',
            'is_active' => true,
            'user_type' => 'member',
            'rank_level' => 1,
            'monthly_pv' => 0,
            'team_pv' => 0,
        ]);
        $sponsor->assignRole('user');

        $starter = Package::where('slug', 'starter')->firstOrFail();

        $response = $this->actingAs($this->admin)->post(route('admin.users.store'), [
            'name' => 'Nouveau Filleul',
            'email' => 'filleul-starter@test.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'user',
            'package_id' => $starter->id,
            'parrain_code' => 'PARRAIN10',
            'is_active' => 1,
        ]);

        $response->assertRedirect(route('admin.users'));

        $buyer = User::where('email', 'filleul-starter@test.com')->firstOrFail();

        $commission = Commission::query()
            ->where('user_id', $sponsor->id)
            ->where('from_user_id', $buyer->id)
            ->where('type', 'sponsor')
            ->first();

        $this->assertNotNull($commission, 'Le bonus parrain doit être créé à l’adhésion admin.');
        $this->assertEqualsWithDelta(10.0, (float) $commission->amount, 0.01);
        $this->assertSame('paid', $commission->status);
        $this->assertNotNull($commission->paid_at);
        $this->assertStringContainsString('Commission de parrainage de Nouveau Filleul', (string) $commission->description);

        $wallet = Wallet::query()->where('user_id', $sponsor->id)->first();
        $this->assertTrue(
            $wallet === null || abs((float) $wallet->balance) < 0.01,
            'La commission de parrainage cash ne doit pas créditer le portefeuille.'
        );
        $this->assertSame(
            0,
            Transaction::query()->where('user_id', $sponsor->id)->where('type', 'commission')->count(),
            'Aucun mouvement portefeuille ne doit être créé pour le parrainage cash.'
        );

        Notification::assertSentTo($sponsor, CommissionPaidNotification::class, function (CommissionPaidNotification $notification) use ($sponsor) {
            $payload = $notification->toArray($sponsor);

            return str_contains((string) ($payload['message'] ?? ''), '10')
                && str_contains((string) ($payload['message'] ?? ''), 'commission de parrainage')
                && str_contains((string) ($payload['message'] ?? ''), 'Nouveau Filleul')
                && ! str_contains(mb_strtolower((string) ($payload['message'] ?? '')), 'portefeuille');
        });

        $commission->load('fromUser');
        $this->assertSame('Commission de parrainage de Nouveau Filleul', $commission->memberHistoryLabel());
        $this->assertSame('Déjà payé', $commission->memberPaidStatusLabel());

        $historyHtml = view('commissions.partials.mobile-list', [
            'commissions' => collect([$commission]),
        ])->render();
        $this->assertStringContainsString('Commission de parrainage de Nouveau Filleul', $historyHtml);
        $this->assertStringContainsString('10.00', $historyHtml);
        $this->assertStringContainsString('Déjà payé', $historyHtml);
        $this->assertStringNotContainsString('En portefeuille', $historyHtml);

        $this->actingAs($sponsor)
            ->get(route('commissions.show', $commission->id))
            ->assertOk()
            ->assertSee('Commission de parrainage de Nouveau Filleul', false)
            ->assertSee('Déjà payé', false)
            ->assertSee('Déjà payée', false)
            ->assertDontSee('Créditée en portefeuille', false);

        $this->assertDatabaseMissing('pv_history', [
            'user_id' => $buyer->id,
            'notes' => 'Adhésion package Starter (source: admin_create_fallback)',
        ]);
    }

    public function test_admin_create_still_pays_sponsor_when_rank_queue_is_missing(): void
    {
        config(['queue.default' => 'missing-rank-queue']);

        $sponsor = User::factory()->create([
            'name' => 'Parrain Queue',
            'email' => 'parrain-queue@test.com',
            'sponsor_id' => 'PARRAINQ1',
            'is_active' => true,
            'user_type' => 'member',
            'rank_level' => 1,
            'monthly_pv' => 0,
            'team_pv' => 0,
        ]);
        $sponsor->assignRole('user');

        $starter = Package::where('slug', 'starter')->firstOrFail();

        $response = $this->actingAs($this->admin)->post(route('admin.users.store'), [
            'name' => 'Filleul Queue',
            'email' => 'filleul-queue@test.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'user',
            'package_id' => $starter->id,
            'parrain_code' => 'PARRAINQ1',
            'is_active' => 1,
        ]);

        $response->assertRedirect(route('admin.users'));

        $buyer = User::where('email', 'filleul-queue@test.com')->firstOrFail();

        $this->assertDatabaseHas('commissions', [
            'user_id' => $sponsor->id,
            'from_user_id' => $buyer->id,
            'type' => 'sponsor',
            'status' => 'paid',
        ]);

        $wallet = Wallet::query()->where('user_id', $sponsor->id)->first();
        $this->assertTrue($wallet === null || abs((float) $wallet->balance) < 0.01);

        $commission = Commission::query()
            ->where('user_id', $sponsor->id)
            ->where('from_user_id', $buyer->id)
            ->where('type', 'sponsor')
            ->firstOrFail();
        $commission->load('fromUser');
        $this->assertSame('Commission de parrainage de Filleul Queue', $commission->memberHistoryLabel());
        $this->assertSame('Déjà payé', $commission->memberPaidStatusLabel());

        $this->assertDatabaseMissing('pv_history', [
            'user_id' => $buyer->id,
            'notes' => 'Adhésion package Starter (source: admin_create_fallback)',
        ]);
    }
}
