<?php

namespace App\Http\Controllers;

use App\Models\Comic;
use App\Models\ReadingLog;
use App\Models\Setting;
use App\Models\Shelf;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Inertia;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        // Everyone lands here after signing in; only admins have a dashboard.
        if (!$request->user()->isAdmin()) {
            return redirect()->route('home');
        }

        $from = now()->subDays(13);
        $logged = ReadingLog::where('date', '>=', $from->toDateString())->toBase()
            ->selectRaw('date, SUM(seconds_spent) as seconds')->groupBy('date')->get()
            ->mapWithKeys(fn($r) => [substr($r->date, 0, 10) => (int) $r->seconds]);

        return Inertia::render('Admin/Dashboard', [
            'stats' => [
                'comics' => Comic::count(),
                'shelves' => Shelf::count(),
                'users' => User::count(),
                'bytes' => (int) Comic::sum('file_size'),
            ],
            'attention' => [
                'pending' => Comic::where('is_approved', false)->where('is_personal', false)->count(),
                'hidden' => Comic::where('is_hidden', true)->count(),
                'noCover' => Comic::whereNull('thumbnail')->count(),
                'trash' => Comic::onlyTrashed()->count(),
            ],
            'system' => $this->system(),
            'activity' => collect(range(0, 13))->map(fn($i) => [
                'date' => $d = $from->copy()->addDays($i)->toDateString(),
                'seconds' => $logged[$d] ?? 0,
            ]),
            'recent' => Comic::with('shelves:id,name')->latest('id')->take(8)->get()
                ->map(fn($c) => [...$c->toCard(), 'key' => $c->id, 'approved' => $c->is_approved, 'added' => $c->created_at?->diffForHumans()]),
            'popular' => Comic::with('shelves:id,name')->withCount('readers')->has('readers')
                ->orderByDesc('readers_count')->take(5)->get()
                ->map(fn($c) => [...$c->toCard(), 'readers' => $c->readers_count]),
        ]);
    }

    private function system(): array
    {
        $base = config('comics.base_dir');
        $try = function (callable $fn) {
            try {
                return $fn();
            } catch (\Throwable) {
                return null;
            }
        };

        return [
            'library' => is_dir($base) && is_readable($base),
            'diskFree' => is_dir($base) ? (int) @disk_free_space($base) : null,
            'diskTotal' => is_dir($base) ? (int) @disk_total_space($base) : null,
            'queued' => $try(fn() => Queue::size()),
            'failed' => $try(fn() => DB::table('failed_jobs')->count()),
            'syncStatus' => Setting::get('sync_status', 'idle'),
            'lastSync' => Setting::get('last_sync_at'),
            'aiEnabled' => Setting::get('ai_enabled', '0') === '1',
        ];
    }
}
