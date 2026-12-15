<?php

namespace Tests\Feature\ItManager;

use App\Models\ActivityEntry;
use App\Models\ActivitySheet;
use App\Models\User;
use App\Services\ActivityRegisterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ActivityRegisterDedupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    public function test_add_participant_twice_same_day_does_not_duplicate(): void
    {
        $member = User::factory()->create([
            'is_active' => true,
            'user_type' => 'member',
            'sponsor_id' => 'MBRDEDUP1',
            'pv_balance' => 0,
            'monthly_pv' => 0,
        ]);

        $service = app(ActivityRegisterService::class);

        $first = $service->addParticipant(now(), $member, [
            'nom' => 'Mukendi',
            'postnom' => 'Jean',
            'invite_type' => 'formation',
        ]);

        $second = $service->addParticipant(now(), $member, [
            'nom' => 'Mukendi',
            'postnom' => 'Jean',
            'phone' => '0999000111',
            'invite_type' => 'formation',
        ]);

        $this->assertSame($first->id, $second->id);
        $this->assertFalse($second->wasRecentlyCreated);
        $this->assertSame('0999000111', $second->fresh()->participant_phone);
        $this->assertSame(1, ActivityEntry::query()->where('member_id', $member->id)->count());
    }

    public function test_deduplicate_existing_merges_flags_and_deletes_dupes(): void
    {
        $member = User::factory()->create([
            'is_active' => true,
            'user_type' => 'member',
            'sponsor_id' => 'MBRDEDUP2',
            'pv_balance' => 0,
        ]);
        $sheet = ActivitySheet::forDate(now());

        $weak = ActivityEntry::query()->create([
            'activity_sheet_id' => $sheet->id,
            'member_id' => $member->id,
            'member_code' => $member->sponsor_id,
            'participant_name' => 'Kabila Marie',
            'sort_order' => 1,
            'invite_type' => 'formation',
            'formation_done' => true,
            'adhesion_done' => false,
            'consultation_done' => false,
            'purchase_done' => false,
        ]);

        $strong = ActivityEntry::query()->create([
            'activity_sheet_id' => $sheet->id,
            'member_id' => $member->id,
            'member_code' => $member->sponsor_id,
            'participant_name' => 'Kabila Marie',
            'participant_phone' => '0811222333',
            'sort_order' => 2,
            'invite_type' => 'formation',
            'formation_done' => true,
            'adhesion_done' => true,
            'consultation_done' => true,
            'purchase_done' => false,
        ]);

        $result = app(ActivityRegisterService::class)->deduplicateExisting();

        $this->assertSame(1, $result['groups']);
        $this->assertSame(1, $result['deleted']);
        $this->assertSame(1, ActivityEntry::query()->where('member_id', $member->id)->count());
        $this->assertDatabaseMissing('activity_entries', ['id' => $weak->id]);
        $this->assertDatabaseHas('activity_entries', [
            'id' => $strong->id,
            'adhesion_done' => 1,
            'consultation_done' => 1,
            'participant_phone' => '0811222333',
        ]);
    }
}
