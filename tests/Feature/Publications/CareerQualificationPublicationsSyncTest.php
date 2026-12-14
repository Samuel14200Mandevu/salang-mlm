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

    public function test_image_url_follows_renamed_services_publication_upload(): void
    {
        Storage::fake('public');
        $admin = $this->admin();

        $exactTitle = config('career_qualification_prizes.levels.9.publication.title');
        $legacy = Publication::query()->create([
            'title' => $exactTitle,
            'type' => Publication::TYPE_PROMOTION,
            'user_id' => $admin->id,
            'description' => 'legacy',
            'is_published' => true,
        ]);
        $legacy->delete();

        $publication = Publication::query()->create([
            'title' => 'Bonus carrière · Niveau 9 : Grande voiture',
            'type' => Publication::TYPE_PROMOTION,
            'user_id' => $admin->id,
            'description' => 'modifiée',
            'is_published' => true,
        ]);

        $path = 'publications/'.$publication->id.'/voiture-custom.png';
        Storage::disk('public')->put($path, 'fake-image');

        PublicationMedia::query()->create([
            'publication_id' => $publication->id,
            'type' => PublicationMedia::TYPE_PHOTO,
            'path' => $path,
            'original_name' => 'voiture-custom.png',
            'mime_type' => 'image/png',
            'size' => 10,
            'order' => 1,
        ]);

        $url = \App\Support\CareerQualificationPrizes::imageUrlForLevel(9);

        $this->assertNotNull($url);
        $this->assertStringContainsString($path, $url);
    }
}
