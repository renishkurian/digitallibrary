<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessComicAIJob;
use App\Jobs\SuggestComicTitleJob;
use App\Jobs\SyncComicsJob;
use App\Models\Category;
use App\Models\Comic;
use App\Models\Setting;
use App\Models\Shelf;
use App\Models\User;
use App\Services\TitleFormatter;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Spatie\Permission\Models\Role;

class ComicController extends Controller
{
    public function index(Request $request)
    {
        $approval = $request->input('approval', 'all');
        $visibility = $request->input('visibility', 'all');
        $query = Comic::with(['shelves:id,name', 'categories:id,name', 'sharedWith:id,name,email', 'sharedRoles:id,name', 'uploader:id,name'])
            ->withCount('readers');

        match ($approval) {
            'trash' => $query->onlyTrashed()->latest('deleted_at'),
            'pending' => $query->where('is_approved', false)->where('is_personal', false)->latest(),
            default => $query->latest()->latest('id'),
        };

        if (filled($search = $request->input('q'))) {
            $query->search($search, ['path']);
        }
        if (in_array($visibility, ['public', 'hidden'], true)) {
            $query->where('is_hidden', $visibility === 'hidden');
        }
        if ($shelf = $request->input('shelf')) {
            $query->whereHas('shelves', fn($q) => $q->where('shelves.id', $shelf));
        }
        if ($request->boolean('no_cover')) {
            $query->whereNull('thumbnail');
        }

        $editing = $request->filled('edit') ? Comic::findByPublicId($request->input('edit')) : null;

        return Inertia::render('Admin/Comics/Index', [
            'comics' => $query->paginate(30)->withQueryString()->through(fn(Comic $c) => $this->row($c)),
            'editing' => $editing ? $this->row($editing) : null,
            'counts' => fn() => [
                'all' => Comic::count(),
                'public' => Comic::where('is_hidden', false)->count(),
                'hidden' => Comic::where('is_hidden', true)->count(),
                'pending' => Comic::where('is_approved', false)->where('is_personal', false)->count(),
                'trash' => Comic::onlyTrashed()->count(),
            ],
            'ai_enabled' => fn() => Setting::get('ai_enabled', '0') === '1',
            'shelves' => fn() => Shelf::with('parent:id,name')->orderBy('name')->get()->map(fn($s) => [
                'id' => $s->id,
                'name' => ($s->parent ? $s->parent->label() . ' / ' : '') . $s->label(),
            ])->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values(),
            'categories' => fn() => Category::orderBy('name')->get(['id', 'name']),
            'users' => fn() => User::orderBy('name')->get(['id', 'name', 'email']),
            'roles' => fn() => Role::orderBy('name')->get(['id', 'name']),
            'filters' => [
                'visibility' => $visibility,
                'approval' => $approval,
                'q' => $request->input('q', ''),
                'shelf' => $request->input('shelf', ''),
                'no_cover' => $request->boolean('no_cover'),
            ],
        ]);
    }

    private function row(Comic $comic): array
    {
        return [
            ...$comic->only([
                'id', 'title', 'path', 'filename', 'thumbnail', 'is_hidden', 'is_personal', 'is_approved',
                'rating', 'ai_summary', 'tags', 'author', 'series', 'series_index', 'publisher',
                'description', 'language', 'isbn', 'readers_count', 'file_size', 'pages_count',
            ]),
            'public_id' => $comic->hash_id,
            'date' => $comic->published_date?->format('Y-m-d'),
            'uploader' => $comic->uploader?->name,
            'shelves' => $comic->shelves->map(fn($s) => ['id' => $s->id, 'name' => $s->label()]),
            'categories' => $comic->categories->map->only('id', 'name'),
            'shared_with' => $comic->sharedWith->map->only('id', 'name', 'email'),
            'shared_roles' => $comic->sharedRoles->map->only('id', 'name'),
            'share_url' => $comic->share_url,
        ];
    }

