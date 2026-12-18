<?php

namespace App\Jobs;

use App\Support\MediaStorage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessMedia implements ShouldQueue
{
    use Queueable;

    // A photo that fails once is marked failed; the owner uploads it again.
    public int $tries = 1;

    public int $timeout = 120;

    public function __construct(public readonly int $mediaId)
    {
        $this->afterCommit();
    }

    public function handle(): void
    {
        MediaStorage::process($this->mediaId);
    }
}
