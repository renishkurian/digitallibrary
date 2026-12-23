<?php

namespace App\Http\Controllers;

use App\Models\Comic;
use App\Models\Shelf;
use App\Services\ShelfCatalog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\Auth;

class ShelfController extends Controller
{
    public function index(Request $request)
    {
        return Inertia::render('Shelves/Index', [
            'shelves' => (new ShelfCatalog($request->user()))->tree()
                ->filter(fn($s) => $s['count'] > 0)
                ->map(fn($s) => [...$s, 'children' => count($s['children'])])->values(),
        ]);
    }

    public function show(Shelf $shelf, Request $request)
    {
        $user = $request->user();
        abort_unless(Shelf::visible($user)->whereKey($shelf->id)->exists(), 404);

        $ids = array_merge([$shelf->id], $shelf->getDescendantIds());
        $comics = Comic::visible($user)->withCard($user)
            ->whereHas('shelves', fn($q) => $q->whereIn('shelves.id', $ids))
            ->orderByRaw('published_date IS NULL')
            ->when(
                $request->sort === 'oldest',
                fn($q) => $q->orderBy('published_date')->orderBy('title'),
                fn($q) => $q->orderByDesc('published_date')->orderBy('title')
            )
            ->paginate(30)->withQueryString()->through(fn(Comic $c) => $c->toCard());

        if ($request->wantsJson() && !$request->header('X-Inertia')) {
            return response()->json($comics);
        }

        $catalog = new ShelfCatalog($user);

        return Inertia::render('Shelves/Show', [
            'shelf' => [
                ...collect($catalog->node($shelf))->except('children')->all(),
                'parent' => $shelf->parent ? ['id' => $shelf->parent->hash_id, 'name' => $shelf->parent->label()] : null,
            ],
            'children' => collect($catalog->childrenOf($shelf))
                ->map(fn($c) => [...$c, 'children' => count($c['children'])])->values(),
            'comics' => $comics,
            'sort' => $request->sort === 'oldest' ? 'oldest' : 'newest',
        ]);
    }

    public function adminIndex()
    {
        $all = Shelf::with('user:id,name')->withCount('comics')->orderBy('name')->get();
        $rows = [];
        $concealed = array_flip(Shelf::hiddenIds());

        // Depth-first, so the page can indent children under their parent.
        $walk = function ($parentId, int $depth) use (&$walk, &$rows, $all, $concealed) {
            foreach ($all->where('parent_id', $parentId) as $shelf) {
                $rows[] = [
                    ...$shelf->only('id', 'name', 'description', 'parent_id', 'is_hidden', 'is_common', 'comics_count'),
                    'label' => $shelf->label(),
                    // Hidden itself, or inside a shelf that is.
                    'concealed' => isset($concealed[$shelf->id]),
                    'cover' => $shelf->cover_image ? '/shelves/' . $shelf->cover_image : null,
                    'owner' => $shelf->user?->name,
                    'depth' => $depth,
                    'public_id' => $shelf->hash_id,
                ];
                $walk($shelf->id, $depth + 1);
            }
        };
        $walk(null, 0);

        return Inertia::render('Admin/Shelves/Index', ['shelves' => $rows]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'parent_id' => 'nullable|exists:shelves,id',
            'is_hidden' => 'required|boolean',
            'is_common' => 'boolean',
            'cover_image' => 'nullable|image|max:2048',
        ]);

        $name = $request->name;
        // If name only contains English characters, numbers, and basic punctuation, convert to Title Case
        if (preg_match('/^[a-zA-Z0-9\s\-_\.,\'"!?()]+$/', $name)) {
            $name = ucwords(strtolower($name));
        }

        $shelf = Shelf::create([
            'name' => $name,
            'description' => $request->description,
            'parent_id' => $request->parent_id,
            'is_hidden' => $request->is_hidden,
            'is_common' => $request->boolean('is_common', true),
            'user_id' => Auth::id(),
        ]);

        if ($request->hasFile('cover_image')) {
            $file = $request->file('cover_image');
            $filename = $file->hashName();
            $file->move(public_path('shelves'), $filename);
            $shelf->update(['cover_image' => $filename]);
        }

        return back()->with('success', 'Shelf created successfully.');
    }

    public function update(Request $request, Shelf $shelf)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'parent_id' => 'nullable|exists:shelves,id',
            'is_hidden' => 'required|boolean',
            'is_common' => 'boolean',
            'cover_image' => 'nullable|image|max:2048',
        ]);

        // Filing a shelf under itself or its own descendant would make a loop that
        // hangs every page that walks the tree.
        if ($request->parent_id && in_array((int) $request->parent_id, [$shelf->id, ...$shelf->getDescendantIds()], true)) {
            return back()->with('error', 'A shelf cannot be placed inside itself.');
        }

        $name = $request->name;
        // If name only contains English characters, numbers, and basic punctuation, convert to Title Case
        if (preg_match('/^[a-zA-Z0-9\s\-_\.,\'"!?()]+$/', $name)) {
            $name = ucwords(strtolower($name));
        }

        $shelf->update([
            'name' => $name,
            'description' => $request->description,
            'parent_id' => $request->parent_id,
            'is_hidden' => $request->is_hidden,
            'is_common' => $request->boolean('is_common', true),
        ]);

        if ($request->hasFile('cover_image')) {
            $file = $request->file('cover_image');
            $filename = $file->hashName();
            $file->move(public_path('shelves'), $filename);
            $shelf->update(['cover_image' => $filename]);
        }

        return back()->with('success', 'Shelf updated successfully.');
    }

    public function destroy(Shelf $shelf)
    {
        $shelf->delete();

        return back()->with('success', 'Shelf deleted successfully.');
    }
}
