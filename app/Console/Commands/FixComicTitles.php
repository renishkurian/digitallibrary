<?php

namespace App\Console\Commands;

use App\Models\Comic;
use App\Models\Setting;
use App\Services\AIService;
use App\Services\TitleFormatter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class FixComicTitles extends Command
{
    protected $signature = 'comics:fix-titles
                            {--apply : Save the new titles (without this, only show them)}
                            {--ai : Also ask the AI about the names the rules cannot read}
                            {--undo= : Put back the titles from a backup file made by --apply}';

    protected $description = 'Rewrite titles made from file names as "Vanitha 21 November 2026". Files are not renamed.';

    public function handle(AIService $ai): int
    {
        if ($this->option('undo')) {
            return $this->undo($this->option('undo'));
        }

        $changes = [];
        $unsure = [];
        $typed = 0;

        foreach (Comic::select('id', 'title', 'filename')->orderBy('id')->lazy(500) as $comic) {
            if (!TitleFormatter::isAutomatic((string) $comic->title, $comic->filename)) {
                $typed++;
                continue;
            }

            ['title' => $title, 'sure' => $sure] = TitleFormatter::format($comic->filename);
            if (!$sure) {
                $unsure[$comic->id] = $comic->filename;
            }
            if ($title !== $comic->title) {
                $changes[$comic->id] = ['old' => $comic->title, 'new' => $title];
            }
        }

        if ($this->option('ai') && Setting::get('ai_enabled') !== '1') {
            $this->warn('AI is switched off in Settings, so it was not asked.');
        } elseif ($this->option('ai')) {
            foreach ($unsure as $id => $filename) {
                $title = $ai->suggestTitle($filename);
                $this->line("AI: $filename  ->  " . ($title ?? '(no usable answer)'));
                if ($title !== null) {
                    $old = $changes[$id]['old'] ?? TitleFormatter::format($filename)['title'];
                    $changes[$id] = ['old' => $old, 'new' => $title];
                }
            }
        }

        foreach ($changes as $change) {
            $this->line("{$change['old']}  ->  {$change['new']}", null, 'v');
        }
        foreach ($unsure as $filename) {
            $this->line("unsure: $filename", null, 'v');
        }
        $this->info(count($changes) . ' titles to change, ' . count($unsure) . " names the rules are unsure of, $typed titles typed by hand and left alone.");

        if (!$this->option('apply')) {
            $this->line('Nothing was saved. Add -v to list them, --apply to save.');
            return self::SUCCESS;
        }

        if ($changes) {
            $backup = storage_path('app/title-backup-' . now()->format('Ymd-His') . '.json');
            File::ensureDirectoryExists(dirname($backup));
            File::put($backup, json_encode($changes, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

            DB::transaction(function () use ($changes) {
                foreach ($changes as $id => $change) {
                    Comic::whereKey($id)->update(['title' => $change['new']]);
                }
            });
            $this->info("Saved. Old titles are in $backup");
        }

        return self::SUCCESS;
    }

    private function undo(string $file): int
    {
        $changes = is_file($file) ? json_decode(File::get($file), true) : null;
        if (!is_array($changes)) {
            $this->error('That is not a title backup file.');
            return self::FAILURE;
        }

        $restored = 0;
        foreach ($changes as $id => $change) {
            // Titles edited since the backup are kept.
            $restored += Comic::whereKey($id)->where('title', $change['new'])->update(['title' => $change['old']]);
        }
        $this->info("$restored titles put back.");

        return self::SUCCESS;
    }
}