    public function update(Request $request, Comic $comic)
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'shelf_ids' => 'nullable|array',
            'shelf_ids.*' => 'exists:shelves,id',
            'category_ids' => 'nullable|array',
            'category_ids.*' => 'exists:categories,id',
            'is_hidden' => 'required|boolean',
            'is_personal' => 'required|boolean',
            'is_approved' => 'required|boolean',
            'thumbnail' => 'nullable|image|max:2048',
            'author' => 'nullable|string|max:255',
            'series' => 'nullable|string|max:255',
            'series_index' => 'nullable|numeric',
            'publisher' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'language' => 'nullable|string|max:10',
            'isbn' => 'nullable|string|max:20',
            'published_date' => 'nullable|date',
        ]);

        $data = [
            'title' => $request->title,
            'is_hidden' => $request->is_hidden,
            'is_personal' => $request->is_personal,
            'is_approved' => $request->is_approved,
            'author' => $request->author,
            'series' => $request->series,
            'series_index' => $request->series_index,
            'publisher' => $request->publisher,
            'description' => $request->description,
            'language' => $request->language,
            'isbn' => $request->isbn,
        ];

        if ($request->has('published_date')) {
            $data['published_date'] = $request->published_date;
        }

        if ($request->hasFile('thumbnail')) {
            $data['thumbnail'] = $this->storeThumbnail($request->file('thumbnail'));
        }

        $comic->update($data);

        $comic->categories()->sync($request->category_ids ?? []);
        $comic->shelves()->sync($request->shelf_ids ?? []);

        return back()->with('success', 'Comic updated successfully.');
    }

    public function toggleVisibility(Comic $comic)
    {
        $comic->update(['is_hidden' => !$comic->is_hidden]);
        return back()->with('success', 'Visibility toggled.');
    }

    public function destroy(Comic $comic)
    {
        $comic->delete();
        return back()->with('success', 'Comic moved to trash.');
    }

    public function restore($id)
    {
        $comic = Comic::onlyTrashed()->findOrFail($id);
        $comic->restore();
        return back()->with('success', 'Comic restored.');
    }

    public function forceDelete($id)
    {
        return $this->deleteForever(Comic::onlyTrashed()->whereKey($id)->get());
    }

    public function bulkForceDelete(Request $request)
    {
        $request->validate(['ids' => 'required|array', 'ids.*' => 'integer|exists:comics,id']);

        return $this->deleteForever(Comic::onlyTrashed()->whereIn('id', $request->ids)->get());
    }

    private function deleteForever($comics)
    {
        $deleted = 0;
        foreach ($comics as $comic) {
            // Keep the record when the PDF cannot be removed: the next sync would
            // otherwise import the same file again as a brand-new comic.
            if ($comic->deleteFiles()) {
                $comic->forceDelete();
                $deleted++;
            }
        }

        $failed = count($comics) - $deleted;

        return $failed
            ? back()->with('error', "$deleted deleted, $failed could not be removed from disk (no permission).")
            : back()->with('success', $deleted . ' ' . ($deleted === 1 ? 'comic' : 'comics') . ' permanently deleted.');
    }

    public function bulkTrash(Request $request)
    {
        $request->validate([
            'ids' => 'required|array',
            'ids.*' => 'exists:comics,id',
        ]);

        Comic::whereIn('id', $request->ids)->delete();
        return back()->with('success', count($request->ids) . ' comics moved to trash.');
    }

    public function bulkRestore(Request $request)
    {
        $request->validate([
            'ids' => 'required|array',
            'ids.*' => 'exists:comics,id',
        ]);

        Comic::onlyTrashed()->whereIn('id', $request->ids)->restore();
        return back()->with('success', count($request->ids) . ' comics restored.');
    }

    /**
     * Receive a PDF in small pieces. Keeps uploads working whatever the web server's
     * body-size limit is, survives flaky Wi-Fi, and gives an honest progress bar.
     */
    public function uploadChunk(Request $request)
    {
        $data = $request->validate([
            'upload_id' => ['required', 'string', 'regex:/^[a-z0-9-]{8,64}$/i'],
            'index' => 'required|integer|min:0',
            'chunk' => 'required|file|max:2048',
        ]);

        $dir = storage_path('app/uploads');
        File::ensureDirectoryExists($dir);

        // Drop anything abandoned more than a day ago.
        foreach (File::glob("$dir/*.part") as $old) {
            if (filemtime($old) < time() - 86400) @unlink($old);
        }

        $part = $this->partPath($data['upload_id']);
        if ((int) $data['index'] === 0) {
            File::put($part, '');
        }
        abort_unless(is_file($part), 409, 'This upload expired. Please start again.');
        abort_if(filesize($part) > 1024 * 1024 * 1024, 413, 'PDFs can be up to 1 GB.');

        file_put_contents($part, file_get_contents($request->file('chunk')->getRealPath()), FILE_APPEND | LOCK_EX);

        return response()->json(['received' => filesize($part)]);
    }

    private function partPath(string $uploadId): string
    {
        return storage_path('app/uploads/' . Auth::id() . '-' . $uploadId . '.part');
    }

    public function upload(Request $request)
    {
        $data = $request->validate([
            'upload_id' => ['required', 'string', 'regex:/^[a-z0-9-]{8,64}$/i'],
            'filename' => ['required', 'string', 'max:200', 'regex:~^[^\\\\/:*?"<>|\x00-\x1f]+\.pdf$~i'],
            'size' => 'required|integer|min:1',
            'is_personal' => 'nullable|boolean',
            'generate_ai' => 'nullable|boolean',
            'shelf_ids' => 'nullable|array',
            'shelf_ids.*' => 'integer|exists:shelves,id',
        ]);

        $part = $this->partPath($data['upload_id']);
        $handle = is_file($part) && filesize($part) === (int) $data['size'] ? fopen($part, 'rb') : null;
        $isPdf = $handle && str_contains(fread($handle, 1024), '%PDF-');
        if ($handle) fclose($handle);

        if (!$isPdf) {
            @unlink($part);
            return response()->json(['message' => 'The upload was incomplete or is not a PDF. Please try again.'], 422);
        }

        // Never overwrite an existing issue that happens to share the file name.
        $baseDir = rtrim(config('comics.base_dir'), '/');
        $stem = pathinfo($data['filename'], PATHINFO_FILENAME);
        $filename = $data['filename'];
        for ($i = 2; file_exists("$baseDir/$filename") || Comic::withTrashed()->where('path', $filename)->exists(); $i++) {
            $filename = "$stem ($i).pdf";
        }

        if (!@rename($part, "$baseDir/$filename") && !@copy($part, "$baseDir/$filename")) {
            return response()->json(['message' => 'The server cannot write to the library folder.'], 500);
        }
        @unlink($part);
        @chmod("$baseDir/$filename", 0664);

        $comic = Comic::create([
            'title' => TitleFormatter::format($data['filename'])['title'],
            'filename' => $filename,
            'path' => $filename,
            'file_size' => $data['size'],
            'pages_count' => Comic::getPageCount("$baseDir/$filename"),
            'published_date' => Comic::parseDateFromFilename($stem),
            'user_id' => Auth::id(),
            'is_personal' => $request->boolean('is_personal'),
            'is_approved' => true,
        ]);
        $comic->shelves()->sync($data['shelf_ids'] ?? []);
        $hasCover = $comic->generateThumbnail();

        SuggestComicTitleJob::dispatchIfUnsure($comic);

        if (Setting::get('ai_enabled') === '1' && $request->boolean('generate_ai')) {
            ProcessComicAIJob::dispatch($comic, Auth::id());
        }

        return response()->json(['id' => $comic->hash_id, 'title' => $comic->title, 'cover' => $hasCover], 201);
    }

    private function storeThumbnail(UploadedFile $file): string
    {
        $name = $file->hashName();
        $file->move(config('comics.thumb_dir'), $name);

        return $name;
    }

    public function regenerateThumbnail(Comic $comic)
    {
        if ($comic->generateThumbnail(force: true)) {
            return back()->with('success', 'Thumbnail regenerated successfully.');
        }

        return back()->with('error', 'Could not render a cover from this PDF. The file may be damaged or unreadable.');
    }

    public function sync()
    {
        // A worker that died mid-sync leaves "running" behind; don't let that block forever.
        $stale = Setting::where('key', 'sync_progress')->where('updated_at', '<', now()->subMinutes(30))->exists();
        if (Setting::get('sync_status') === 'running' && !$stale) {
            return back()->with('error', 'Sync is already in progress.');
        }

        Setting::set('sync_status', 'running');
        Setting::set('sync_progress', 'Queued for background processing...');

        SyncComicsJob::dispatch();
        return back()->with('success', 'Sync started in the background.');
    }

    public function getSyncStatus()
    {
        return response()->json([
            'status' => Setting::get('sync_status', 'idle'),
            'progress' => Setting::get('sync_progress', ''),
            'error' => Setting::get('sync_error'),
            'last_sync_at' => Setting::get('last_sync_at'),
        ]);
    }

    public function shareWith(Request $request, Comic $comic)
    {
        $request->validate(['user_id' => 'required|exists:users,id']);
        $comic->sharedWith()->syncWithoutDetaching([$request->user_id]);
        return back()->with('success', 'Comic shared successfully.');
    }

    public function revokeShare(Comic $comic, User $user)
    {
        $comic->sharedWith()->detach($user->id);
        return back()->with('success', 'Access revoked.');
    }

    public function shareWithRole(Request $request, Comic $comic)
    {
        $request->validate(['role_id' => 'required|exists:roles,id']);
        $comic->sharedRoles()->syncWithoutDetaching([$request->role_id]);
        return back()->with('success', 'Comic shared with role successfully.');
    }

    public function revokeRoleShare(Comic $comic, $roleId)
    {
        $comic->sharedRoles()->detach($roleId);
        return back()->with('success', 'Role access revoked.');
    }

    public function approve(Comic $comic)
    {
        $comic->update(['is_approved' => true]);
        return back()->with('success', 'Comic approved.');
    }

    public function bulkApprove(Request $request)
    {
        $request->validate([
            'ids' => 'required|array',
            'ids.*' => 'exists:comics,id',
        ]);

        Comic::whereIn('id', $request->ids)->update(['is_approved' => true]);

        return back()->with('success', count($request->ids) . ' comics approved.');
    }

    public function approveAllPending()
    {
        // Same rule as the Pending tab: personal items are never waiting for approval.
        $count = Comic::where('is_approved', false)->where('is_personal', false)->update(['is_approved' => true]);

        return back()->with('success', $count . ' pending comics approved.');
    }

    public function generateAiMeta(Comic $comic)
    {
        if (Setting::get('ai_enabled') != '1') {
            return back()->with('error', 'AI is disabled.');
        }

        ProcessComicAIJob::dispatch($comic, Auth::id());
        return back()->with('success', 'AI generation queued for ' . $comic->title);
    }

    public function autoTagAllPending()
    {
        if (Setting::get('ai_enabled') != '1') {
            return back()->with('error', 'AI is disabled.');
        }

        $count = 0;
        Comic::whereNull('ai_summary')->select('id')->chunkById(200, function ($comics) use (&$count) {
            foreach ($comics as $comic) {
                ProcessComicAIJob::dispatch($comic, Auth::id());
                $count++;
            }
        });

        return back()->with('success', $count . ' comics queued for AI tagging.');
    }

    public function bulkGenerateAiMeta(Request $request)
    {
        if (Setting::get('ai_enabled') != '1') {
            return back()->with('error', 'AI features are not enabled in settings.');
        }

        $request->validate([
            'ids' => 'required|array',
            'ids.*' => 'exists:comics,id',
        ]);

        $comics = Comic::whereIn('id', $request->ids)->get();
        foreach ($comics as $comic) {
            ProcessComicAIJob::dispatch($comic, Auth::id());
        }

        return back()->with('success', count($comics) . ' comics queued for AI auto-tagging.');
    }

    public function bulkShelves(Request $request)
    {
        $request->validate([
            'ids' => 'required|array',
            'ids.*' => 'exists:comics,id',
            'shelf_id' => 'required|exists:shelves,id',
            'action' => 'required|in:add,set'
        ]);

        $comics = Comic::whereIn('id', $request->ids)->get();
        $shelfId = $request->shelf_id;

        foreach ($comics as $comic) {
            if ($request->action === 'set') {
                $comic->shelves()->sync([$shelfId]);
            } else {
                $comic->shelves()->syncWithoutDetaching([$shelfId]);
            }
        }

        return back()->with('success', count($request->ids) . ' comics updated.');
    }

    public function rename(Request $request, Comic $comic)
    {
        $request->validate([
            'new_filename' => [
                'required',
                'string',
                'max:255',
                'regex:~^[^\\\\/?%*:|"<>]+\.pdf$~i'
            ],
            'update_title' => 'boolean'
        ], [
            'new_filename.regex' => 'The filename must be a valid PDF name and contain no illegal characters.'
        ]);

        $newFilename = $request->new_filename;
        $baseDir = rtrim(config('comics.base_dir'), '/');
        $oldPath = $comic->absolutePath();

        $pathParts = explode('/', ltrim($comic->path, '/'));
        array_pop($pathParts);
        $newRelativePath = (count($pathParts) > 0 ? implode('/', $pathParts) . '/' : '') . $newFilename;
        $newAbsolutePath = $baseDir . '/' . $newRelativePath;

        if (File::exists($newAbsolutePath)) {
            return back()->with('error', 'A file with this name already exists in this folder.');
        }

        if (!File::exists($oldPath)) {
            return back()->with('error', 'Original file not found on disk.');
        }

        try {
            // Rename file on disk
            File::move($oldPath, $newAbsolutePath);

            // Update thumbnail if it exists
            $oldThumb = $comic->thumbnail;
            $newThumb = $oldThumb;
            if ($oldThumb) {
                $thumbDir = rtrim(config('comics.thumb_dir'), '/');
                $oldThumbPath = $thumbDir . '/' . $oldThumb;

                $oldFilenameNoExt = pathinfo($comic->filename, PATHINFO_FILENAME);
                $newFilenameNoExt = pathinfo($newFilename, PATHINFO_FILENAME);

                // If thumbnail name contained the old filename, try to rename it
                if (str_contains($oldThumb, $oldFilenameNoExt)) {
                    $newThumb = str_replace($oldFilenameNoExt, $newFilenameNoExt, $oldThumb);
                    $newThumbPath = $thumbDir . '/' . $newThumb;

                    if (File::exists($oldThumbPath) && !File::exists($newThumbPath)) {
                        File::move($oldThumbPath, $newThumbPath);
                    }
                }
            }

            $newTitle = $request->boolean('update_title') ? TitleFormatter::format($newFilename)['title'] : $comic->title;
            $publishedDate = Comic::parseDateFromFilename($newFilename)
                ?? Comic::parseDateFromFilename($newTitle)
                ?? $comic->published_date;

            // Update database
            $comic->update([
                'filename' => $newFilename,
                'path' => $newRelativePath,
                'title' => $newTitle,
                'thumbnail' => $newThumb,
                'published_date' => $publishedDate,
            ]);

            return back()->with('success', "File renamed to {$newFilename} successfully.");
        } catch (\Exception $e) {
            Log::error("Failed to rename comic {$comic->id}: " . $e->getMessage());
            return back()->with('error', 'Failed to rename file: ' . $e->getMessage());
        }
    }

    public function bulkToggleVisibility(Request $request)
    {
        $data = $request->validate([
            'ids' => 'required|array',
            'ids.*' => 'integer|exists:comics,id',
            'hidden' => 'required|boolean',
        ]);

        Comic::whereIn('id', $data['ids'])->update(['is_hidden' => $data['hidden']]);

        return back()->with('success', count($data['ids']) . ($data['hidden'] ? ' comics hidden.' : ' comics made public.'));
    }
}
