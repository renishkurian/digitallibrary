<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use App\Models\Setting;

class SyncComicsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $timeout = 3600; // 1 hour
    public $tries = 1;

    public function handle()
    {
        Setting::set('sync_error', null);
        Setting::set('sync_progress', 'Starting scan...');

        try {
            // On success the command itself sets sync_status back to idle.
            if (Artisan::call('app:sync-comics') !== 0) {
                $this->fail(new \RuntimeException(trim(Artisan::output()) ?: 'Sync failed.'));
            }
        } catch (\Throwable $e) {
            $this->fail($e);
        }
    }

    /** Also runs when the worker times out, so the status never sticks on "running". */
    public function failed(?\Throwable $e): void
    {
        Log::error('Sync error: ' . $e?->getMessage());
        Setting::set('sync_status', 'error');
        Setting::set('sync_error', mb_substr($e?->getMessage() ?? 'Sync failed.', 0, 240));
    }
}
