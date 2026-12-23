<?php

namespace App\Http\Controllers;

use App\Models\Comic;
use App\Models\ComicPlaylist;
use App\Models\Shelf;
use App\Services\ReadingStatsService;
use App\Services\ShelfCatalog;
use Illuminate\Http\Request;
use Inertia\Inertia;

class HomeController extends Controller
{
    public function index(Request $request, ReadingStatsService $stats)
    {
        $user = $request->user();
        $cards = fn($query) => $query->withCard($user)->get()->map->toCard();

        $saved = $user ? ComicPlaylist::readLater($user)->comics()
            ->visible($user)->withCard($user)->limit(12)->get()->map->toCard() : [];

        return Inertia::render('Home', [
            'continueReading' => $user ? $stats->inProgress($user, 10)->map->toCard() : [],
            'latest' => $cards(
                Comic::storefront($user)->whereNotNull('published_date')
                    ->where('published_date', '<=', now()->addWeek())
                    ->orderByDesc('published_date')->orderByDesc('comics.id')->limit(16)
            ),
            'added' => $cards(Comic::storefront($user)->orderByDesc('comics.id')->limit(16)),
            'saved' => $saved,
            'shelves' => (new ShelfCatalog($user))->tree()
                ->filter(fn($s) => $s['count'] > 0 && !$s['hidden'])
                ->sortByDesc('latest')->take(12)
                ->map(fn($s) => collect($s)->except('children', 'description'))->values(),
            'today' => $user ? [
                'seconds' => $stats->todaySeconds($user),
                'goal' => $user->daily_goal_minutes ?? 15,
                'streak' => $stats->streak($user),
            ] : null,
        ]);
    }

    /** Instant results for the search overlay. */
    public function search(Request $request)
    {
        $request->validate(['q' => 'nullable|string|max:100']);
        $q = trim((string) $request->input('q'));
        if (mb_strlen($q) < 2) {
            return response()->json(['comics' => [], 'shelves' => [], 'total' => 0]);
        }

        $user = $request->user();
        $comics = Comic::visible($user)->search($q);

        return response()->json([
            'total' => (clone $comics)->count(),
            'comics' => $comics->withCard($user)
                ->orderByRaw('CASE WHEN title LIKE ? THEN 0 ELSE 1 END', [$q . '%'])
                ->orderByDesc('published_date')->orderByDesc('comics.id')
                ->limit(12)->get()->map->toCard(),
            'shelves' => Shelf::visible($user)
                ->where(fn($w) => $w->where('name', 'like', "%{$q}%")
                    ->orWhere('name', 'like', '%' . str_replace(' ', '_', $q) . '%'))
                ->orderBy('name')->limit(5)->get()
                ->map(fn(Shelf $s) => ['id' => $s->hash_id, 'name' => $s->label()]),
        ]);
    }

    public function random(Request $request)
    {
        $user = $request->user();
        $query = Comic::storefront($user);
        $unread = $user
            ? (clone $query)->whereDoesntHave('readers', fn($q) => $q->where('users.id', $user->id))
            : $query;
        $comic = $unread->inRandomOrder()->first() ?? $query->inRandomOrder()->first();

        if ($request->is('api/*')) {
            return response()->json(['id' => $comic?->hash_id]);
        }

        return $comic
            ? redirect()->route('comics.show', $comic)
            : back()->with('error', 'There is nothing in the library yet.');
    }

    /** App shell the service worker keeps for when there is no connection. */
    public function offline()
    {
        return Inertia::render('Offline');
    }
}
