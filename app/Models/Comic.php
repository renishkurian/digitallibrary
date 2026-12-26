<?php

namespace App\Models;

use App\Services\PageAudio;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\File;
use Jenssegers\ImageHash\ImageHash;
use Jenssegers\ImageHash\Implementations\DifferenceHash;

class Comic extends Model
{
    use SoftDeletes;
    protected $fillable = [
        'title',
        'description',
        'filename',
        'path',
        'thumbnail',
        'is_hidden',
        'is_personal',
        'is_common',
        'is_approved',
        'user_id',
        'shelf_id',
        'ai_summary',
        'rating',
        'tags',
        'md5_hash',
        'published_date',
        'file_size',
        'pages_count',
        'visual_hash',
        'author',
        'series',
        'series_index',
        'publisher',
        'language',
        'isbn',
        'missing_at',
    ];

    protected $casts = [
        'is_hidden' => 'boolean',
        'is_personal' => 'boolean',
        'is_common' => 'boolean',
        'is_approved' => 'boolean',
        'rating' => 'float',
        'published_date' => 'date',
        'series_index' => 'float',
        'missing_at' => 'datetime',
    ];

    /** Always a list. Rows written by older AI runs were JSON-encoded twice. */
    protected function tags(): Attribute
    {
        return Attribute::make(
            get: function ($value) {
                for ($i = 0; $i < 2 && is_string($value); $i++) {
                    $value = json_decode($value, true);
                }

                return is_array($value) ? array_values(array_filter($value, 'is_string')) : null;
            },
            set: fn($value) => $value === null ? null
                : (is_string($value) ? $value : json_encode(array_values($value), JSON_UNESCAPED_UNICODE)),
        );
    }

    public function getRouteKey()
    {
        return $this->hash_id;
    }

    public function resolveRouteBinding($value, $field = null)
    {
        return static::findByPublicId($value);
    }

    public function getHashIdAttribute()
    {
        return base64_encode($this->id . 'comic_vault');
    }

    /**
     * Resolve either a plain numeric id or the obfuscated id used in URLs.
     */
    public static function findByPublicId($value): ?self
    {
        $id = static::publicIdToKey($value);

        return $id ? static::find($id) : null;
    }

    public static function publicIdToKey($value): ?int
    {
        return ctype_digit((string) $value) ? (int) $value : static::decodeHashId($value);
    }

    public static function findByHashId($hash)
    {
        $id = static::decodeHashId($hash);

        return $id ? static::find($id) : null;
    }

    protected static function decodeHashId($hash): ?int
    {
        $decoded = base64_decode((string) $hash, true);

        return $decoded !== false && preg_match('/^(\d+)comic_vault$/', $decoded, $m) ? (int) $m[1] : null;
    }

    public function getEncryptedIdAttribute()
    {
        return encrypt($this->id);
    }

    public function getShareUrlAttribute()
    {
        return route('comics.shared', ['id' => $this->encrypted_id]);
    }

    public function readers()
    {
        return $this->belongsToMany(User::class, 'comic_user')
            ->withPivot('last_read_page', 'total_seconds_spent')
            ->withTimestamps();
    }

    public function shelves()
    {
        return $this->belongsToMany(Shelf::class);
    }

    public function categories()
    {
        return $this->belongsToMany(Category::class);
    }

