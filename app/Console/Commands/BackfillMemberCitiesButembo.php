<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Remplit city=Butembo uniquement pour les membres SANS ville,
 * dont le code membre (sponsor_id) commence par les préfixes Butembo.
 * Ne modifie jamais un membre qui a déjà une ville.
 */
class BackfillMemberCitiesButembo extends Command
{
    protected $signature = 'members:backfill-city-butembo
                            {--dry-run : Afficher le décompte sans écrire}
                            {--force : Exécuter sans confirmation}';

    protected $description = 'Backfill city=Butembo pour membres sans ville (préfixes codes Butembo)';

    /** @return list<string> */
    public static function butemboPrefixes(): array
    {
        $prefixes = [
            '5114', '5115', '5117', '5118', '5119',
            '5120', '5122', '5123', '5124',
        ];

        // « 5150 jusqu’à 59 » → 5150 … 5159
        for ($i = 5150; $i <= 5159; $i++) {
            $prefixes[] = (string) $i;
        }

        return $prefixes;
    }

    public function handle(): int
    {
        $prefixes = self::butemboPrefixes();
        $dryRun = (bool) $this->option('dry-run');

        $base = User::query()
            ->where(function ($q) {
                $q->where('user_type', 'member')
                    ->orWhereHas('roles', fn ($r) => $r->where('name', 'user'));
            })
            ->where(function ($q) {
                $q->whereNull('city')->orWhere('city', '');
            })
            ->where(function ($q) use ($prefixes) {
                foreach ($prefixes as $prefix) {
                    $q->orWhere('sponsor_id', 'like', $prefix.'%');
                }
            });

        $candidates = (clone $base)
            ->orderBy('sponsor_id')
            ->get(['id', 'name', 'sponsor_id', 'city']);

        $alreadyFilled = User::query()
            ->where(function ($q) {
                $q->where('user_type', 'member')
                    ->orWhereHas('roles', fn ($r) => $r->where('name', 'user'));
            })
            ->whereNotNull('city')
            ->where('city', '!=', '')
            ->where(function ($q) use ($prefixes) {
                foreach ($prefixes as $prefix) {
                    $q->orWhere('sponsor_id', 'like', $prefix.'%');
                }
            })
            ->count();

        $this->info('Préfixes Butembo : '.implode(', ', $prefixes));
        $this->info('Membres déjà avec ville (préfixes Butembo, non touchés) : '.$alreadyFilled);
        $this->info('Candidats sans ville à remplir : '.$candidates->count());

        if ($candidates->isEmpty()) {
            $this->warn('Rien à faire.');

            return self::SUCCESS;
        }

        $byPrefix = [];
        foreach ($candidates as $user) {
            $code = (string) $user->sponsor_id;
            $matched = '????';
            foreach ($prefixes as $prefix) {
                if (str_starts_with($code, $prefix)) {
                    $matched = $prefix;
                    break;
                }
            }
            $byPrefix[$matched] = ($byPrefix[$matched] ?? 0) + 1;
        }
        ksort($byPrefix);
        $this->table(['Préfixe', 'Nb'], collect($byPrefix)->map(fn ($n, $p) => [$p, $n])->values()->all());

        $this->line('Échantillon :');
        foreach ($candidates->take(20) as $user) {
            $this->line(sprintf('  %s — %s', $user->sponsor_id, $user->name));
        }
        if ($candidates->count() > 20) {
            $this->line('  …');
        }

        if ($dryRun) {
            $this->comment('Dry-run : aucune écriture.');

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm('Écrire city=Butembo pour '.$candidates->count().' membre(s) ?', false)) {
            $this->warn('Annulé.');

            return self::SUCCESS;
        }

        $ids = $candidates->pluck('id')->all();
        $updated = 0;

        DB::transaction(function () use ($ids, &$updated) {
            // Double garde : city encore vide au moment de l’UPDATE
            $updated = User::query()
                ->whereIn('id', $ids)
                ->where(function ($q) {
                    $q->whereNull('city')->orWhere('city', '');
                })
                ->update(['city' => 'Butembo']);
        });

        $this->info("Mis à jour : {$updated} membre(s) → city=Butembo.");

        return self::SUCCESS;
    }
}
