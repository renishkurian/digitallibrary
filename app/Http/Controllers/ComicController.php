<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Comic;
use App\Models\ComicBookmark;
use App\Models\ComicPlaylist;
use App\Models\ReadingLog;
use App\Models\Shelf;
use App\Services\ComicRecommendationService;
use App\Services\PageAudio;
use App\Services\ShelfCatalog;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ComicController extends Controller
{
    private const FILTERS = [
        'q', 'status', 'shelf', 'category', 'personal', 'shared', 'date_from', 'date_to',
        'series', 'publisher', 'language', 'rating_min', 'rating_max', 'year_from', 'year_to', 'sort',
    ];

    public function index(Request $request)
    {
        $user = $request->user();
        $query = Comic::visible($user)->withCard($user);

        $this->applyFilters($query, $request);
        $this->applySort($query, $request);

        $comics = $query->paginate(30)->withQueryString()->through(fn(Comic $c) => $c->toCard());

        // Infinite scroll asks for further pages as plain JSON.
        if ($request->wantsJson() && !$request->header('X-Inertia')) {
            return response()->json($comics);
        }

        return Inertia::render('Comics/Index', [
            'comics' => $comics,
            'filters' => (object) array_filter($request->only(self::FILTERS), fn($v) => $v !== null && $v !== ''),
            // Closures: skipped entirely when only the result list is reloaded.
            'facets' => fn() => $this->facets($request),
            'shelves' => fn() => (new ShelfCatalog($user))->tree()
                ->filter(fn($s) => $s['count'] > 0)
                ->map(fn($s) => [
                    'id' => $s['id'], 'name' => $s['name'], 'count' => $s['count'],
                    'children' => collect($s['children'])->map(fn($c) => collect($c)->only('id', 'name', 'count')),
                ])->values(),
            'categories' => fn() => Category::visible($user)->whereNull('parent_id')
                ->with('children:id,name,slug,parent_id')->orderBy('sort_order')->get(['id', 'name', 'slug']),
        ]);
    }

    private function applyFilters(Builder $query, Request $request): void
    {
        $user = $request->user();
        $like = fn($v) => '%' . addcslashes($v, '%_\\') . '%';

        if ($request->filled('q')) {
            $query->search($request->q);
        }
        foreach (['series', 'publisher'] as $field) {
            if ($request->filled($field)) {
                $query->where("comics.$field", 'like', $like($request->$field));
            }
        }
        if ($request->filled('language')) {
            $query->where('comics.language', $request->language);
        }
        if ($request->filled('rating_min')) {
            $query->where('comics.rating', '>=', (float) $request->rating_min);
        }
        if ($request->filled('rating_max')) {
            $query->where('comics.rating', '<=', (float) $request->rating_max);
        }
        // Plain range comparisons so the published_date index can be used.
        if ($request->filled('year_from')) {
            $query->where('comics.published_date', '>=', sprintf('%04d-01-01', $request->year_from));
        }
        if ($request->filled('year_to')) {
            $query->where('comics.published_date', '<=', sprintf('%04d-12-31', $request->year_to));
        }
        foreach (['date_from' => '>=', 'date_to' => '<='] as $param => $op) {
            if ($request->filled($param) && ($time = strtotime($request->$param))) {
                $query->where('comics.published_date', $op, date('Y-m-d', $time));
            }
        }

        $viewingOwnShelf = false;
        if ($request->filled('shelf')) {
            $ids = [];
            foreach (array_filter(array_map('trim', explode(',', $request->shelf))) as $key) {
                $shelf = ctype_digit($key) ? Shelf::visible($user)->find((int) $key) : Shelf::findByHashId($key);
                if ($shelf) {
                    $ids = array_merge($ids, [$shelf->id], $shelf->getDescendantIds());
                    $viewingOwnShelf = $viewingOwnShelf || ($user && $shelf->user_id === $user->id);
                }
            }
            $query->whereHas('shelves', fn($q) => $q->whereIn('shelves.id', array_unique($ids)));
        }

        if ($request->filled('category')) {
            $query->whereHas('categories', fn($q) => $q->where(fn($w) => $w
                ->where('categories.id', $request->category)
                ->orWhere('categories.slug', $request->category)));
        }

        if (!$user) {
            return;
        }

        $this->applyStatus($query, (string) $request->status, $user->id);

        if ($request->filled('personal')) {
            $query->where('comics.user_id', $user->id)->where('comics.is_personal', true);
        }
        if ($request->filled('shared')) {
            $query->whereHas('sharedWith', fn($q) => $q->where('users.id', $user->id));
        }

        // Comics filed on one of your private shelves stay out of the general listing.
        if (!$viewingOwnShelf && !$request->filled('personal') && !$request->filled('q') && !$request->filled('status')) {
            $query->whereDoesntHave('shelves', fn($q) => $q
                ->where('shelves.user_id', $user->id)->where('shelves.is_common', false));
        }
    }

    private function applyStatus(Builder $query, string $status, int $userId): void
    {
        $mine = fn($q) => $q->where('users.id', $userId);

        match ($status) {
            'read', 'completed' => $query->whereHas('readers', fn($q) => $mine($q)
                ->whereColumn('comic_user.last_read_page', '>=', 'comics.pages_count')),
            'reading', 'currently_reading', 'unfinished' => $query->whereHas('readers', fn($q) => $mine($q)
                ->where(fn($w) => $w->whereNull('comics.pages_count')
                    ->orWhereColumn('comic_user.last_read_page', '<', 'comics.pages_count'))),
            'unread' => $query->whereDoesntHave('readers', $mine),
            'history' => $query->whereHas('readers', $mine),
            default => null,
        };
    }

    private function applySort(Builder $query, Request $request): void
    {
        if ($request->status === 'history' && $request->user()) {
            $query->orderByDesc(DB::table('comic_user')->select('updated_at')
                ->whereColumn('comic_id', 'comics.id')->where('user_id', $request->user()->id));
            return;
        }

        match ($request->sort) {
            'oldest' => $query->orderByRaw('comics.published_date IS NULL')->orderBy('comics.published_date'),
            'title' => $query->orderBy('comics.title'),
            'added' => null,
            'rating' => $query->orderByDesc('comics.rating'),
            'popular' => $query->withCount('readers')->orderByDesc('readers_count'),
            default => $query->orderByRaw('comics.published_date IS NULL')->orderByDesc('comics.published_date'),
        };
        $query->orderByDesc('comics.id');
    }

    /** Distinct metadata values for the filter dropdowns, limited to what the user may see. */
    private function facets(Request $request): array
    {
        $values = fn(string $column, int $limit) => Comic::visible($request->user())
            ->whereNotNull($column)->where($column, '!=', '')
            ->distinct()->orderBy($column)->limit($limit)->pluck($column);

        return [
            'series' => $values('series', 200),
            'publishers' => $values('publisher', 150),
            'languages' => $values('language', 50),
        ];
    }

    public function calendar(Request $request)
    {
        $data = $request->validate([
            'month' => 'nullable|integer|between:1,12',
            'year' => 'nullable|integer|between:1800,2200',
            'shelf' => 'nullable|string',
        ]);
        $user = $request->user();
        $start = now()->setDate((int) ($data['year'] ?? now()->year), (int) ($data['month'] ?? now()->month), 1)->startOfDay();

        $query = Comic::visible($user);
        $shelf = filled($data['shelf'] ?? null) ? Shelf::findByHashId($data['shelf']) : null;
        if ($shelf) {
            $ids = array_merge([$shelf->id], $shelf->getDescendantIds());
            $query->whereHas('shelves', fn($q) => $q->whereIn('shelves.id', $ids));
        }

        // Only years that have an issue this visitor can open, newest first.
        $years = (clone $query)->whereBetween('comics.published_date', ['1800-01-01', '2200-12-31'])
            ->selectRaw('DISTINCT SUBSTR(comics.published_date, 1, 4) AS issue_year')
            ->orderByDesc('issue_year')->toBase()->pluck('issue_year')->map(fn($y) => (int) $y);

        return Inertia::render('Comics/Calendar', [
            'comics' => $query->withCard($user)
                ->whereBetween('published_date', [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()])
                ->orderBy('published_date')->orderBy('title')
                ->get()->map->toCard(),
            'month' => $start->month,
            'year' => $start->year,
            'years' => $years,
            'today' => now()->toDateString(),
            'magazines' => fn() => Shelf::visible($user)->whereNull('parent_id')->whereHas('comics', fn($q) => $q->visible($user))
                ->orderBy('name')->get()->map(fn($s) => ['id' => $s->hash_id, 'name' => $s->label()]),
            'currentShelfId' => $shelf?->hash_id,
        ]);
    }

    public function show(Request $request, Comic $comic)
    {
        $user = $request->user();
        abort_unless($comic->isVisibleTo($user), 404);

        $comic->load(['shelves', 'categories:id,name,slug', 'readers' => fn($q) => $q->where('users.id', $user?->id ?? 0)]);
        [$previous, $next] = $this->neighbours($comic, $user);

        return Inertia::render('Comics/Show', [
            'comic' => [
                ...$comic->toCard(),
                'series' => $comic->series,
                'author' => $comic->author,
                'publisher' => $comic->publisher,
                'language' => $comic->language,
                'description' => $comic->description,
                'summary' => $comic->ai_summary,
                'tags' => $comic->tags ?? [],
                'shelfId' => $comic->shelves->first()?->hash_id,
                'readers' => $comic->readers()->count(),
            ],
            'bookmarks' => $user ? ComicBookmark::where('user_id', $user->id)->where('comic_id', $comic->id)
                ->orderBy('page_number')->get(['id', 'page_number', 'note']) : [],
            'canListen' => $user && PageAudio::available(),
            'previous' => $previous,
            'next' => $next,
            'similar' => app(ComicRecommendationService::class)->similar($comic, 10)->map->toCard()->values(),
        ]);
    }

    /** The issues published just before and after this one on the same shelf. */
    private function neighbours(Comic $comic, $user): array
    {
        $shelf = $comic->shelves->first();
        if (!$shelf) {
            return [null, null];
        }

        $issues = Comic::visible($user)
            ->whereHas('shelves', fn($q) => $q->where('shelves.id', $shelf->id))
            ->orderByRaw('published_date IS NULL')->orderBy('published_date')->orderBy('title')->orderBy('id')
            ->get(['id', 'title', 'published_date', 'thumbnail', 'pages_count']);

        $at = $issues->search(fn($c) => $c->id === $comic->id);
        $card = fn($i) => $at !== false && $i >= 0 && isset($issues[$i]) ? [
            ...$issues[$i]->toCard(), 'shelf' => $shelf->label(),
        ] : null;

        return [$card($at - 1), $card($at + 1)];
    }

    /** Everything the long-press action sheet shows for one comic. */
    public function quick(Request $request, Comic $comic)
    {
        $user = $request->user();
        abort_unless($comic->isVisibleTo($user), 404);

        $comic->load(['shelves', 'readers' => fn($q) => $q->where('users.id', $user?->id ?? 0)]);
        $readLater = $user ? ComicPlaylist::readLater($user) : null;

        return response()->json([
            ...$comic->toCard(),
            'shelfId' => $comic->shelves->first()?->hash_id,
            'summary' => $comic->ai_summary ?: $comic->description,
            'tags' => $comic->tags ?? [],
            'shareUrl' => $comic->share_url,
            'editId' => $user?->isAdmin() ? $comic->id : null,
            'saved' => $readLater?->comics()->whereKey($comic->id)->exists() ?? false,
            'lists' => $user ? ComicPlaylist::where('user_id', $user->id)->where('id', '!=', $readLater->id)
                ->withExists(['comics as has' => fn($q) => $q->whereKey($comic->id)])
                ->orderBy('name')->get(['id', 'name']) : [],
            'personalShelves' => $user ? Shelf::where('user_id', $user->id)
                ->orderBy('name')->get()->map(fn($s) => [
                    'id' => $s->id, 'name' => $s->label(), 'has' => $comic->shelves->contains('id', $s->id),
                ]) : [],
        ]);
    }

    public function toggleSaved(Request $request, Comic $comic)
    {
        abort_unless($comic->isVisibleTo($request->user()), 404);
        $list = ComicPlaylist::readLater($request->user());

        if ($list->comics()->whereKey($comic->id)->exists()) {
            $list->comics()->detach($comic->id);
            return response()->json(['saved' => false]);
        }

        $list->addComic($comic);
        return response()->json(['saved' => true]);
    }

    public function addToPersonalShelf(Request $request, Comic $comic)
    {
        $request->validate(['shelf_id' => 'required|exists:shelves,id']);
        $shelf = Shelf::findOrFail($request->shelf_id);

        abort_unless($shelf->user_id === $request->user()->id, 403);
        abort_unless($comic->isVisibleTo($request->user()), 404);

        $comic->shelves()->syncWithoutDetaching([$shelf->id]);

        return $request->wantsJson()
            ? response()->json(['ok' => true])
            : back()->with('success', 'Added to shelf: ' . $shelf->label());
    }

    public function addBookmark(Request $request, Comic $comic)
    {
        $data = $request->validate([
            'page_number' => 'required|integer|min:1',
            'note' => 'nullable|string|max:500',
        ]);
        abort_unless($comic->isVisibleTo($request->user()), 404);

        $bookmark = ComicBookmark::updateOrCreate(
            ['user_id' => $request->user()->id, 'comic_id' => $comic->id, 'page_number' => $data['page_number']],
            ['note' => $data['note'] ?? null]
        );

        return response()->json(['bookmark' => $bookmark->only(['id', 'page_number', 'note'])]);
    }

    public function removeBookmark(Request $request, Comic $comic, ComicBookmark $bookmark)
    {
        abort_unless($bookmark->user_id === $request->user()->id && $bookmark->comic_id === $comic->id, 403);
        $bookmark->delete();

        return response()->json(['success' => true]);
    }

    public function serve(Request $request, Comic $comic)
    {
        abort_unless($comic->isVisibleTo($request->user()), 403);

        return $this->pdf($comic);
    }

    /** Public link created by someone who already has access to the comic. */
    public function share(string $id)
    {
        try {
            $comic = Comic::findOrFail(decrypt($id));
        } catch (DecryptException) {
            abort(404);
        }

        return $this->pdf($comic);
    }

    private function pdf(Comic $comic): BinaryFileResponse
    {
        $path = $comic->absolutePath();

        abort_unless(is_file($path), 404, 'The PDF for this comic is missing from the server.');
        abort_unless(is_readable($path), 503, 'The server is not allowed to read this PDF yet.');

        // Issues never change in place, so let the browser keep what it already downloaded.
        $response = response()->file($path, [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, max-age=604800',
        ]);

        return $response->setContentDisposition(
            'inline',
            str_replace(['/', '\\'], '-', $comic->filename),
            preg_replace('/[^\x20-\x24\x26-\x7e]|[\/\\\\]/', '_', $comic->filename)
        );
    }

    /** Mark finished, or back to unread. */
    public function toggleRead(Request $request, Comic $comic)
    {
        abort_unless($comic->isVisibleTo($request->user()), 404);

        $reads = $request->user()->readComics();
        $row = (clone $reads)->whereKey($comic->id)->first();
        $finished = $row && Comic::progressFor($row->pivot, $comic->pages_count)['finished'];

        if ($finished) {
            $reads->detach($comic->id);
        } else {
            $reads->syncWithoutDetaching([$comic->id => ['last_read_page' => $comic->pages_count ?: 1]]);
        }

        return $request->wantsJson() ? response()->json(['finished' => !$finished]) : back();
    }

    public function updateLastReadPage(Request $request, Comic $comic)
    {
        return $this->syncReadingTime($request->merge(['seconds' => 0]), $comic);
    }

    public function syncReadingTime(Request $request, Comic $comic)
    {
        $data = $request->validate([
            'page' => 'nullable|integer|min:1',
            'seconds' => 'required|integer|min:0',
            'total_pages' => 'nullable|integer|min:1',
        ]);

        $user = $request->user();
        abort_unless($comic->isVisibleTo($user), 404);
        // The reader reports every 30 s; anything much longer is a sleeping laptop, not reading.
        $seconds = min((int) $data['seconds'], 300);

        DB::transaction(function () use ($user, $comic, $data, $seconds) {
            $user->readComics()->syncWithoutDetaching([$comic->id]);
            $user->readComics()->updateExistingPivot($comic->id, array_filter([
                'total_seconds_spent' => DB::raw('total_seconds_spent + ' . $seconds),
                'last_read_page' => $data['page'] ?? null,
                'updated_at' => now(),
            ]));

            if ($seconds > 0) {
                $today = now()->toDateString();
                $log = ReadingLog::where('user_id', $user->id)->where('comic_id', $comic->id)
                    ->whereDate('date', $today)->first()
                    ?? ReadingLog::create([
                        'user_id' => $user->id, 'comic_id' => $comic->id, 'date' => $today, 'seconds_spent' => 0,
                    ]);
                $log->increment('seconds_spent', $seconds);
            }

            // The reader has the real document open, so its page count is authoritative.
            if (!empty($data['total_pages']) && !$comic->pages_count) {
                $comic->update(['pages_count' => $data['total_pages']]);
            }
        });

        return response()->json(['success' => true]);
    }
}