    public function sharedWith()
    {
        return $this->belongsToMany(User::class, 'comic_user_access');
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function sharedRoles()
    {
        return $this->belongsToMany(\Spatie\Permission\Models\Role::class, 'comic_role_access', 'comic_id', 'role_id')->withTimestamps();
    }

    /**
     * What the reading pages may list. Anything an admin has hidden is left out for
     * everyone, admins, owners and people it was shared with included.
     */
    public function scopeVisible($query, $user = null)
    {
        $user = $user ?? auth()->user();
        $hiddenShelves = Shelf::hiddenIds();

        $query->where('comics.is_hidden', false);
        if ($hiddenShelves) {
            // On a hidden shelf, unless it is also on a public shelf that is not hidden.
            $query->where(fn($q) => $q
                ->whereDoesntHave('shelves', fn($s) => $s->whereIn('shelves.id', $hiddenShelves))
                ->orWhereHas('shelves', fn($s) => $s->whereNotIn('shelves.id', $hiddenShelves)
                    ->where('shelves.is_common', true)));
        }

        if ($user && $user->isAdmin()) {
            return $query;
        }

        return $query->where(function ($q) use ($user) {
            // Standard visibility
            $q->where(function ($sq) use ($user) {
                $sq->where('comics.is_personal', false)
                    ->where('comics.is_approved', true);

                // Shelf privacy: must not be only on other people's private shelves
                $sq->where(function ($ssq) use ($user) {
                    $ssq->whereDoesntHave('shelves')
                        ->orWhereHas('shelves', function ($sssq) use ($user) {
                            $sssq->visible($user);
                        });
                });
            });

            if ($user) {
                // Owner visibility
                $q->orWhere('comics.user_id', $user->id)
                    // Direct sharing
                    ->orWhereHas('sharedWith', function ($sq) use ($user) {
                        $sq->where('users.id', $user->id);
                    })
                    // Role sharing
                    ->orWhereHas('sharedRoles', function ($sq) use ($user) {
                        $sq->whereIn('roles.id', $user->roles->pluck('id'));
                    })
                    // Category sharing
                    ->orWhereHas('categories', function ($sq) use ($user) {
                        $sq->whereHas('sharedUsers', function ($ssq) use ($user) {
                            $ssq->where('users.id', $user->id);
                        })
                            ->orWhereHas('sharedRoles', function ($ssq) use ($user) {
                                $ssq->whereIn('roles.id', $user->roles->pluck('id'));
                            });
                    });
            }
        });
    }

    /** Every word must match somewhere, so "balarama 2024" finds balarama_06_2024.pdf. */
    public function scopeSearch($query, $search, array $extra = [])
    {
        $columns = ['title', 'ai_summary', 'description', 'filename', 'author', 'series', 'publisher', 'tags', ...$extra];

        foreach (array_slice(preg_split('/\s+/u', trim((string) $search), -1, PREG_SPLIT_NO_EMPTY), 0, 8) as $word) {
            $like = '%' . addcslashes($word, '%_\\') . '%';
            $query->where(function ($q) use ($columns, $like) {
                foreach ($columns as $column) {
                    $q->orWhere("comics.$column", 'like', $like);
                }
            });
        }

        return $query;
    }

    /**
     * What belongs on public-facing surfaces (home, recommendations): never hidden
     * or pending material, even for admins who are allowed to see it elsewhere.
     */
    public function scopeStorefront($query, $user = null)
    {
        return $query->visible($user)
            ->where('comics.is_approved', true)
            ->whereDoesntHave('shelves', fn($q) => $q->whereIn('shelves.id', Shelf::hiddenIds()));
    }

    /** May this person open the comic? Admins can open hidden ones from the admin area. */
    public function isVisibleTo(?User $user): bool
    {
        if ($user && $user->isAdmin()) {
            return true;
        }

        return static::whereKey($this->id)->visible($user)->exists();
    }

    /**
     * Absolute location of the PDF. Some old rows stored a URL-encoded path, so fall
     * back to the decoded form only when the literal path does not exist.
     */
    public function absolutePath(): string
    {
        $base = rtrim(config('comics.base_dir'), '/') . '/';
        $path = $base . ltrim($this->path, '/');

        if (!file_exists($path) && str_contains($this->path, '%')) {
            $decoded = $base . ltrim(rawurldecode($this->path), '/');
            if (file_exists($decoded)) {
                return $decoded;
            }
        }

        return $path;
    }

    public function deleteFiles(): bool
    {
        $pdf = $this->absolutePath();
        if (is_file($pdf) && !@unlink($pdf)) {
            return false;
        }

        File::deleteDirectory(PageAudio::directory($this));

        // A duplicate record can share its thumbnail with the original.
        $shared = $this->thumbnail && static::withTrashed()
            ->where('thumbnail', $this->thumbnail)->whereKeyNot($this->id)->exists();

        if ($this->thumbnail && !$shared) {
            $thumb = rtrim(config('comics.thumb_dir'), '/') . '/' . $this->thumbnail;
            if (is_file($thumb)) {
                @unlink($thumb);
            }
        }

        return true;
    }

    /**
     * Everything a cover tile needs, loaded in a fixed number of queries.
     */
    public function scopeWithCard($query, ?User $user = null)
    {
        $query->with('shelves:id,name');

        if ($user) {
            $query->with(['readers' => fn($q) => $q->where('users.id', $user->id)]);
        }

        return $query;
    }

    public function toCard(): array
    {
        $pivot = $this->relationLoaded('readers') ? $this->readers->first()?->pivot : null;
        $shelf = $this->relationLoaded('shelves') ? $this->shelves->first() : null;

        return [
            'id' => $this->hash_id,
            'title' => $this->title,
            'thumbnail' => $this->thumbnail,
            'date' => $this->published_date?->format('Y-m-d'),
            'shelf' => $shelf?->label(),
            'pages' => $this->pages_count,
            'size' => $this->file_size,
            'rating' => $this->rating,
            'hidden' => (bool) $this->is_hidden,
            'personal' => (bool) $this->is_personal,
            'progress' => static::progressFor($pivot, $this->pages_count),
        ];
    }

    /** @return array{page:int, percent:int, finished:bool}|null */
    public static function progressFor($pivot, ?int $pages): ?array
    {
        if (!$pivot) {
            return null;
        }

        $page = max(1, (int) $pivot->last_read_page);

        return [
            'page' => $page,
            'percent' => $pages ? min(100, (int) round($page / $pages * 100)) : 0,
            'finished' => $pages ? $page >= $pages : false,
        ];
    }

    /**
     * Original partial hash — kept for backward compatibility.
     * NOTE: This breaks after compression. Use getVisualHash() for duplicate detection.
     */
    public static function getPartialHash($path)
    {
        if (!file_exists($path)) return null;

        $size = filesize($path);
        $handle = fopen($path, 'rb');
        if (!$handle) return null;

        $data = fread($handle, 1024 * 1024);
        fclose($handle);

        return md5($data) . ':' . $size;
    }

    /**
     * Returns a visual fingerprint that survives PDF compression.
     * Renders the first page at 30 DPI and hashes the image,
     * combined with page count for a stronger signal.
     *
     * Format: "<image_md5>:<page_count>"
     */


    public static function getVisualHash($path): ?string
    {
        if (!file_exists($path)) return null;

        $pageCount = self::getPageCount($path);
        if (!$pageCount) return null;

        $tempPrefix = sys_get_temp_dir() . '/' . uniqid('vhash_');

        // Render at higher resolution for better perceptual accuracy
        exec(
            "pdftoppm -f 1 -l 1 -r 72 -png " . escapeshellarg($path) . " " . escapeshellarg($tempPrefix) . " 2>/dev/null",
            $out,
            $code
        );

        $files = glob($tempPrefix . '-*.png');

        if ($code !== 0 || empty($files)) {
            foreach ($files as $f) @unlink($f);
            return null;
        }

        try {
            $hasher = new ImageHash(new DifferenceHash());
            $hash = $hasher->hash($files[0]);
            $hexHash = $hash->toHex();
        } catch (\Exception $e) {
            foreach ($files as $f) @unlink($f);
            return null;
        }

        foreach ($files as $f) @unlink($f);

        return $hexHash . ':' . $pageCount;
    }

    /**
     * Get the number of pages in a PDF using pdfinfo.
     */
    public static function getPageCount($path): ?int
    {
        exec(
            "pdfinfo " . escapeshellarg($path) . " 2>/dev/null | grep -a -i '^Pages:' | awk '{print $2}'",
            $out,
            $code
        );

        $count = isset($out[0]) ? (int) trim($out[0]) : null;
        return $count > 0 ? $count : null;
    }

    public function generateThumbnail(bool $force = false)
    {
        $thumbDir = rtrim(config('comics.thumb_dir'), '/');
        $absolutePdfPath = $this->absolutePath();

        if (!file_exists($absolutePdfPath)) {
            return false;
        }

        if (!is_dir($thumbDir)) {
            mkdir($thumbDir, 0755, true);
        }

        $basename = pathinfo($absolutePdfPath, PATHINFO_BASENAME);
        $filename = pathinfo($absolutePdfPath, PATHINFO_FILENAME);

        $patterns = [
            $filename . ".jpg",
            $filename . ".jpeg",
            $basename . ".jpg",
            $basename . ".jpeg",
            $basename . ".png",
            $filename . ".png",
            str_replace('.pdf', '.PDF.png', $basename),
            str_replace('.pdf', '.Pdf.png', $basename),
        ];

        // Regenerating must render the page again, not rediscover the existing file.
        foreach ($force ? [] : $patterns as $pattern) {
            if (file_exists($thumbDir . "/" . $pattern)) {
                $this->update(['thumbnail' => $pattern]);
                return true;
            }
        }

        $contentMd5 = self::getPartialHash($absolutePdfPath);
        $this->update(['md5_hash' => $contentMd5]);

        $tempPrefix = $thumbDir . '/' . uniqid('thumb_');
        $pdfPathEscaped = escapeshellarg($absolutePdfPath);
        $tempPrefixEscaped = escapeshellarg($tempPrefix);

        // Use absolute path for pdftoppm to be safe in different environments
        $pdftoppmPath = '/usr/bin/pdftoppm';
        if (!file_exists($pdftoppmPath)) {
            $pdftoppmPath = 'pdftoppm'; // Fallback to PATH
        }

        $command = "{$pdftoppmPath} -f 1 -l 1 -jpeg -scale-to 800 -jpegopt quality=80 " . $pdfPathEscaped . " " . $tempPrefixEscaped . " 2>&1";
        exec($command, $output, $returnVar);

        $generatedFiles = glob($tempPrefix . "-*.jpg");
        $finalFile = $filename . ".jpg";

        if ($returnVar === 0 && !empty($generatedFiles)) {
            $generatedFile = $generatedFiles[0];
            rename($generatedFile, $thumbDir . '/' . $finalFile);
            $this->update(['thumbnail' => $finalFile]);

            foreach (glob($tempPrefix . "-*.jpg") as $extra) {
                @unlink($extra);
            }
            return true;
        }

        // Log failure for debugging
        \Illuminate\Support\Facades\Log::error("Thumbnail generation failed for comic ID {$this->id}", [
            'command' => $command,
            'return_var' => $returnVar,
            'output' => $output,
            'pdf_exists' => file_exists($absolutePdfPath),
            'thumb_dir_writable' => is_writable($thumbDir),
        ]);

        return false;
    }

    /**
     * Parse date from filename or title.
     * Supports:
     * - Month Day Year (April 12 2024, 20 February 2021)
     * - Year Month Day (2018 9 21, 2023-06-28)
     * - Day Month Year (29.06.2023, 13/04/2024)
     * - Month Year (april 2024)
     */
    public static function parseDateFromFilename($string): ?\Carbon\Carbon
    {
        if (empty($string)) return null;

        // Clean up string: replace underscores, dashes, dots, and COMMAS with spaces
        $clean = preg_replace('/[._\/,\-]/', ' ', $string);
        $clean = preg_replace('/\s+/', ' ', $clean);
        // "13th november 2021"
        $clean = preg_replace('/\b(\d{1,2})(?:st|nd|rd|th)\b/i', '$1', $clean);
        $clean = trim($clean);

        // 1. Full matches with month names (using word boundaries to avoid partial matches)
        $months = '\b(?:January|February|March|April|May|June|July|August|Auguest|September|October|November|December|Jan|Feb|Mar|Apr|Jun|Jul|Aug|Sep|Sept|Oct|Nov|Dec)\b';

        // "May 16-31, 2026": an issue covering a range is dated by its first day
        if (preg_match('/(' . $months . ')\s+(\d{1,2})\s+(\d{1,2})\s+(\d{4})/i', $clean, $m)) {
            if ($date = self::safeDate($m[4], $m[1], $m[2])) return $date;
        }

        // Month Day Year or Day Month Year
        if (preg_match('/(?:(' . $months . ')\s+(\d{1,2})|(\d{1,2})\s+(' . $months . '))\s+(\d{4})/i', $clean, $matches)) {
            $month = !empty($matches[1]) ? $matches[1] : $matches[4];
            $day = !empty($matches[2]) ? $matches[2] : $matches[3];
            $year = $matches[5];

            if ($date = self::safeDate($year, $month, $day)) return $date;
        }

        // Year Month Day (numeric or with month name)
        if (preg_match('/(\d{4})\s+(' . $months . '|\d{1,2})\s+(\d{1,2})/i', $clean, $matches)) {
            if ($date = self::safeDate($matches[1], $matches[2], $matches[3])) return $date;
        }

        // 2. Numeric patterns: D M Y first, then M D Y
        if (preg_match('/(\d{1,2})\s+(\d{1,2})\s+(\d{4})/', $clean, $matches)) {
            $date = self::safeDate($matches[3], $matches[2], $matches[1])
                ?? self::safeDate($matches[3], $matches[1], $matches[2]);
            if ($date) return $date;
        }

        // 3. Month Year only
        if (preg_match('/(' . $months . ')\s+(\d{4})/i', $clean, $matches)) {
            return self::safeDate($matches[2], $matches[1], 1);
        }

        // "beano 2023 october"
        if (preg_match('/\b(\d{4})\s+(' . $months . ')/i', $clean, $matches)) {
            return self::safeDate($matches[1], $matches[2], 1);
        }

        return null;
    }

    /**
     * Build a date only when it really exists. Carbon rolls impossible dates over
     * (day 16, month 31 silently becomes July 2028), which mis-sorts the library.
     */
    private static function safeDate($year, $month, $day): ?\Carbon\Carbon
    {
        if (!is_numeric($month)) {
            $map = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6,
                'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12];
            $month = $map[strtolower(substr($month, 0, 3))] ?? 0;
        }

        $year = (int) $year;
        if ($year < 1800 || $year > (int) date('Y') + 2 || !checkdate((int) $month, (int) $day, $year)) {
            return null;
        }

        return \Carbon\Carbon::create($year, (int) $month, (int) $day)->startOfDay();
    }
}
