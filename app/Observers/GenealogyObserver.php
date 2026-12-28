<?php

namespace App\Observers;

use App\Jobs\RecalculateAfterPVImport;
use App\Models\Genealogy;
use App\Support\MlmPeriod;
use Illuminate\Support\Facades\Log;

class GenealogyObserver
{
    public function created(Genealogy $genealogy): void
    {
        try {
            $userIds = [];

            if ($genealogy->user_id) {
                $userIds[] = $genealogy->user_id;
            }

            if ($genealogy->sponsor_id) {
                $userIds[] = $genealogy->sponsor_id;
            }

            if (! empty($userIds)) {
                RecalculateAfterPVImport::dispatch($userIds, MlmPeriod::current());
            }
        } catch (\Exception $e) {
            Log::error('Error in GenealogyObserver', [
                'error' => $e->getMessage(),
            ]);
        }
    }
}
