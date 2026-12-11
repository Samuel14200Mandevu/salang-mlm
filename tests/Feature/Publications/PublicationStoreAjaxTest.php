<?php

namespace Tests\Feature\Publications;

use App\Models\Publication;
use App\Models\PublicationMedia;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PublicationStoreAjaxTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        Role::findOrCreate('admin');
        $user = User::factory()->create();
        $user->assignRole('admin');

        return $user;
    }

    public function test_ajax_store_without_media_returns_json_redirect(): void
    {
        $user = $this->admin();

        $response = $this->actingAs($user)->post(
            route('publications.store'),
            [
                'title' => 'Sans media',
                'type' => 'event',
                'description' => 'Desc',
                'is_published' => '1',
            ],
            [
                'HTTP_X-Requested-With' => 'XMLHttpRequest',
                'HTTP_Accept' => 'application/json',
            ]
        );

        $response->assertOk();
        $response->assertJsonStructure(['ok', 'redirect']);
    }

    public function test_ajax_store_with_image_ok(): void
    {
        Storage::fake('public');
        $user = $this->admin();
        $file = UploadedFile::fake()->image('photo.jpg', 400, 300);

        $response = $this->actingAs($user)->post(
            route('publications.store'),
            [
                'title' => 'Avec photo',
                'type' => 'event',
                'description' => 'Desc',
                'is_published' => '1',
                'medias' => [$file],
            ],
            [
                'HTTP_X-Requested-With' => 'XMLHttpRequest',
                'HTTP_Accept' => 'application/json',
            ]
        );

        if ($response->status() !== 200) {
            dump($response->status(), $response->json());
        }

        $response->assertOk();
        $response->assertJsonPath('ok', true);
    }

    public function test_ajax_store_empty_dates_ok(): void
    {
        $user = $this->admin();

        $response = $this->actingAs($user)->post(
            route('publications.store'),
            [
                'title' => '',
                'type' => 'promotion',
                'description' => 'Dates vides',
                'start_date' => '',
                'end_date' => '',
                'is_published' => '0',
            ],
            [
                'HTTP_X-Requested-With' => 'XMLHttpRequest',
                'HTTP_Accept' => 'application/json',
            ]
        );

        if ($response->status() !== 200) {
            dump($response->status(), $response->json());
        }

        $response->assertOk();
    }

    public function test_facebook_style_text_derives_title(): void
    {
        $user = $this->admin();

        $response = $this->actingAs($user)->post(
            route('publications.store'),
            [
                'title' => '',
                'type' => 'event',
                'description' => 'Annonce importante pour le réseau Salang',
                'is_published' => '1',
            ]
        );

        $response->assertRedirect();
        $this->assertDatabaseHas('publications', [
            'title' => 'Annonce importante pour le réseau Salang',
            'user_id' => $user->id,
        ]);
    }

    public function test_missing_type_defaults_to_event(): void
    {
        $user = $this->admin();

        $response = $this->actingAs($user)->post(
            route('publications.store'),
            [
                'description' => 'Test sans type',
                'is_published' => '1',
            ]
        );

        $response->assertRedirect();
        $this->assertDatabaseHas('publications', [
            'title' => 'Test sans type',
            'type' => 'event',
            'user_id' => $user->id,
        ]);
    }

    public function test_empty_composer_is_rejected(): void
    {
        $user = $this->admin();

        $response = $this->actingAs($user)->from(route('publications.create'))->post(
            route('publications.store'),
            [
                'title' => '',
                'type' => 'event',
                'description' => '',
                'is_published' => '1',
            ]
        );

        $response->assertRedirect(route('publications.create'));
        $response->assertSessionHasErrors('description');
    }

    public function test_edit_post_updates_same_publication_not_create(): void
    {
        $user = $this->admin();

        $publication = Publication::query()->create([
            'user_id' => $user->id,
            'type' => 'event',
            'title' => 'Ancien titre',
            'description' => 'Ancienne description',
            'is_published' => true,
        ]);

        $before = Publication::query()->count();

        $response = $this->actingAs($user)->post(
            route('publications.update.post', $publication),
            [
                'title' => '',
                'type' => 'promotion',
                'description' => 'Description modifiée sans doublon',
                'is_published' => '1',
            ],
            [
                'HTTP_X-Requested-With' => 'XMLHttpRequest',
                'HTTP_Accept' => 'application/json',
            ]
        );

        $response->assertOk();
        $response->assertJsonPath('ok', true);
        $this->assertSame($before, Publication::query()->count());
        $this->assertDatabaseHas('publications', [
            'id' => $publication->id,
            'type' => 'promotion',
            'title' => 'Description modifiée sans doublon',
            'description' => 'Description modifiée sans doublon',
        ]);
        $this->assertDatabaseMissing('publications', [
            'title' => 'Ancien titre',
            'description' => 'Ancienne description',
        ]);
    }

    public function test_admin_can_delete_publication_media(): void
    {
        Storage::fake('public');
        $user = $this->admin();

        $publication = Publication::query()->create([
            'user_id' => $user->id,
            'type' => 'event',
            'title' => 'Avec média',
            'description' => 'Test',
            'is_published' => true,
        ]);

        $media = PublicationMedia::query()->create([
            'publication_id' => $publication->id,
            'type' => PublicationMedia::TYPE_PHOTO,
            'path' => 'publications/'.$publication->id.'/test.jpg',
            'original_name' => 'test.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 1234,
            'order' => 1,
        ]);

        $response = $this->actingAs($user)->delete(route('publications.media.destroy', $media));

        $response->assertRedirect(route('publications.edit', $publication));
        $this->assertDatabaseMissing('publication_medias', ['id' => $media->id]);
    }
}
