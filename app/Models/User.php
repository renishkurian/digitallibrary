<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, HasRoles;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'is_admin',
        'last_login_at',
        'daily_goal_minutes',
    ];

    protected static function booted(): void
    {
        // A new password signs every app out, and a deleted account leaves no token behind.
        static::updated(fn(User $user) => $user->wasChanged('password') ? $user->tokens()->delete() : null);
        static::deleted(fn(User $user) => $user->tokens()->delete());
    }

    public function isAdmin(): bool
    {
        return (bool) $this->is_admin || $this->hasRole('admin');
    }

    public function readComics()
    {
        return $this->belongsToMany(Comic::class, 'comic_user')
            ->withPivot('last_read_page', 'total_seconds_spent')
            ->withTimestamps();
    }

    public function sharedComics()
    {
        return $this->belongsToMany(Comic::class, 'comic_user_access');
    }

    public function comicPlaylists()
    {
        return $this->hasMany(ComicPlaylist::class)->orderBy('sort_order');
    }

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'daily_goal_minutes' => 'integer',
            'last_login_at' => 'datetime',
        ];
    }
}
