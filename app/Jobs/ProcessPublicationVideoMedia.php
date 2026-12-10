<?php

namespace App\Jobs;

use App\Models\PublicationMedia;
use App\Services\PublicationMediaStorage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessPublicationVideoMedia implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 120;

    public int $tries = 2;

    public function __construct(
        public int $mediaId
    ) {}

    public function handle(PublicationMediaStorage $storage): void
    {
        $media = PublicationMedia::query()->find($this->mediaId);

        if (! $media || $media->type !== PublicationMedia::TYPE_VIDEO) {
            return;
        }

        $storage->processVideoAsync($media);
    }
}
