<?php

namespace App\Services;

use App\Jobs\MakePageAudioJob;
use App\Models\Comic;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

/** Spoken pages. Each is made the first time someone listens to it, then kept. */
class PageAudio
{
    public function __construct(private PageText $text) {}

    public static function available(): bool
    {
        $audio = config('comics.audio');

        return is_executable($audio['piper'])
            && collect($audio['voices'])->every(fn($voice) => is_file("{$audio['voice_dir']}/$voice.onnx"));
    }

    public static function directory(Comic $comic): string
    {
        return rtrim(config('comics.audio.dir'), '/') . '/' . $comic->id;
    }

    public function path(Comic $comic, int $page): string
    {
        return self::directory($comic) . "/$page.mp3";
    }

    /**
     * Where a page stands, starting work on it if nobody has.
     *
     * @return string ready, silent (nothing to read), working or failed
     */
    public function prepare(Comic $comic, int $page): string
    {
        if ($done = $this->finished($comic, $page)) {
            return $done;
        }

        // Expires, so a page lost to a restarted worker is tried again.
        if (Cache::add($this->key($comic, $page), 'working', 900)) {
            MakePageAudioJob::dispatch($comic, $page)->onQueue(config('comics.audio.queue'));
        }

        return $this->finished($comic, $page) ?? Cache::get($this->key($comic, $page), 'working');
    }

    public function make(Comic $comic, int $page): void
    {
        if (!$this->finished($comic, $page)) {
            File::ensureDirectoryExists(self::directory($comic));
            $text = $this->text->read($comic->absolutePath(), $page);
            $text === '' ? File::put($this->silentMark($comic, $page), '') : $this->speak($text, $this->path($comic, $page));
        }
        Cache::forget($this->key($comic, $page));
    }

    /** Remembered briefly, so a broken page is not retried by every listener at once. */
    public function fail(Comic $comic, int $page): void
    {
        Cache::put($this->key($comic, $page), 'failed', 15);
    }

    private function finished(Comic $comic, int $page): ?string
    {
        return match (true) {
            is_file($this->path($comic, $page)) => 'ready',
            is_file($this->silentMark($comic, $page)) => 'silent',
            default => null,
        };
    }

    private function speak(string $text, string $target): void
    {
        $audio = config('comics.audio');
        $malayalam = preg_match_all('/\p{Malayalam}/u', $text) > preg_match_all('/\p{Latin}/u', $text);
        $voice = $audio['voices'][$malayalam ? 'ml' : 'en'];
        $temp = tempnam(sys_get_temp_dir(), 'say_');

        try {
            (new Process([$audio['piper'], '-m', "{$audio['voice_dir']}/$voice.onnx", '--sentence-silence', '0.35', '-f', "$temp.wav"], input: $text))
                ->setTimeout(400)->mustRun();
            (new Process(['ffmpeg', '-v', 'error', '-y', '-i', "$temp.wav", '-ac', '1', '-b:a', '48k', "$temp.mp3"]))
                ->setTimeout(60)->mustRun();
            // Put in place whole, so nobody is served half a page.
            File::move("$temp.mp3", "$target.part");
            File::move("$target.part", $target);
        } finally {
            File::delete([$temp, "$temp.wav", "$temp.mp3"]);
        }
    }

    private function silentMark(Comic $comic, int $page): string
    {
        return self::directory($comic) . "/$page.silent";
    }

    private function key(Comic $comic, int $page): string
    {
        return "page-audio:{$comic->id}:$page";
    }
}
