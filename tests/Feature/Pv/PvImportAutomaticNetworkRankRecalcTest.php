<?php

namespace Tests\Feature\Pv;

use App\Jobs\ProcessNetworkRankRecalculationChunk;
use App\Models\Rank;
use App\Models\User;
use App\Services\MLM\NetworkRankRecalculationService;
use App\Support\MlmPeriod;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PvImportAutomaticNetworkRankRecalcTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    /** @var array<int, Rank> */
    private array $ranks = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);

        $this->admin = User::factory()->create([
            'name' => 'Admin PV Import',
            'email' => 'admin-pv-import@test.com',
            'is_active' => true,
            'user_type' => 'admin',
        ]);
        $this->admin->assignRole('admin');

        foreach ([
            1 => 'Distributeur',
            2 => 'Qualification',
            3 => 'Cumul Directeur',
        ] as $level => $name) {
            $this->ranks[$level] = Rank::create([
                'level' => $level,
                'name' => $name,
                'slug' => 'rank-import-'.$level,
                'min_pv' => 0,
                'min_bv' => 0,
                'bonus_percentage' => 0,
                'is_active' => true,
            ]);
        }
    }

    public function test_import_page_announces_automatic_network_rank_recalculation(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.pv.import.index'))
            ->assertOk()
            ->assertSee('Les grades de tout le réseau sont recalculés automatiquement', false);
    }

    public function test_historical_import_dispatches_network_rank_recalculation_without_waiting(): void
    {
        Queue::fake();

        [$upline, $downline] = $this->networkPair();

        $this->actingAs($this->admin)
            ->post(route('admin.pv.import.historical'), [
                'excel_file' => $this->pvCsv($downline, 150),
                'period' => MlmPeriod::current(),
                'skip_first_rows' => 2,
            ])
            ->assertRedirect();

        Queue::assertPushed(ProcessNetworkRankRecalculationChunk::class);

        $downline->refresh();
        $this->assertSame(150.0, (float) $downline->pv_balance);
        $this->assertSame(1, (int) $downline->rank_level);
        $this->assertSame(1, (int) $upline->fresh()->rank_level);
    }

    public function test_historical_import_updates_ranks_for_imported_member_and_upline_team_pv(): void
    {
        [$upline, $downline] = $this->networkPair();

        $this->actingAs($this->admin)
            ->post(route('admin.pv.import.historical'), [
                'excel_file' => $this->pvCsv($downline, 150),
                'period' => MlmPeriod::current(),
                'skip_first_rows' => 2,
            ])
            ->assertRedirect();

        $downline->refresh();
        $upline->refresh();

        $this->assertSame(150.0, (float) $downline->pv_balance);
        $this->assertSame(2, (int) $downline->rank_level);
        $this->assertSame('Qualification', $downline->rank);
        $this->assertEqualsWithDelta(150.0, (float) $upline->team_pv, 0.01);
        $this->assertNotNull($upline->last_rank_update);
        $this->assertNotNull($downline->last_rank_update);
    }

    public function test_dry_run_does_not_dispatch_network_rank_recalculation(): void
    {
        Queue::fake();

        [, $downline] = $this->networkPair();

        $this->actingAs($this->admin)
            ->post(route('admin.pv.import.historical'), [
                'excel_file' => $this->pvCsv($downline, 150),
                'period' => MlmPeriod::current(),
                'skip_first_rows' => 2,
                'dry_run' => 1,
            ])
            ->assertRedirect();

        Queue::assertNotPushed(ProcessNetworkRankRecalculationChunk::class);
        $this->assertSame(0.0, (float) $downline->fresh()->pv_balance);
    }

    public function test_chunk_job_continues_until_every_active_member_is_processed(): void
    {
        config(['mlm.rank_recalc_time_budget' => 0]);

        [$upline, $downline] = $this->networkPair();
        $downline->forceFill([
            'pv_balance' => 150,
            'bv_balance' => 120,
            'monthly_pv' => 150,
        ])->saveQuietly();

        Queue::fake();

        $service = app(NetworkRankRecalculationService::class);
        $service->start(MlmPeriod::current());

        Queue::assertPushed(ProcessNetworkRankRecalculationChunk::class, 1);

        $service->processChunk();

        Queue::assertPushed(ProcessNetworkRankRecalculationChunk::class, 2);

        for ($i = 0; $i < 20; $i++) {
            $state = $service->state();
            if (($state['status'] ?? null) === 'done') {
                break;
            }
            $service->processChunk();
        }

        $this->assertSame('done', $service->state()['status'] ?? null);
        $this->assertSame(2, (int) $downline->fresh()->rank_level);
        $this->assertEqualsWithDelta(150.0, (float) $upline->fresh()->team_pv, 0.01);
    }

    /**
     * @return array{0: User, 1: User}
     */
    private function networkPair(): array
    {
        $upline = User::factory()->create([
            'name' => 'Upline Import PV',
            'email' => 'upline-pv-import@test.com',
            'sponsor_id' => '810001',
            'user_type' => 'member',
            'is_active' => true,
            'rank_id' => $this->ranks[1]->id,
            'rank' => 'Distributeur',
            'rank_level' => 1,
            'pv_balance' => 0,
            'team_pv' => 0,
        ]);

        $downline = User::factory()->create([
            'name' => 'Downline Import PV',
            'email' => 'downline-pv-import@test.com',
            'sponsor_id' => '810002',
            'parrain_id' => $upline->id,
            'user_type' => 'member',
            'is_active' => true,
            'rank_id' => $this->ranks[1]->id,
            'rank' => 'Distributeur',
            'rank_level' => 1,
            'pv_balance' => 0,
            'team_pv' => 0,
        ]);

        return [$upline, $downline];
    }

    private function pvCsv(User $member, float $pv): UploadedFile
    {
        $content = "Salang Import PV\nID,RANK,NOMS,PV\n{$member->sponsor_id},1,{$member->name},{$pv}\n";

        return UploadedFile::fake()->createWithContent('pv-import.csv', $content);
    }
}
