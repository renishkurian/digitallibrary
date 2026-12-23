<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class ComicPlaylist extends Model
{
    protected $fillable = ['user_id', 'name', 'sort_order'];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function comics(): BelongsToMany
    {
        return $this->belongsToMany(Comic::class, 'comic_playlist_comic')
            ->withPivot('position')
            ->withTimestamps()
            ->orderByPivot('position');
    }

    /** The built-in list behind the one-tap "Read later" button. */
    public static function readLater(User $user): self
    {
        return static::firstOrCreate(['user_id' => $user->id, 'name' => 'Read later'], ['sort_order' => 0]);
    }

    /** Add to the end; a comic already on the list keeps its place. */
    public function addComic(Comic $comic): void
    {
        if ($this->comics()->whereKey($comic->id)->exists()) {
            return;
        }

        $last = $this->comics()->max('comic_playlist_comic.position');
        $this->comics()->attach($comic->id, ['position' => $last === null ? 0 : $last + 1]);
    }
}
