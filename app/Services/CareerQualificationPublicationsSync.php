<?php

namespace App\Services;

use App\Models\Publication;
use App\Models\PublicationMedia;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

class CareerQualificationPublicationsSync
{
    /**
     * Crée les publications « Bonus carrière » manquantes (idempotent).
     * Ne recrée jamais une publication soft-deleted, ne force pas la republication,
     * et ne réinjecte pas un média carrière que l’admin a retiré.
     */
    public function sync(): void
    {
        $author = User::role('admin')->first()
            ?? User::role('it_manager')->first()
            ?? User::query()->first();

        if (! $author) {
            return;
        }

        foreach (config('career_qualification_prizes.levels', []) as $level => $data) {
            $pubMeta = $data['publication'] ?? null;
            if (! is_array($pubMeta) || empty($pubMeta['title'])) {
                continue;
            }

            $existing = Publication::withTrashed()
                ->where('title', $pubMeta['title'])
                ->where('type', Publication::TYPE_PROMOTION)
                ->first();

            // Suppression admin volontaire : ne pas ressusciter.
            if ($existing?->trashed()) {
                continue;
            }

            $created = false;

            if ($existing) {
                $publication = $existing;
                // Met à jour le texte catalogue si besoin, sans republier une pub dépubliée.
                $newDescription = $pubMeta['description'] ?? $publication->description;
                if ($publication->description !== $newDescription) {
                    $publication->description = $newDescription;
                    $publication->save();
                }
            } else {
                $publication = Publication::query()->create([
                    'title' => $pubMeta['title'],
                    'type' => Publication::TYPE_PROMOTION,
                    'user_id' => $author->id,
                    'description' => $pubMeta['description'] ?? '',
                    'start_date' => null,
                    'end_date' => null,
                    'is_published' => true,
                ]);
                $created = true;
            }

            $imageRelative = $data['image'] ?? null;
            if (! $imageRelative) {
                continue;
            }

            $source = public_path($imageRelative);
            if (! File::isFile($source)) {
                continue;
            }

            $extension = pathinfo($source, PATHINFO_EXTENSION) ?: 'jpg';
            $storagePath = 'publications/career/level-'.(int) $level.'.'.$extension;
            $disk = Storage::disk('public');

            $existingMedia = PublicationMedia::query()
                ->where('publication_id', $publication->id)
                ->where('path', $storagePath)
                ->first();

            // Média retiré par l’admin : ne pas le recréer sur une pub déjà existante.
            if (! $existingMedia && ! $created) {
                continue;
            }

            $shouldCopy = ! $disk->exists($storagePath);
            if (! $shouldCopy) {
                $sourceMtime = File::lastModified($source);
                $storedMtime = $disk->lastModified($storagePath);
                $shouldCopy = $sourceMtime > $storedMtime
                    || File::size($source) !== $disk->size($storagePath);
            }

            if ($shouldCopy) {
                $disk->put($storagePath, File::get($source));
            }

            $mediaPayload = [
                'type' => PublicationMedia::TYPE_PHOTO,
                'original_name' => basename($source),
                'mime_type' => File::mimeType($source) ?: 'image/jpeg',
                'size' => File::size($source),
                'order' => 0,
            ];

            if ($existingMedia) {
                if ($shouldCopy) {
                    $existingMedia->fill($mediaPayload);
                    if ($existingMedia->isDirty()) {
                        $existingMedia->save();
                    }
                }

                continue;
            }

            PublicationMedia::query()->create([
                'publication_id' => $publication->id,
                'path' => $storagePath,
                ...$mediaPayload,
            ]);
        }
    }
}
