<?php

namespace Tests\Feature\Publications;

use App\Models\Publication;
use App\Models\PublicationMedia;
use App\Models\User;
use App\Services\CareerQualificationPublicationsSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CareerQualificationPublicationsSyncTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        Role::findOrCreate('admin');
        $user = User::factory()->create();
        $user->assignRole('admin');

        return $user;
    }

    public function test_sync_does_not_resurrect_soft_deleted_career_publication(): void
    {
        $this->admin();
        $sync = app(CareerQualificationPublicationsSync::class);

        $sync->sync();

        $title = config('career_qualification_prizes.levels.4.publication.title');
        $publication = Publication::query()->where('title', $title)->firstOrFail();
        $publication->delete();

        $this->assertSoftDeleted($publication);

        $sync->sync();

        $this->assertSoftDeleted($publication->fresh());
        $this->assertSame(0, Publication::query()->where('title', $title)->count());
        $this->assertSame(1, Publication::withTrashed()->where('title', $title)->count());
    }

    public function test_sync_does_not_force_republish_unpublished_career_publication(): void
    {
        $this->admin();
        $sync = app(CareerQualificationPublicationsSync::class);
        $sync->sync();

        $title = config('career_qualification_prizes.levels.5.publication.title');
        $publication = Publication::query()->where('title', $title)->firstOrFail();
        $publication->update(['is_published' => false]);

        $sync->sync();

        $this->assertFalse((bool) $publication->fresh()->is_published);
    }

    public function test_sync_does_not_recreate_deleted_career_media(): void
    {
        Storage::fake('public');
        $this->admin();

        $level = 4;
        $title = config("career_qualification_prizes.levels.{$level}.publication.title");
        $imageRelative = config("career_qualification_prizes.levels.{$level}.image");
        $this->assertNotEmpty($imageRelative);
        $this->assertFileExists(public_path($imageRelative));

        $sync = app(CareerQualificationPublicationsSync::class);
        $sync->sync();

        $publication = Publication::query()->where('title', $title)->firstOrFail();
        $media = $publication->medias()->firstOrFail();
        $media->delete();

        $this->assertSame(0, $publication->medias()->count());

        $sync->sync();

        $this->assertSame(0, PublicationMedia::query()->where('publication_id', $publication->id)->count());
    }
}
