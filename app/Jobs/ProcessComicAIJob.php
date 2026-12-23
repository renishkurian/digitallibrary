<?php

namespace App\Jobs;

use App\Models\Comic;
use App\Services\ComicAiProcessor;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Runs inside the queue worker, so the number of workers limits how many comics are
 * processed at once: queueing the whole library cannot start thousands of processes.
 */
class ProcessComicAIJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    // Local models can take minutes. Must stay below the connection's retry_after.
    public $timeout = 600;

    public $tries = 2;

    public $comic;
    public $userId;

    public function __construct(Comic $comic, ?int $userId = null)
    {
        $this->comic = $comic;
        $this->userId = $userId;
    }

    public function handle(ComicAiProcessor $processor): void
    {
        // Failures are logged by the processor; retrying a bad PDF would not help.
        $processor->process($this->comic, $this->userId);
    }

    public function failed(?\Throwable $exception): void
    {
        Log::error("ProcessComicAIJob failed for comic {$this->comic->id}: " . ($exception?->getMessage() ?? 'Unknown error'));
    }
}
