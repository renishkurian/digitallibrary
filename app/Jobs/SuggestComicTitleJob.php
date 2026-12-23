<?php

namespace App\Jobs;

use App\Models\Comic;
use App\Models\Setting;
use App\Services\AIService;
use App\Services\TitleFormatter;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Asks the AI for a title when the file name is one the naming rules cannot read. */
class SuggestComicTitleJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $timeout = 600;

    public $tries = 1;

    public function __construct(public Comic $comic)
    {
    }

    public static function dispatchIfUnsure(Comic $comic): bool
    {
        if (Setting::get('ai_enabled') !== '1' || TitleFormatter::format($comic->filename)['sure']) {
            return false;
        }

        self::dispatch($comic);

        return true;
    }

    public function handle(AIService $ai): void
    {
        // Someone may have typed a title while this waited in the queue.
        if (!TitleFormatter::isAutomatic((string) $this->comic->title, $this->comic->filename)) {
            return;
        }

        if ($title = $ai->suggestTitle($this->comic->filename)) {
            $this->comic->update(['title' => $title]);
        }
    }
}
