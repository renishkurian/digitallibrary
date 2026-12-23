<?php

namespace App\Http\Controllers;

use App\Models\Comic;
use App\Models\ComicPlaylist;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ComicPlaylistController extends Controller
{
    public function index(Request $request)
    {
        $playlists = ComicPlaylist::query()
            ->where('user_id', $request->user()->id)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->load(['comics' => fn ($q) => $q->visible($request->user())->select('comics.id', 'comics.thumbnail')])
            ->map(fn (ComicPlaylist $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'count' => $p->comics->count(),
                'covers' => $p->comics->pluck('thumbnail')->filter()->take(4)->values(),
            ]);

        return Inertia::render('Lists/Index', [
            'playlists' => $playlists,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:120',
        ]);

        $max = (int) ComicPlaylist::where('user_id', $request->user()->id)->max('sort_order');

        if ($existing = ComicPlaylist::where('user_id', $request->user()->id)->where('name', $data['name'])->first()) {
            return $request->wantsJson()
                ? response()->json(['id' => $existing->id, 'name' => $existing->name])
                : redirect()->route('lists.show', $existing);
        }

        $playlist = ComicPlaylist::create([
            'user_id' => $request->user()->id,
            'name' => $data['name'],
            'sort_order' => $max + 1,
        ]);

        if ($request->wantsJson()) {
            return response()->json(['id' => $playlist->id, 'name' => $playlist->name], 201);
        }

        return redirect()
            ->route('lists.show', $playlist)
            ->with('success', 'List created.');
    }

    public function show(Request $request, ComicPlaylist $list)
    {
        $this->authorizeList($request, $list);

        return Inertia::render('Lists/Show', [
            'list' => ['id' => $list->id, 'name' => $list->name],
            'comics' => $list->comics()->visible($request->user())->withCard($request->user())
                ->get()->map->toCard(),
        ]);
    }

    public function update(Request $request, ComicPlaylist $list)
    {
        $this->authorizeList($request, $list);

        $data = $request->validate([
            'name' => 'required|string|max:120',
        ]);

        $list->update(['name' => $data['name']]);

        return back()->with('success', 'List updated.');
    }

    public function destroy(Request $request, ComicPlaylist $list)
    {
        $this->authorizeList($request, $list);
        $list->delete();

        return redirect()->route('lists.index')->with('success', 'List deleted.');
    }

    public function attach(Request $request, ComicPlaylist $list)
    {
        $this->authorizeList($request, $list);

        $data = $request->validate([
            'comic_id' => 'required|string',
        ]);

        $comic = Comic::findByPublicId($data['comic_id']);
        abort_unless($comic && $comic->isVisibleTo($request->user()), 404);

        $list->addComic($comic);

        return $request->wantsJson()
            ? response()->json(['has' => true])
            : back()->with('success', 'Added to ' . $list->name . '.');
    }

    public function detach(Request $request, ComicPlaylist $list, Comic $comic)
    {
        $this->authorizeList($request, $list);
        $list->comics()->detach($comic->id);

        return $request->wantsJson()
            ? response()->json(['has' => false])
            : back()->with('success', 'Removed from ' . $list->name . '.');
    }

    public function reorder(Request $request, ComicPlaylist $list)
    {
        $this->authorizeList($request, $list);

        $data = $request->validate([
            'order' => 'required|array',
            'order.*' => 'required|string',
        ]);

        $onList = $list->comics()->pluck('comics.id')->flip();
        foreach (array_values($data['order']) as $position => $key) {
            $id = Comic::publicIdToKey($key);
            if ($id && isset($onList[$id])) {
                $list->comics()->updateExistingPivot($id, ['position' => $position]);
            }
        }

        return back();
    }

    private function authorizeList(Request $request, ComicPlaylist $list): void
    {
        abort_unless($list->user_id === $request->user()->id, 403);
    }
}
