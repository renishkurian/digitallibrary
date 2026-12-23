<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Shelf extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'parent_id',
        'description',
        'cover_image',
        'sort_order',
        'is_common',
        'user_id',
        'is_hidden',
    ];

    protected $casts = [
        'is_hidden' => 'boolean',
        'is_common' => 'boolean',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function comics()
    {
        return $this->belongsToMany(Comic::class);
    }

    public function parent()
    {
        return $this->belongsTo(Shelf::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(Shelf::class, 'parent_id');
    }

    public function descendants()
    {
        return $this->children()->with('descendants');
    }

    public function getDescendantIds()
    {
        $ids = [];
        foreach ($this->descendants as $child) {
            $ids[] = $child->id;
            $ids = array_merge($ids, $child->getDescendantIds());
        }
        return $ids;
    }

    /** Human-friendly name: folder names arrive as "balarama-chithtrakathakal". */
    public function label(): string
    {
        $name = preg_replace('/(?<=\p{L})-(?=\p{L})/u', ' ', str_replace('_', ' ', $this->name));

        return mb_strtoupper(mb_substr($name, 0, 1)) . preg_replace_callback(
            '/(?<=\s)\p{Ll}/u',
            fn($m) => mb_strtoupper($m[0]),
            mb_substr($name, 1)
        );
    }

    public function getRouteKey()
    {
        return $this->hash_id;
    }

    public function resolveRouteBinding($value, $field = null)
    {
        return ctype_digit((string) $value) ? static::find((int) $value) : static::findByHashId($value);
    }

    public function getHashIdAttribute()
    {
        // Simple obfuscation for URLs
        return base64_encode($this->id . 'balarama');
    }

    public static function findByHashId($hash)
    {
        $decoded = base64_decode((string) $hash, true);

        return $decoded !== false && preg_match('/^(\d+)balarama$/', $decoded, $m)
            ? static::find((int) $m[1])
            : null;
    }

    /**
     * Shelves an admin has hidden, plus everything nested inside them.
     *
     * @return array<int, int>
     */
    public static function hiddenIds(): array
    {
        $all = static::query()->toBase()->get(['id', 'parent_id', 'is_hidden']);
        $children = $all->groupBy('parent_id');
        $hidden = [];
        $queue = $all->where('is_hidden', true)->pluck('id')->all();

        while ($queue) {
            $id = array_pop($queue);
            if (!isset($hidden[$id])) {
                $hidden[$id] = $id;
                array_push($queue, ...($children->get($id)?->pluck('id')->all() ?? []));
            }
        }

        return array_values($hidden);
    }

    /** Hidden shelves are left out for everyone; admins manage them in the admin area. */
    public function scopeVisible($query, $user = null)
    {
        $user = $user ?? auth()->user();

        return $query->whereNotIn('shelves.id', static::hiddenIds())->where(function ($q) use ($user) {
            // Admins see every other shelf, including private ones
            if ($user && $user->isAdmin()) {
                return $q;
            }

            $q->where(function ($inner) use ($user) {
                $inner->where('shelves.is_common', true);
                if ($user) {
                    $inner->orWhere('shelves.user_id', $user->id);
                }
            });
        });
    }
}
