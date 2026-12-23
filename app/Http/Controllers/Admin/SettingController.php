<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\AIService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class SettingController extends Controller
{
    public function index()
    {
        $settings = [
            'ai_enabled' => Setting::get('ai_enabled', '0'),
            'ai_provider' => Setting::get('ai_provider', 'openai'),
            'ai_base_url' => Setting::get('ai_base_url', ''),
            // Never send the stored key to the browser, only whether one exists.
            'ai_api_key' => Setting::get('ai_api_key', '') ? '********' : '',
            'ai_model' => Setting::get('ai_model', 'gpt-4o'),
            'ai_fallback_enabled' => Setting::get('ai_fallback_enabled', '0'),
            'ai_fallback_base_url' => Setting::get('ai_fallback_base_url', '') ?: 'http://127.0.0.1:20128/v1',
            'ai_fallback_api_key' => Setting::get('ai_fallback_api_key', '') ? '********' : '',
            'ai_fallback_model' => Setting::get('ai_fallback_model', '') ?: 'auto',
            'registration_open' => Setting::get('registration_open', '1'),
        ];

        return Inertia::render('Admin/Settings/Index', [
            'settings' => $settings
        ]);
    }

    public function update(Request $request)
    {
        $request->validate([
            'ai_enabled' => 'required|in:0,1',
            'ai_provider' => 'required|string',
            'ai_base_url' => 'nullable|url',
            'ai_api_key' => 'nullable|string',
            'ai_model' => 'nullable|string',
            'ai_fallback_enabled' => 'nullable|in:0,1',
            'ai_fallback_base_url' => 'nullable|url',
            'ai_fallback_api_key' => 'nullable|string',
            'ai_fallback_model' => 'nullable|string',
            'registration_open' => 'nullable|in:0,1',
        ]);

        if ($request->filled('registration_open')) {
            Setting::set('registration_open', $request->registration_open);
        }

        // A key belongs to one provider: never send the old one to a new address.
        if ($request->ai_provider !== Setting::get('ai_provider', 'openai')) {
            Setting::set('ai_api_key', '');
        }

        Setting::set('ai_enabled', $request->ai_enabled);
        Setting::set('ai_provider', $request->ai_provider);
        Setting::set('ai_base_url', $request->ai_base_url ?? '');

        // A blank or masked field means "keep the current key".
        if ($request->filled('ai_api_key') && $request->ai_api_key !== '********') {
            Setting::set('ai_api_key', $request->ai_api_key);
        }

        Setting::set('ai_model', $request->ai_model ?? '');

        if ($request->filled('ai_fallback_enabled')) {
            Setting::set('ai_fallback_enabled', $request->ai_fallback_enabled);
            Setting::set('ai_fallback_base_url', $request->ai_fallback_base_url ?? '');
            Setting::set('ai_fallback_model', $request->ai_fallback_model ?? '');
            if ($request->filled('ai_fallback_api_key') && $request->ai_fallback_api_key !== '********') {
                Setting::set('ai_fallback_api_key', $request->ai_fallback_api_key);
            }
        }

        return redirect()->back()->with('success', 'Settings updated successfully.');
    }

    public function test(Request $request, AIService $aiService)
    {
        $request->validate([
            'ai_provider' => 'required|string',
            'ai_base_url' => 'nullable|url',
            'ai_api_key' => 'nullable|string',
            'ai_model' => 'required|string',
            'fallback' => 'nullable|boolean',
        ]);

        $apiKey = (string) ($request->input('ai_api_key') ?? '');
        if ($apiKey === '********' || $apiKey === '') {
            $apiKey = match (true) {
                $request->boolean('fallback') => (string) Setting::get('ai_fallback_api_key', ''),
                $request->ai_provider === Setting::get('ai_provider', 'openai') => (string) Setting::get('ai_api_key', ''),
                default => '',
            };
        }

        $result = $aiService->testConnection(
            $request->ai_provider,
            $apiKey,
            $request->ai_model,
            (string) ($request->ai_base_url ?? ''),
        );

        if (!$result['success']) {
            return response()->json($result, 422);
        }

        return response()->json($result);
    }
}
