<?php

namespace App\Http\Controllers;

use App\Models\Comic;
use App\Services\PageAudio;
use Illuminate\Http\Request;

class PageAudioController extends Controller
{
    /** Asked again every few seconds by the player until the page is ready. */
    public function prepare(Request $request, Comic $comic, int $page, PageAudio $audio)
    {
        abort_unless($comic->isVisibleTo($request->user()), 404);
        abort_unless(PageAudio::available(), 503, 'Listening is not set up on this server.');
        abort_unless(is_file($comic->absolutePath()), 404, 'The PDF for this comic is missing from the server.');
        abort_if($page < 1 || ($comic->pages_count && $page > $comic->pages_count), 404);

        $status = $audio->prepare($comic, $page);

        return response()->json([
            'status' => $status,
            'url' => $status === 'ready'
                ? route($request->routeIs('api.*') ? 'api.comics.audio.file' : 'comics.audio.file', [$comic, $page], false)
                : null,
        ]);
    }

    public function file(Request $request, Comic $comic, int $page, PageAudio $audio)
    {
        abort_unless($comic->isVisibleTo($request->user()), 404);
        abort_unless(is_file($path = $audio->path($comic, $page)), 404);

        return response()->file($path, ['Content-Type' => 'audio/mpeg', 'Cache-Control' => 'private, max-age=604800']);
    }
}
