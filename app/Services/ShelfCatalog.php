<?php

namespace App\Services;

use App\Models\Comic;
use App\Models\Shelf;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The shelf tree with comic counts and covers, resolved in a fixed number of queries regardless of
 * how many shelves exist (the per-shelf accessors this replaces ran hundreds).
 */
class ShelfCatalog
{
    private Collection $shelves;

    /** @var array<int, array<int, int>> parent id => child ids */
    private array $children = [];

    /** @var array<int, array{ids: array<int, bool>, thumb: ?string, date: string}> */
    private array $stats = [];

    public function __construct(?User $user)
    {
        $this->shelves = Shelf::visible($user)->orderBy('name')->get()->keyBy('id');

        foreach ($this->shelves as $shelf) {
            if ($shelf->parent_id) {
                $this->children[$shelf->parent_id][] = $shelf->id;
            }
        }

        $rows = DB::table('comic_shelf')
            ->joinSub(
                Comic::visible($user)->select('comics.id', 'comics.thumbnail', 'comics.published_date'),
                'c',
                'c.id',
                '=',
                'comic_shelf.comic_id'
            )
            ->get(['shelf_id', 'c.id', 'c.thumbnail', 'c.published_date']);

        foreach ($rows as $row) {
            $stat = &$this->stats[$row->shelf_id];
            $stat ??= ['ids' => [], 'thumb' => null, 'date' => ''];
            $stat['ids'][$row->id] = true;
            // Newest dated issue wins; undated shelves fall back to the latest id.
            $rank = ($row->published_date ?? '0000-00-00') . sprintf('%010d', $row->id);
            if ($row->thumbnail && $rank > $stat['date']) {
                $stat['thumb'] = $row->thumbnail;
                $stat['date'] = $rank;
            }
            unset($stat);
        }
    }

    public function tree(): Collection
    {
        return $this->shelves
            // Children are reached through their parent, so start from the top level.
            ->whereNull('parent_id')
            ->map(fn(Shelf $s) => $this->node($s))
            ->values();
    }

    public function node(Shelf $shelf): array
    {
        [$ids, $thumb, $date] = $this->rollUp($shelf->id);

        return [
            'id' => $shelf->hash_id,
            'name' => $shelf->label(),
            'description' => $shelf->description,
            'cover' => $shelf->cover_image ? '/shelves/' . $shelf->cover_image : ($thumb ? '/thumbs/' . $thumb : null),
            'count' => count($ids),
            'latest' => $date && !str_starts_with($date, '0000') ? substr($date, 0, 10) : null,
            'hidden' => (bool) $shelf->is_hidden,
            'children' => $this->childrenOf($shelf),
        ];
    }

    public function childrenOf(Shelf $shelf): array
    {
        return collect($this->children[$shelf->id] ?? [])
            ->map(fn($id) => $this->node($this->shelves[$id]))
            ->all();
    }

    /** @return array{0: array<int, bool>, 1: ?string, 2: string} */
    private function rollUp(int $id): array
    {
        $own = $this->stats[$id] ?? ['ids' => [], 'thumb' => null, 'date' => ''];
        [$ids, $thumb, $date] = [$own['ids'], $own['thumb'], $own['date']];

        foreach ($this->children[$id] ?? [] as $child) {
            [$childIds, $childThumb, $childDate] = $this->rollUp($child);
            $ids += $childIds;
            if ($childDate > $date) {
                [$thumb, $date] = [$childThumb, $childDate];
            }
        }

        return [$ids, $thumb, $date];
    }
}
