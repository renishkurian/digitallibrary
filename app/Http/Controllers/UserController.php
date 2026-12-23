<?php

namespace App\Http\Controllers;

use App\Models\Comic;
use App\Models\User;
use App\Services\ReadingStatsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    public function index()
    {
        $users = User::with('roles')
            ->withCount('readComics')
            ->orderBy('name')
            ->paginate(50)
            ->through(fn($user) => [
                'id'          => $user->id,
                'name'        => $user->name,
                'email'       => $user->email,
                'roles'       => $user->getRoleNames(),
                'is_admin'    => $user->isAdmin(),
                'last_login_at' => $user->last_login_at?->diffForHumans(),
                'read_comics_count' => $user->read_comics_count,
                'created_at'  => $user->created_at?->format('M d, Y'),
            ]);

        return Inertia::render('Admin/Users/Index', [
            'users' => $users,
            'roles' => Role::pluck('name'),
        ]);
    }

    public function update(Request $request, User $user)
    {
        $request->validate([
            'name'     => 'required|string|max:255',
            'email'    => 'required|email|unique:users,email,' . $user->id,
            'password' => 'nullable|string|min:8|confirmed',
        ]);

        $data = $request->only('name', 'email');
        if ($request->filled('password')) {
            $data['password'] = $request->password; // hashed by the model cast
        }

        $user->update($data);

        return back()->with('success', 'User updated successfully.');
    }

    public function assignRole(Request $request, User $user)
    {
        $request->validate([
            'role' => 'required|string|exists:roles,name',
        ]);

        // Never lock the library: you cannot demote yourself.
        if ($user->is($request->user()) && $request->role !== 'admin') {
            return back()->with('error', 'You cannot remove your own admin role.');
        }

        // Sync: remove all roles and assign only the selected one
        $user->syncRoles([$request->role]);

        // Keep is_admin column in sync for backwards compat
        $user->update(['is_admin' => $request->role === 'admin']);

        return back()->with('success', 'Role updated.');
    }

    public function destroy(User $user)
    {
        /** @var \App\Models\User|null $currentUser */
        $currentUser = Auth::user();
        if ($user->id === ($currentUser ? $currentUser->id : null)) {
            return back()->with('error', 'You cannot delete yourself.');
        }

        $user->delete();

        return back()->with('success', 'User deleted.');
    }

    public function readingStats(Request $request, ReadingStatsService $stats)
    {
        $user = $request->user();

        $read = $user->readComics()->with('shelves:id,name')
            ->orderByDesc('comic_user.updated_at')->get();

        // Totals count everything; titles and shelf names leave out what is hidden now.
        $listed = $read->whereIn('id', Comic::visible($user)->whereKey($read->modelKeys())->pluck('comics.id'));

        $finished = $read->filter(fn($c) => Comic::progressFor($c->pivot, $c->pages_count)['finished']);

        return Inertia::render('Users/ReadingStats', [
            'days' => $stats->dailySeconds($user, 84),
            'streak' => $stats->streak($user),
            'goal' => $user->daily_goal_minutes ?? 15,
            'totals' => [
                'seconds' => (int) $read->sum('pivot.total_seconds_spent'),
                'opened' => $read->count(),
                'finished' => $finished->count(),
                'pages' => (int) $read->sum(fn($c) => $c->pivot->last_read_page),
            ],
            'shelves' => $listed->groupBy(fn($c) => $c->shelves->first()?->label() ?? 'Unfiled')
                ->map(fn($group, $name) => [
                    'name' => $name,
                    'seconds' => (int) $group->sum('pivot.total_seconds_spent'),
                    'count' => $group->count(),
                ])->sortByDesc('seconds')->take(6)->values(),
            'history' => $listed->take(30)->map(fn($c) => [
                'id' => $c->hash_id,
                'title' => $c->title,
                'date' => $c->published_date?->format('Y-m-d'),
                'shelf' => $c->shelves->first()?->label(),
                'thumbnail' => $c->thumbnail,
                'seconds' => (int) $c->pivot->total_seconds_spent,
                'progress' => Comic::progressFor($c->pivot, $c->pages_count),
                'when' => $c->pivot->updated_at?->diffForHumans(),
            ])->values(),
        ]);
    }
}
