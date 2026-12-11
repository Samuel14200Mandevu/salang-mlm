<?php

namespace App\Jobs;

use App\Models\Publication;
use App\Services\PublicationMemberNotifier;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class NotifyPublicationPublished implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;

    public int $tries = 2;

    public function __construct(
        public int $publicationId
    ) {}

    public function handle(PublicationMemberNotifier $notifier): void
    {
        $publication = Publication::query()->find($this->publicationId);

        if (! $publication || ! $publication->is_published) {
            return;
        }

        $sent = $notifier->notifyAllMembers($publication);

        Log::info('Notifications publication envoyées', [
            'publication_id' => $this->publicationId,
            'sent' => $sent,
        ]);
    }
}
