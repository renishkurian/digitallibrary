<?php

namespace App\Services;

use App\Models\Comic;
use App\Models\ReadingLog;
use App\Models\User;

class ReadingStatsService
{
    /** @return array<string, int> date (Y-m-d) => seconds read, oldest first, no gaps */
    public function dailySeconds(User $user, int $days): array
    {
        $from = now()->subDays($days - 1)->startOfDay();
        $logged = ReadingLog::where('user_id', $user->id)
            ->where('date', '>=', $from->toDateString())
            ->toBase()
            ->selectRaw('date, SUM(seconds_spent) as seconds')
            ->groupBy('date')
            ->get()
            ->mapWithKeys(fn($r) => [substr($r->date, 0, 10) => (int) $r->seconds]);

        $out = [];
        for ($i = 0; $i < $days; $i++) {
            $date = $from->copy()->addDays($i)->toDateString();
            $out[$date] = $logged[$date] ?? 0;
        }

        return $out;
    }

    /** Consecutive days with reading. Today not being read yet does not break it. */
    public function streak(User $user): int
    {
        $dates = ReadingLog::where('user_id', $user->id)
            ->where('seconds_spent', '>', 0)
            ->toBase()->distinct()->orderByDesc('date')->limit(400)->pluck('date')
            ->map(fn($d) => substr($d, 0, 10))->flip();

        $day = now();
        if (!isset($dates[$day->toDateString()])) {
            $day = $day->subDay();
        }

        $streak = 0;
        while (isset($dates[$day->toDateString()])) {
            $streak++;
            $day = $day->subDay();
        }

        return $streak;
    }

    public function todaySeconds(User $user): int
    {
        return (int) ReadingLog::where('user_id', $user->id)
            ->whereDate('date', now()->toDateString())->sum('seconds_spent');
    }

    /** Issues the user has opened but not finished, most recent first. */
    public function inProgress(User $user, int $limit)
    {
        return Comic::visible($user)
            ->withCard($user)
            ->join('comic_user', fn($j) => $j->on('comic_user.comic_id', '=', 'comics.id')
                ->where('comic_user.user_id', $user->id))
            ->where(fn($q) => $q->whereNull('comics.pages_count')
                ->orWhereColumn('comic_user.last_read_page', '<', 'comics.pages_count'))
            ->orderByDesc('comic_user.updated_at')
            ->select('comics.*')
            ->limit($limit)
            ->get();
    }
}
