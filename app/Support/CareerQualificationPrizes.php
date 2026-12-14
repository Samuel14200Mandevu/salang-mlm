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
     * URL image d’un niveau : média publication (admin) en priorité, sinon fichier public/.
     */
    public static function imageUrlForLevel(int $level): ?string
    {
        $data = self::levels()[$level] ?? [];
        $disk = Storage::disk('public');

        // 1) Média lié à la publication « Bonus carrière » (peut avoir été remplacé en admin)
        $title = $data['publication']['title'] ?? null;
        if (is_string($title) && $title !== '' && Schema::hasTable('publications') && Schema::hasTable('publication_media')) {
            try {
                $publicationId = Publication::query()
                    ->where('title', $title)
                    ->where('type', Publication::TYPE_PROMOTION)
                    ->value('id');

                if ($publicationId) {
                    $media = PublicationMedia::query()
                        ->where('publication_id', $publicationId)
                        ->orderBy('order')
                        ->get()
                        ->first(function (PublicationMedia $m) {
                            $path = (string) $m->path;
                            if ($path === '') {
                                return false;
                            }
                            if (str_starts_with((string) $m->mime_type, 'image/')) {
                                return true;
                            }

                            return (bool) preg_match('/\.(jpe?g|png|webp|gif)$/i', $path);
                        });

                    if ($media && $disk->exists($media->path)) {
                        return $media->url;
                    }
                }
            } catch (Throwable) {
                // Repli public/storage si la BDD publications est indisponible.
            }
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
