<?php

namespace App\Console\Commands;

use App\Services\ActivityRegisterService;
use Illuminate\Console\Command;

class DeduplicateActivityEntries extends Command
{
    protected $signature = 'activity-register:dedupe
                            {--dry-run : Compter sans supprimer}';

    protected $description = 'Fusionne les doublons du registre / suivi IT (même jour, parrain, nom)';

    public function handle(ActivityRegisterService $register): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $this->info($dryRun
            ? 'Analyse des doublons (dry-run)…'
            : 'Fusion des doublons registre / suivi…');

        $result = $register->deduplicateExisting($dryRun);

        $this->table(
            ['Groupes doublons', 'Lignes à supprimer / supprimées', 'Entrées conservées'],
            [[$result['groups'], $result['deleted'], $result['kept']]]
        );

        if ($dryRun) {
            $this->comment('Aucune suppression (dry-run). Relancer sans --dry-run pour appliquer.');
        } else {
            $this->info('Déduplication terminée.');
        }

        return self::SUCCESS;
    }
}
