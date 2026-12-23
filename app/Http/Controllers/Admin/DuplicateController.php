<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Comic;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\File;
use App\Services\LoggingService;

class DuplicateController extends Controller
{
    // Bits that can differ and still be considered the same visual content.
    // 8 = tolerant enough for PDF compression differences, strict enough to avoid false positives.
    private const HASH_THRESHOLD = 8;

    public function index(Request $request)
    {
        $search = $request->input('q');

        // Fetch all comics that have a visual hash
        $query = Comic::whereNotNull('visual_hash')->with(['shelves', 'categories']);

        // Narrow the pool to comics matching the search before grouping
        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('title',    'like', "%{$search}%")
                    ->orWhere('path',     'like', "%{$search}%")
                    ->orWhere('filename', 'like', "%{$search}%");
            });
        }

        $allComics = $query->get(['id', 'title', 'path', 'filename', 'thumbnail', 'is_approved', 'visual_hash', 'file_size']);

        // Only comics with the same page count can match, so compare within those buckets.
        $buckets = [];
        foreach ($allComics as $comic) {
            [$hex, $pages] = array_pad(explode(':', $comic->visual_hash, 2), 2, null);
            if ($hex && $pages) {
                $buckets[$pages][] = [$hex, $comic];
            }
        }

        $groups = [];
        foreach ($buckets as $bucket) {
            $assigned = [];
            foreach ($bucket as $i => [$hex, $comic]) {
                if (isset($assigned[$i])) continue;

                $group = collect([$comic]);
                for ($j = $i + 1, $n = count($bucket); $j < $n; $j++) {
                    if (isset($assigned[$j])) continue;
                    $distance = $this->hammingDistanceHex($hex, $bucket[$j][0]);
                    if ($distance !== null && $distance <= self::HASH_THRESHOLD) {
                        $group->push($bucket[$j][1]);
                        $assigned[$j] = true;
                    }
                }

                if ($group->count() > 1) {
                    $groups[] = $group;
                }
            }
        }

        // Paginate the groups manually
        $perPage     = 10;
        $currentPage = max(1, (int) $request->input('page', 1));
        $total       = count($groups);
        $slice       = array_slice($groups, ($currentPage - 1) * $perPage, $perPage);

        $duplicates = collect($slice)->map(function ($group) {
            // Suggest keeping the smallest file (the compressed version)
            $suggestedKeepId = $group->sortBy(fn($c) => $this->getFileSizeBytes($c->path))->first()->id;

            return [
                'hash'              => $group->first()->visual_hash,
                'count'             => $group->count(),
                'suggested_keep_id' => $suggestedKeepId,
                'items'             => $group->map(fn($comic) => [
                    'id'          => $comic->id,
                    'title'       => $comic->title,
                    'path'        => $comic->path,
                    'filename'    => $comic->filename,
                    'thumbnail'   => $comic->thumbnail,
                    'is_approved' => $comic->is_approved,
                    'public_id'   => $comic->hash_id,
                    'shelf'       => $comic->shelves->map->label()->join(', ') ?: 'No shelf',
                    'size'        => $this->getFileSize($comic->path),
                    'size_bytes'  => $this->getFileSizeBytes($comic->path),
                ])->values(),
            ];
        })->values();

        // Build pagination links manually
        $lastPage = max(1, (int) ceil($total / $perPage));
        $links    = $this->buildPaginationLinks($currentPage, $lastPage, $request);

        return Inertia::render('Admin/Comics/Duplicates', [
            'paginatedData' => [
                'data'  => $duplicates,
                'links' => $links,
                'meta'  => [
                    'current_page' => $currentPage,
                    'from'         => $total > 0 ? ($currentPage - 1) * $perPage + 1 : null,
                    'last_page'    => $lastPage,
                    'path'         => $request->url(),
                    'per_page'     => $perPage,
                    'to'           => min($currentPage * $perPage, $total) ?: null,
                    'total'        => $total,
                ],
            ],
            'filters' => $request->only(['q']),
        ]);
    }

    public function moveToTrash(Comic $comic)
    {
        $comic->delete();
        return back()->with('success', 'Comic moved to Trash.');
    }

    public function bulkMoveToTrash(Request $request)
    {
        $request->validate([
            'ids' => 'required|array',
            'ids.*' => 'exists:comics,id',
        ]);

        Comic::whereIn('id', $request->ids)->delete();
        return back()->with('success', count($request->ids) . ' comics moved to Trash.');
    }

    public function destroy(Comic $comic)
    {
        return $this->deletePermanently(collect([$comic]));
    }

    public function bulkDestroy(Request $request)
    {
        $request->validate(['ids' => 'required|array', 'ids.*' => 'integer|exists:comics,id']);

        return $this->deletePermanently(Comic::whereIn('id', $request->ids)->get());
    }

    private function deletePermanently($comics)
    {
        $deleted = 0;
        $failed = [];

        foreach ($comics as $comic) {
            if ($comic->deleteFiles()) {
                $comic->forceDelete();
                $deleted++;
            } else {
                $failed[] = $comic->path;
            }
        }

        if ($failed) {
            LoggingService::error('Could not delete duplicate files', ['paths' => $failed]);

            return back()->with('error', "$deleted deleted. " . count($failed) . ' could not be deleted: the server has no permission to remove the file.');
        }

        LoggingService::info('Deleted duplicate files', ['count' => $deleted]);

        return back()->with('success', $deleted . ' ' . ($deleted === 1 ? 'file' : 'files') . ' deleted.');
    }

    /**
     * Compute hamming distance between two hex-encoded hashes.
     * XORs each byte pair and counts set bits — no external library needed.
     */
    private function hammingDistanceHex(string $hex1, string $hex2): ?int
    {
        if (strlen($hex1) !== strlen($hex2)) return null;

        $distance = 0;
        $len = strlen($hex1);

        for ($i = 0; $i < $len; $i += 2) {
            $byte1 = hexdec(substr($hex1, $i, 2));
            $byte2 = hexdec(substr($hex2, $i, 2));
            $xor   = $byte1 ^ $byte2;

            while ($xor) {
                $distance += $xor & 1;
                $xor >>= 1;
            }
        }

        return $distance;
    }

    private function buildPaginationLinks(int $currentPage, int $lastPage, Request $request): array
    {
        $links = [];

        $links[] = [
            'url'    => $currentPage > 1 ? $request->fullUrlWithQuery(['page' => $currentPage - 1]) : null,
            'label'  => '&laquo; Previous',
            'active' => false,
        ];

        for ($i = 1; $i <= $lastPage; $i++) {
            $links[] = [
                'url'    => $request->fullUrlWithQuery(['page' => $i]),
                'label'  => (string) $i,
                'active' => $i === $currentPage,
            ];
        }

        $links[] = [
            'url'    => $currentPage < $lastPage ? $request->fullUrlWithQuery(['page' => $currentPage + 1]) : null,
            'label'  => 'Next &raquo;',
            'active' => false,
        ];

        return $links;
    }

    private function getFileSizeBytes($path): int
    {
        $fullPath = config('comics.base_dir') . '/' . ltrim($path, '/');
        return file_exists($fullPath) ? (int) filesize($fullPath) : 0;
    }

    private function getFileSize($path): string
    {
        $bytes = $this->getFileSizeBytes($path);

        if ($bytes === 0) return 'Unknown';

        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        for ($i = 0; $bytes > 1024 && $i < count($units) - 1; $i++) {
            $bytes /= 1024;
        }

        return round($bytes, 2) . ' ' . $units[$i];
    }
}
