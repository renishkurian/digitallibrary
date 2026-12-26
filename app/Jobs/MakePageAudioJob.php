<?php

namespace App\Jobs;

use App\Models\Comic;
use App\Services\PageAudio;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class MakePageAudioJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    // Must stay below the connection's retry_after.
    public int $timeout = 600;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public Comic $comic, public int $page) {}

    public function handle(PageAudio $audio): void
    {
        $audio->make($this->comic, $this->page);
    }

    public function failed(): void
    {
        app(PageAudio::class)->fail($this->comic, $this->page);
    }
}
