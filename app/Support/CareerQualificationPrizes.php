<?php

namespace App\Support;

use App\Models\Publication;
use App\Models\PublicationMedia;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Throwable;

class CareerQualificationPrizes
{
    /** @return array<int, array<string, mixed>> */
    public static function levels(): array
    {
        return config('career_qualification_prizes.levels', []);
    }

    /** @return array<string, array{label: string, short: string}> */
    public static function walletBonusTypes(): array
    {
        return config('career_qualification_prizes.wallet_bonus_types', []);
    }

    /**
     * URL image d’un niveau : même source que Services (média publication),
     * y compris si le titre a été renommé (ex. « Niveau 9 : … » vs « Niveau 9 — … »).
     */
    public static function imageUrlForLevel(int $level): ?string
    {
        $data = self::levels()[$level] ?? [];
        $disk = Storage::disk('public');

        // 1) Média de la publication Services « Bonus carrière · Niveau N … »
        $fromPublication = self::publicationImageUrlForLevel($level, $data['publication']['title'] ?? null);
        if (is_string($fromPublication) && $fromPublication !== '') {
            return $fromPublication;
        }

        // 2) Copie storage sync publications/career/level-{n}.*
        foreach (['jpg', 'jpeg', 'png', 'webp'] as $ext) {
            $storagePath = 'publications/career/level-'.$level.'.'.$ext;
            if ($disk->exists($storagePath)) {
                return $disk->url($storagePath).'?v='.$disk->lastModified($storagePath);
            }
        }

        // 3) Fichier catalogue public/
        $imagePath = $data['image'] ?? null;
        if (! is_string($imagePath) || $imagePath === '') {
            return null;
        }

        $absolute = public_path($imagePath);
        $imageUrl = asset($imagePath);
        if (is_file($absolute)) {
            $imageUrl .= '?v='.filemtime($absolute);
        }

        return $imageUrl;
    }

    /**
     * Image affichée comme dans Services : 1ʳᵉ photo de la pub carrière du niveau,
     * en préférant un upload admin (publications/{id}/…) au fichier sync career/.
     */
    protected static function publicationImageUrlForLevel(int $level, ?string $exactTitle): ?string
    {
        if (! Schema::hasTable('publications') || ! Schema::hasTable('publication_medias')) {
            return null;
        }

        try {
            $publication = Publication::query()
                ->where('type', Publication::TYPE_PROMOTION)
                ->where(function ($query) use ($exactTitle, $level) {
                    if (is_string($exactTitle) && $exactTitle !== '') {
                        $query->where('title', $exactTitle);
                    }
                    $query->orWhere('title', 'like', 'Bonus carrière%Niveau '.$level.'%');
                })
                ->orderByRaw(
                    'CASE WHEN title = ? THEN 0 ELSE 1 END',
                    [is_string($exactTitle) ? $exactTitle : '']
                )
                ->orderByDesc('id')
                ->first();

            if (! $publication) {
                return null;
            }

            $photos = $publication->medias
                ->filter(function (PublicationMedia $media) {
                    $path = (string) $media->path;
                    if ($path === '') {
                        return false;
                    }
                    if ($media->type === PublicationMedia::TYPE_PHOTO) {
                        return true;
                    }
                    if (str_starts_with((string) $media->mime_type, 'image/')) {
                        return true;
                    }

                    return (bool) preg_match('/\.(jpe?g|png|webp|gif)$/i', $path);
                })
                ->values();

            if ($photos->isEmpty()) {
                return null;
            }

            // Upload Services / admin en priorité sur le fichier catalogue sync.
            $cover = $photos->first(
                fn (PublicationMedia $media) => ! str_starts_with((string) $media->path, 'publications/career/')
            ) ?? $photos->first();

            return $cover?->url;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Niveaux carrière pour l’UI portefeuille (grade, récompense, image, débloqué).
     *
     * @return list<array{level: int, rank_name: string, reward: string, image_url: ?string, unlocked: bool}>
     */
    public static function forWallet(User $user): array
    {
        $currentLevel = max(0, (int) ($user->rank_level ?? $user->rank?->level ?? 0));
        $items = [];

        foreach (self::levels() as $level => $data) {
            $level = (int) $level;

            $items[] = [
                'level' => $level,
                'rank_name' => MlmRank::label($level),
                'reward' => $data['reward'] ?? '',
                'image_url' => self::imageUrlForLevel($level),
                'unlocked' => $currentLevel >= $level,
            ];
        }

        return $items;
    }

    /**
     * @return list<array{level: int, prize: string}>
     */
    public static function earnedPrizesList(User $user): array
    {
        $currentLevel = max(0, (int) ($user->rank_level ?? $user->rank?->level ?? 0));
        $prizes = [];

        foreach (self::levels() as $level => $data) {
            $level = (int) $level;
            if ($currentLevel >= $level) {
                $prizes[] = [
                    'level' => $level,
                    'prize' => $data['reward'] ?? '',
                ];
            }
        }

        return $prizes;
    }

    /**
     * Progression bonus carrière pour l’UI membre (carte + détail encouragement).
     *
     * @return array{
     *   current_level: int,
     *   unlocked_count: int,
     *   total_count: int,
     *   current: ?array{level: int, rank_name: string, reward: string, image_url: ?string},
     *   next: ?array{level: int, rank_name: string, reward: string, image_url: ?string},
     *   complete: bool
     * }
     */
    public static function memberProgress(User $user): array
    {
        $items = self::forWallet($user);
        $unlocked = array_values(array_filter($items, fn (array $item) => $item['unlocked']));
        $locked = array_values(array_filter($items, fn (array $item) => ! $item['unlocked']));

        $current = $unlocked !== [] ? $unlocked[array_key_last($unlocked)] : null;
        $next = $locked !== [] ? $locked[0] : null;

        $strip = static function (?array $item): ?array {
            if ($item === null) {
                return null;
            }

            return [
                'level' => (int) $item['level'],
                'rank_name' => (string) $item['rank_name'],
                'reward' => (string) $item['reward'],
                'image_url' => $item['image_url'] ?? null,
            ];
        };

        return [
            'current_level' => max(0, (int) ($user->rank_level ?? $user->rank?->level ?? 0)),
            'unlocked_count' => count($unlocked),
            'total_count' => count($items),
            'current' => $strip($current),
            'next' => $strip($next),
            'complete' => $next === null && $unlocked !== [],
        ];
    }
}
