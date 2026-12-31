<?php

namespace Tests\Feature\Cashier;

use App\Models\CashierReport;
use App\Models\Commission;
use App\Models\Expense;
use App\Models\Order;
use App\Models\User;
use App\Models\Wallet;
use App\Models\Withdrawal;
use App\Services\CashierDailyCashService;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class CashierDailyCaisseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Queue::fake();

        Role::firstOrCreate(['name' => 'cashier', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'member', 'guard_name' => 'web']);
    }

    private function createCashier(string $suffix = ''): User
    {
        $cashier = User::factory()->create([
            'is_active' => true,
            'user_type' => 'member',
            'phone' => 'cashier-'.Str::random(8).$suffix,
        ]);
        $cashier->assignRole('cashier');

        return $cashier;
    }

    private function createMember(): User
    {
        return User::factory()->create([
            'is_active' => true,
            'user_type' => 'member',
            'phone' => 'member-'.Str::random(8),
        ]);
    }

    /**
     * @return array{0: Order, 1: Order, 2: User, 3: User}
     */
    private function seedDayMovements(User $cashier): array
    {
        $buyer = $this->createMember();
        $sponsor = $this->createMember();

        $productOrder = Order::create([
            'user_id' => $buyer->id,
            'cashier_id' => $cashier->id,
            'created_by' => $cashier->id,
            'order_number' => 'POS-CAISSE-PROD',
            'subtotal' => 40,
            'tax' => 0,
            'shipping' => 0,
            'discount' => 0,
            'total' => 40,
            'total_pv' => 8,
            'status' => 'completed',
            'payment_status' => 'completed',
            'payment_method' => 'cash',
            'source' => 'pos',
            'metadata' => ['pos_sale' => true],
        ]);

        $membershipOrder = Order::create([
            'user_id' => $buyer->id,
            'cashier_id' => $cashier->id,
            'created_by' => $cashier->id,
            'order_number' => 'POS-CAISSE-ADH',
            'subtotal' => 30,
            'tax' => 0,
            'shipping' => 0,
            'discount' => 0,
            'total' => 30,
            'total_pv' => 10,
            'status' => 'completed',
            'payment_status' => 'completed',
            'payment_method' => 'cash',
            'source' => 'membership',
            'metadata' => [
                'is_membership' => true,
                'sponsor_id' => $sponsor->id,
            ],
        ]);

        Commission::create([
            'user_id' => $sponsor->id,
            'from_user_id' => $buyer->id,
            'type' => 'cash_pos',
            'source' => 'pos',
            'amount' => 5,
            'percentage' => 0,
            'description' => 'Commission cash POS',
            'order_id' => $productOrder->id,
            'status' => 'paid',
            'paid_at' => now(),
        ]);

        Commission::create([
            'user_id' => $sponsor->id,
            'from_user_id' => $buyer->id,
            'type' => 'sponsor',
            'source' => 'mlm',
            'amount' => 10,
            'percentage' => 30,
            'description' => 'Commission parrain adhésion',
            'order_id' => $membershipOrder->id,
            'status' => 'paid',
            'paid_at' => now(),
        ]);

        Expense::create([
            'user_id' => $cashier->id,
            'expense_type' => 'caisse',
            'category' => 'transport',
            'title' => 'Taxi journée',
            'amount' => 7,
            'currency' => 'USD',
            'expense_date' => today(),
            'payment_method' => 'cash',
            'status' => 'approved',
            'approved_by' => $cashier->id,
            'approved_at' => now(),
        ]);

        Expense::create([
            'user_id' => $cashier->id,
            'expense_type' => 'caisse',
            'category' => 'communication',
            'title' => 'Crédit MM',
            'amount' => 3,
            'currency' => 'USD',
            'expense_date' => today(),
            'payment_method' => 'mobile_money',
            'status' => 'approved',
            'approved_by' => $cashier->id,
            'approved_at' => now(),
        ]);

        $wallet = Wallet::create([
            'user_id' => $sponsor->id,
            'balance' => 20,
            'pending_balance' => 0,
            'total_withdrawn' => 12,
            'total_deposited' => 0,
            'currency' => 'USD',
            'is_active' => true,
        ]);

        Withdrawal::create([
            'user_id' => $sponsor->id,
            'wallet_id' => $wallet->id,
            'amount' => 12,
            'fee' => 0,
            'net_amount' => 12,
            'method' => 'guichet',
            'status' => 'completed',
            'cashier_id' => $cashier->id,
            'completed_at' => now(),
            'processed_at' => now(),
            'receipt_number' => 'GUICH-TEST-001',
        ]);

        Withdrawal::create([
            'user_id' => $sponsor->id,
            'wallet_id' => $wallet->id,
            'amount' => 4,
            'fee' => 0,
            'net_amount' => 4,
            'method' => 'guichet',
            'status' => 'pending',
            'cashier_id' => $cashier->id,
        ]);

        return [$productOrder, $membershipOrder, $buyer, $sponsor];
    }

    public function test_guest_is_redirected_from_caisse(): void
    {
        $this->get(route('cashier.caisse.index'))->assertRedirect(route('login'));
    }

    public function test_member_cannot_open_caisse(): void
    {
        $member = $this->createMember();
        $member->assignRole('member');

        $this->actingAs($member)
            ->get(route('cashier.caisse.index'))
            ->assertForbidden();
    }

    public function test_cashier_sees_caisse_menu_before_commissions(): void
    {
        $cashier = $this->createCashier();

        $page = $this->actingAs($cashier)->get(route('cashier.dashboard'));

        $page->assertOk();
        $html = $page->getContent();
        $caissePos = strpos($html, 'data-title="Caisse"');
        $commissionsPos = strpos($html, 'data-title="Commissions"');

        $this->assertNotFalse($caissePos);
        $this->assertNotFalse($commissionsPos);
        $this->assertLessThan($commissionsPos, $caissePos);
    }

    public function test_caisse_lists_daily_inflows_and_outflows(): void
    {
        $cashier = $this->createCashier();
        $this->seedDayMovements($cashier);

        $page = $this->actingAs($cashier)->get(route('cashier.caisse.index'));

        $page->assertOk();
        $page->assertSee('Caisse du jour', false);
        $page->assertSee('POS-CAISSE-PROD', false);
        $page->assertSee('POS-CAISSE-ADH', false);
        $page->assertSee('Taxi journée', false);
        $page->assertSee('GUICH-TEST-001', false);
        $page->assertSee('Commission parrain adhésion', false);
        $page->assertSee('Mouvements hors tiroir', false);
        $page->assertSee('Crédit MM', false);
        $page->assertSee('retrait guichet', false);
        $page->assertSee('id="caisse-date"', false);
        $page->assertSee('Choisir la date de caisse', false);
        $page->assertSee('id="caisse-cal"', false);
        $page->assertSee('date='.today()->toDateString(), false);
        $page->assertDontSee('>Afficher</button>', false);
        $page->assertSee('class="caisse-page space-y-4"', false);
        $page->assertDontSee('max-w-6xl', false);
    }

    public function test_caisse_date_query_shows_that_day_immediately(): void
    {
        $cashier = $this->createCashier();
        $this->seedDayMovements($cashier);

        $yesterday = today()->subDay();

        $page = $this->actingAs($cashier)->get(route('cashier.caisse.index', [
            'date' => $yesterday->toDateString(),
        ]));

        $page->assertOk();
        $page->assertSee($yesterday->format('d/m/Y'), false);
        $page->assertDontSee('POS-CAISSE-PROD', false);
        $page->assertDontSee('>Afficher</button>', false);
        $page->assertSee('date='.$yesterday->toDateString(), false);
    }

    public function test_caisse_calendar_month_query_keeps_selected_day(): void
    {
        $cashier = $this->createCashier();
        $this->seedDayMovements($cashier);

        $page = $this->actingAs($cashier)->get(route('cashier.caisse.index', [
            'date' => today()->toDateString(),
            'cal' => today()->copy()->subMonth()->format('Y-m'),
        ]));

        $months = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
        $previous = today()->copy()->subMonth();

        $page->assertOk();
        $page->assertSee('POS-CAISSE-PROD', false);
        $this->assertMatchesRegularExpression('/id="caisse-date"\s+open/', $page->getContent());
        $page->assertSee($months[$previous->month - 1].' '.$previous->year, false);
    }

    public function test_cash_pos_commission_is_not_a_cash_outflow(): void
    {
        $cashier = $this->createCashier();
        $this->seedDayMovements($cashier);

        $ledger = app(CashierDailyCashService::class)->forCashier($cashier->id, today());

        $this->assertSame(40.0, $ledger['product_cash_in']);
        $this->assertSame(30.0, $ledger['membership_cash_in']);
        $this->assertSame(70.0, $ledger['cash_in']);
        $this->assertSame(7.0, $ledger['cash_expenses']);
        $this->assertSame(12.0, $ledger['guichet_out']);
        $this->assertSame(10.0, $ledger['adhesion_commissions_out']);
        $this->assertSame(5.0, $ledger['cash_pos_wallet']);
        $this->assertSame(29.0, $ledger['cash_out']);
        $this->assertSame(41.0, $ledger['net_day']);
        $this->assertFalse(
            collect($ledger['movements'])->contains(fn (array $row) => ($row['type'] ?? '') === 'cash_pos')
        );
    }

    public function test_wallet_adhesion_commission_is_not_a_cash_outflow(): void
    {
        $cashier = $this->createCashier();
        $buyer = $this->createMember();
        $sponsor = $this->createMember();

        $membershipOrder = Order::create([
            'user_id' => $buyer->id,
            'cashier_id' => $cashier->id,
            'created_by' => $cashier->id,
            'order_number' => 'POS-CAISSE-ADH-WALLET',
            'subtotal' => 30,
            'tax' => 0,
            'shipping' => 0,
            'discount' => 0,
            'total' => 30,
            'total_pv' => 0,
            'status' => 'completed',
            'payment_status' => 'completed',
            'payment_method' => 'cash',
            'source' => 'membership',
            'metadata' => [
                'is_membership' => true,
                'sponsor_id' => $sponsor->id,
                'sponsor_commission_payout' => 'wallet',
            ],
        ]);

        Commission::create([
            'user_id' => $sponsor->id,
            'from_user_id' => $buyer->id,
            'type' => 'sponsor',
            'source' => 'mlm',
            'amount' => 10,
            'percentage' => 0,
            'description' => 'Commission parrain adhésion',
            'order_id' => $membershipOrder->id,
            'status' => 'paid',
            'paid_at' => now(),
        ]);

        $ledger = app(CashierDailyCashService::class)->forCashier($cashier->id, today());

        $this->assertSame(30.0, $ledger['membership_cash_in']);
        $this->assertSame(30.0, $ledger['cash_in']);
        $this->assertSame(0.0, $ledger['adhesion_commissions_out']);
        $this->assertSame(10.0, $ledger['adhesion_wallet']);
        $this->assertSame(0.0, $ledger['cash_out']);
        $this->assertSame(30.0, $ledger['net_day']);
        $this->assertSame(30.0, $ledger['net_balance']);
        $this->assertFalse(
            collect($ledger['movements'])->contains(fn (array $row) => ($row['type'] ?? '') === 'adhesion_commission')
        );
        $this->assertTrue(
            collect($ledger['hors_tiroir'])->contains(fn (array $row) => ($row['method'] ?? '') === 'wallet'
                && (float) ($row['amount'] ?? 0) === 10.0)
        );
    }

    public function test_other_cashier_guichet_is_excluded(): void
    {
        $cashier = $this->createCashier('a');
        $other = $this->createCashier('b');
        $this->seedDayMovements($cashier);

        $member = $this->createMember();
        $wallet = Wallet::create([
            'user_id' => $member->id,
            'balance' => 50,
            'pending_balance' => 0,
            'total_withdrawn' => 9,
            'currency' => 'USD',
            'is_active' => true,
        ]);
        Withdrawal::create([
            'user_id' => $member->id,
            'wallet_id' => $wallet->id,
            'amount' => 9,
            'fee' => 0,
            'net_amount' => 9,
            'method' => 'guichet',
            'status' => 'completed',
            'cashier_id' => $other->id,
            'completed_at' => now(),
            'receipt_number' => 'GUICH-OTHER',
        ]);

        $ledger = app(CashierDailyCashService::class)->forCashier($cashier->id, today());

        $this->assertSame(12.0, $ledger['guichet_out']);
        $this->assertFalse(
            collect($ledger['movements'])->contains(fn (array $row) => ($row['reference'] ?? '') === 'GUICH-OTHER')
        );
    }

    public function test_report_create_uses_same_caisse_figures(): void
    {
        $cashier = $this->createCashier();
        $this->seedDayMovements($cashier);

        $page = $this->actingAs($cashier)->get(route('cashier.reports.create'));

        $page->assertOk();
        $page->assertSee('Adhésions', false);
        $page->assertSee('Retraits guichet', false);
        $page->assertSee('Commissions cash adhésion', false);
        $page->assertSee('$70.00', false);
        $page->assertSee('$12.00', false);
        $page->assertSee('$10.00', false);
        $page->assertSee('retrait guichet', false);
    }

    public function test_report_store_theoretical_matches_caisse_formula(): void
    {
        $cashier = $this->createCashier();
        $this->seedDayMovements($cashier);

        $response = $this->actingAs($cashier)->post(route('cashier.reports.store'), [
            'report_date' => today()->toDateString(),
            'opening_balance' => 20,
            'closing_balance' => 61,
            'opening_balance_cdf' => 0,
            'closing_balance_cdf' => 0,
            'signature_name' => $cashier->name,
            'action' => 'submit',
        ]);

        $report = CashierReport::query()->where('user_id', $cashier->id)->first();
        $this->assertNotNull($report);
        $response->assertRedirect(route('cashier.reports.show', $report->id));

        // fond 20 + espèces 70 − dépenses cash 7 − guichet 12 − commissions adhésion 10 = 61
        $this->assertEquals(70.0, (float) $report->cash_amount);
        $this->assertEquals(70.0, (float) $report->total_sales);
        $this->assertEquals(61.0, (float) $report->theoretical_balance);
        $this->assertEquals(0.0, (float) $report->difference);
        $this->assertEquals(12.0, (float) data_get($report->details, 'total_guichet'));
        $this->assertEquals(10.0, (float) data_get($report->details, 'total_adhesion_commissions'));
        $this->assertEquals(5.0, (float) data_get($report->details, 'cash_pos_wallet'));
    }
}
