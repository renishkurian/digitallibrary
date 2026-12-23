<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Signing in from an app: email and password once, then a token that belongs to that device. */
class SessionController extends Controller
{
    public function store(LoginRequest $request)
    {
        $device = $request->validate(['device' => 'required|string|max:100'])['device'];
        // Same check and same limit on wrong passwords as the website.
        $request->authenticate();
        /** @var User $user */
        $user = Auth::guard('web')->user();

        return response()->json(['token' => $user->createToken($device)->plainTextToken, 'user' => $this->me($user)], 201);
    }

    public function show(Request $request)
    {
        return response()->json($this->me($request->user()));
    }

    public function destroy(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Signed out.']);
    }

    private function me(User $user): array
    {
        return ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'is_admin' => $user->isAdmin()];
    }
}
