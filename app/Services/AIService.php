<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\AiLog;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Auth;

class AIService
{
    private const OLLAMA_DEFAULT_URL = 'http://127.0.0.1:11434/v1';

    private const OMNIROUTE_DEFAULT_URL = 'http://127.0.0.1:20128/v1';

    /**
     * Generate metadata for a comic based on its extracted text.
     *
     * @param string $text Extracted text from the PDF
     * @param array{title?: string, author?: string, filename?: string, description?: string, used_title_fallback?: bool}|null $context
     * @return array|null An array containing ['summary' => string, 'rating' => float, 'tags' => array] or null on failure.
     */
    public function generateMetadata(string $text, ?int $userId = null, ?array $context = null): ?array
    {
        $prompt = function (bool $isLocal) use ($text, $context) {
            // Cut on a character boundary: half a Malayalam letter cannot be sent as JSON.
            $body = mb_strcut($text, 0, $isLocal ? 3500 : 8000, 'UTF-8');

            if (($context['used_title_fallback'] ?? false) || strlen(trim($body)) < 80) {
                $body = $this->buildTitleFallbackContext($context ?? [], $body);
            }

            return "You are a professional comic book and manga reviewer. Based on the following extracted text from the beginning of a comic book, please provide:
1. A concise, engaging summary (2-3 sentences max).
2. A maturity/quality rating out of 5.0 (just the number).
3. A list of 3-5 relevant genre tags (e.g., Action, Sci-Fi, Fantasy, Slice of Life).

Return your response EXCLUSIVELY in the following JSON format, with no markdown formatting or extra text:
{
  \"summary\": \"The story follows...\",
  \"rating\": 4.5,
  \"tags\": [\"Action\", \"Sci-Fi\", \"Adventure\"]
}

Extracted Text:
" . $body;
        };

        return $this->ask('auto-tag', $prompt, fn(string $content) => $this->decodeJsonResponse($content, 'auto-tag'), $userId);
    }

    /**
     * A readable title for a file name the naming rules could not read, or null.
     */
    public function suggestTitle(string $filename, ?int $userId = null): ?string
    {
        $prompt = fn() => "Write a clean library title for a magazine, comic or book from its PDF file name.
Rules:
- Fix capitals and misspelled English words and months, such as \"cotober\" for October.
- Remove website names, scanner app names, ISBNs, clock times and other codes that are not part of the title.
- The word \"unknown\" is filler: remove it.
- Many names are Malayalam written in English letters (Balarama, Balabhumi, Poompatta). Keep those spellings. Keep Malayalam script as it is and never translate it.
- Do not reorder words or add punctuation, except for dates.
- Write a date as \"Balarama 21 November 2026\". Never add a number, date, author or fact that is not in the file name.

Return ONLY this JSON: {\"title\": \"...\"}

File name: " . $filename;

        return $this->ask('suggest-title', $prompt, function (string $content) use ($filename) {
            $title = preg_match('/\{.*\}/s', $content, $m) ? (json_decode($m[0], true)['title'] ?? null) : null;
            $title = is_string($title) ? trim(preg_replace('/\s+/u', ' ', $title) ?? '') : '';

            if ($title === '' || mb_strlen($title) > 200 || !preg_match('/\p{L}{2}/u', $title)) {
                return null;
            }

            // A made-up issue number or date is worse than an untidy title.
            preg_match_all('/\d+/', $filename, $known);
            preg_match_all('/\d+/', $title, $used);
            $invented = array_diff(array_map('intval', $used[0]), array_map('intval', $known[0]));

            return $invented ? null : $title;
        }, $userId);
    }

    /**
     * The configured provider, then the fallback. Providers missing a key are left out.
     *
     * @return list<array{provider: string, key: string, model: string, base_url: string}>
     */
    public function targets(): array
    {
        $targets = [[
            'provider' => (string) Setting::get('ai_provider', 'openai'),
            'key' => (string) Setting::get('ai_api_key', ''),
            'model' => (string) Setting::get('ai_model', 'gpt-4o'),
            'base_url' => (string) Setting::get('ai_base_url', ''),
        ]];

        if (Setting::get('ai_fallback_enabled', '0') === '1' && $targets[0]['provider'] !== 'omniroute') {
            $targets[] = [
                'provider' => 'omniroute',
                'key' => (string) Setting::get('ai_fallback_api_key', ''),
                'model' => (string) Setting::get('ai_fallback_model', '') ?: 'auto',
                'base_url' => (string) Setting::get('ai_fallback_base_url', ''),
            ];
        }

        return array_values(array_filter(
            $targets,
            fn($t) => $this->providerConfigured($t['provider'], $t['key'], $t['base_url'])
        ));
    }

    /**
     * Ask each provider in turn until one gives an answer that $parse accepts.
     *
     * @param callable(bool): string $prompt receives whether the model is a small local one
     * @param callable(string): mixed $parse returns null to reject the answer
     */
    private function ask(string $action, callable $prompt, callable $parse, ?int $userId): mixed
    {
        $targets = $this->targets();
        if (!$targets) {
            Log::error('AIService: API key is not configured.');
        }

        foreach ($targets as $target) {
            ['provider' => $provider, 'model' => $model, 'base_url' => $baseUrl] = $target;
            $startedAt = microtime(true);

            try {
                $text = $prompt($this->usesLocalLlm($provider, $baseUrl));
                $this->logProviderSelection($action, $provider, $model, $baseUrl);
                $response = $this->send($target, $text);

                if (!$response->successful()) {
                    Log::error("AIService [$action]: $provider returned HTTP {$response->status()}", ['body' => mb_strcut($response->body(), 0, 500, 'UTF-8')]);
                    continue;
                }

                $content = (string) $response->json($this->contentPath($provider));
                $tokens = $this->tokensUsed($response);
                $this->logUsage($action, $provider, $model, $text, $content, $tokens, $userId);
                $this->logProviderResponse($action, $provider, $model, $baseUrl, $startedAt, $tokens);

                $answer = $parse($content);
                if ($answer !== null) {
                    return $answer;
                }
                Log::warning("AIService [$action]: $provider gave an unusable answer");
            } catch (\Exception $e) {
                Log::error("AIService [$action]: $provider failed: " . $e->getMessage());
            }
        }

        return null;
    }

    /** @param array{provider: string, key: string, model: string, base_url: string} $target */
    private function send(array $target, string $prompt, bool $test = false)
    {
        ['provider' => $provider, 'key' => $key, 'model' => $model] = $target;
        $url = $this->resolveBaseUrl($provider, $target['base_url']);

        if ($provider === 'anthropic') {
            return Http::withHeaders(['x-api-key' => $key, 'anthropic-version' => '2023-06-01'])
                ->timeout(60)
                ->post("$url/messages", [
                    'model' => $model,
                    'max_tokens' => $test ? 16 : 1024,
                    'messages' => [['role' => 'user', 'content' => $prompt]],
                ]);
        }

        if ($provider === 'gemini') {
            // In a header, not the address: failed addresses end up in the log.
            return Http::withHeaders(['x-goog-api-key' => $key])
                ->timeout(60)
                ->post("$url/models/{$model}:generateContent", [
                    'contents' => [['parts' => [['text' => $prompt]]]],
                    ...($test ? [] : ['generationConfig' => ['responseMimeType' => 'application/json']]),
                ]);
        }

        if (!in_array($provider, ['openai', 'custom', 'ollama', 'omniroute'], true)) {
            throw new \InvalidArgumentException('Unsupported AI provider.');
        }

        $isLocal = $this->usesLocalLlm($provider, $target['base_url']);
        $payload = [
            'model' => $model,
            'messages' => [
                ...($test ? [] : [['role' => 'system', 'content' => 'You are a helpful assistant that only responds in valid JSON.']]),
                ['role' => 'user', 'content' => $prompt],
            ],
            'stream' => false,
        ];

        if (!$test && $isLocal) {
            $payload['options'] = $this->ollamaGenerationOptions();
        } elseif (!$test && $provider !== 'omniroute') {
            // OmniRoute may pick a model that rejects this option.
            $payload['response_format'] = ['type' => 'json_object'];
        }

        // Together with a 90 second fallback this stays under the job's 600 seconds.
        $timeout = $isLocal ? ($test ? 180 : 480) : ($provider === 'omniroute' ? 90 : 60);

        return $this->chatCompletions($url, $provider === 'ollama' ? null : $key, $payload, $timeout);
    }

    private function contentPath(string $provider): string
    {
        return match ($provider) {
            'anthropic' => 'content.0.text',
            'gemini' => 'candidates.0.content.parts.0.text',
            default => 'choices.0.message.content',
        };
    }

    private function tokensUsed($response): int
    {
        return (int) ($response->json('usage.total_tokens')
            ?? $response->json('usageMetadata.totalTokenCount')
            ?? ($response->json('usage.input_tokens', 0) + $response->json('usage.output_tokens', 0)));
    }

    public function providerConfigured(string $provider, ?string $apiKey, string $baseUrl = ''): bool
    {
        $apiKey = $apiKey ?? '';

        // OmniRoute can be run without a key, so let it answer for itself.
        return in_array($provider, ['ollama', 'omniroute'], true)
            || $this->isLocalOllamaUrl($baseUrl)
            || $apiKey !== '';
    }

    public function isLocalOllamaUrl(string $baseUrl): bool
    {
        if ($baseUrl === '') {
            return false;
        }

        return (bool) preg_match('#^https?://(127\.0\.0\.1|localhost)(:11434)?(/v1)?/?$#i', rtrim($baseUrl, '/'))
            || str_contains(rtrim($baseUrl, '/'), ':11434/v1');
    }

    public function usesLocalLlm(string $provider, string $baseUrl = ''): bool
    {
        return $provider === 'ollama'
            || $this->isLocalOllamaUrl($this->resolveBaseUrl($provider, $baseUrl));
    }

    public function getConfiguredProvider(): array
    {
        $provider = (string) Setting::get('ai_provider', 'openai');
        $model = (string) Setting::get('ai_model', 'gpt-4o');
        $baseUrl = (string) Setting::get('ai_base_url', '');
        $resolvedUrl = $this->resolveBaseUrl($provider, $baseUrl);

        return [
            'provider' => $provider,
            'model' => $model,
            'base_url' => $resolvedUrl,
            'is_local' => $this->usesLocalLlm($provider, $baseUrl),
        ];
    }

    private function logProviderSelection(string $action, string $provider, string $model, string $baseUrl): void
    {
        $resolvedUrl = $this->resolveBaseUrl($provider, $baseUrl);
        $context = [
            'action' => $action,
            'provider' => $provider,
            'model' => $model,
            'base_url' => $resolvedUrl,
        ];

        if ($this->usesLocalLlm($provider, $baseUrl)) {
            Log::info('AIService: using local LLM (Ollama)', $context);
            return;
        }

        Log::info('AIService: using remote LLM', $context);
    }

    private function logProviderResponse(string $action, string $provider, string $model, string $baseUrl, float $startedAt, int $tokens = 0): void
    {
        $latencyMs = (int) round((microtime(true) - $startedAt) * 1000);
        $context = [
            'action' => $action,
            'provider' => $provider,
            'model' => $model,
            'latency_ms' => $latencyMs,
            'tokens' => $tokens,
        ];

        if ($this->usesLocalLlm($provider, $baseUrl)) {
            Log::info('AIService: local LLM (Ollama) response received', $context);
            return;
        }

        Log::info('AIService: remote LLM response received', $context);
    }

    private function logTestConnectionResult(string $provider, string $model, string $baseUrl, array $result): void
    {
        if (!$this->usesLocalLlm($provider, $baseUrl)) {
            return;
        }

        if ($result['success'] ?? false) {
            Log::info('AIService: local LLM (Ollama) test connection succeeded', [
                'model' => $model,
                'latency_ms' => $result['latency_ms'] ?? null,
                'response' => $result['response'] ?? null,
            ]);
            return;
        }

        Log::warning('AIService: local LLM (Ollama) test connection failed', [
            'model' => $model,
            'message' => $result['message'] ?? 'Unknown error',
        ]);
    }

    /**
     * Send a minimal prompt to verify provider connectivity and model availability.
     *
     * @return array{success: bool, message: string, response?: string, latency_ms?: int}
     */
    public function testConnection(string $provider, string $apiKey, string $model, string $baseUrl): array
    {
        if (empty($model)) {
            return ['success' => false, 'message' => 'Model name is required.'];
        }

        if (!$this->providerConfigured($provider, $apiKey, $baseUrl)) {
            return ['success' => false, 'message' => 'API token is required for this provider.'];
        }

        $prompt = 'Reply with exactly the single word: OK';
        $startedAt = microtime(true);

        $this->logProviderSelection('test-connection', $provider, $model, $baseUrl);

        try {
            $response = $this->send(['provider' => $provider, 'key' => $apiKey, 'model' => $model, 'base_url' => $baseUrl], $prompt, test: true);
            $result = $this->buildTestResult($response, $startedAt, $this->contentPath($provider));
            $this->logTestConnectionResult($provider, $model, $baseUrl, $result);

            return $result;
        } catch (\Exception $e) {
            Log::error('AIService testConnection Exception: ' . $e->getMessage());

            return [
                'success' => false,
                'message' => 'Connection failed: ' . $e->getMessage(),
            ];
        }
    }

    public function resolveBaseUrl(string $provider, string $baseUrl): string
    {
        if (!empty($baseUrl)) {
            return rtrim($baseUrl, '/');
        }

        return match ($provider) {
            'ollama' => self::OLLAMA_DEFAULT_URL,
            'omniroute' => self::OMNIROUTE_DEFAULT_URL,
            'anthropic' => 'https://api.anthropic.com/v1',
            'gemini' => 'https://generativelanguage.googleapis.com/v1beta',
            default => 'https://api.openai.com/v1',
        };
    }

    private function chatCompletions(string $baseUrl, ?string $apiKey, array $payload, int $timeout = 60)
    {
        if ($this->isLocalOllamaUrl($baseUrl)) {
            Log::info('AIService: waiting for local LLM (Ollama) response...', [
                'model' => $payload['model'] ?? null,
                'timeout_seconds' => $timeout,
            ]);
        }

        $request = Http::timeout($timeout);

        if (!empty($apiKey)) {
            $request = $request->withToken($apiKey);
        }

        return $request->post(rtrim($baseUrl, '/') . '/chat/completions', $payload);
    }

    private function buildTestResult($response, float $startedAt, string $contentPath): array
    {
        $latencyMs = (int) round((microtime(true) - $startedAt) * 1000);

        if (!$response->successful()) {
            $error = $response->json('error.message')
                ?? $response->json('error')
                ?? trim($response->body());

            if (is_array($error)) {
                $error = json_encode($error);
            }

            return [
                'success' => false,
                'message' => 'Provider returned an error: ' . ($error ?: 'Unknown error'),
                'latency_ms' => $latencyMs,
            ];
        }

        $content = trim((string) $response->json($contentPath));

        if ($content === '') {
            return [
                'success' => false,
                'message' => 'Provider responded but returned empty content.',
                'latency_ms' => $latencyMs,
            ];
        }

        return [
            'success' => true,
            'message' => 'Connection successful.',
            'response' => $content,
            'latency_ms' => $latencyMs,
        ];
    }

    private function buildTitleFallbackContext(array $context, string $extractedText): string
    {
        $lines = array_filter([
            isset($context['title']) ? 'Title: ' . $context['title'] : null,
            !empty($context['author']) ? 'Author: ' . $context['author'] : null,
            !empty($context['filename']) ? 'Filename: ' . $context['filename'] : null,
            !empty($context['description']) ? 'Description: ' . $context['description'] : null,
            'Note: PDF text extraction returned very little content (likely a scanned/image PDF). Infer genre and write a short summary from the title and metadata.',
            $extractedText !== '' ? 'Extracted text fragment: ' . $extractedText : null,
        ]);

        return implode("\n", $lines);
    }

    private function ollamaGenerationOptions(): array
    {
        return [
            'num_predict' => 400,
            'temperature' => 0.2,
        ];
    }

    private function decodeJsonResponse(?string $content, string $action = 'auto-tag'): ?array
    {
        if ($content === null || $content === '') {
            return null;
        }

        $cleanContent = trim($content);
        $cleanContent = preg_replace('/^```(?:json)?\s*(.*?)\s*```$/ms', '$1', $cleanContent);

        if (preg_match('/\{.*\}/s', $cleanContent, $matches)) {
            $cleanContent = $matches[0];
        }

        $decoded = json_decode($cleanContent, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            return $this->normalizeMetadata($decoded);
        }

        $repaired = $this->repairTruncatedJson($cleanContent);
        if ($repaired !== null) {
            Log::warning("AIService [{$action}]: repaired truncated JSON from LLM response");
            return $this->normalizeMetadata($repaired);
        }

        Log::error("AIService JSON Decode Error [{$action}]: " . json_last_error_msg(), [
            'preview' => substr($content, 0, 400),
        ]);

        return null;
    }

    private function normalizeMetadata(array $decoded): ?array
    {
        $summary = $decoded['summary'] ?? null;
        if (!is_string($summary) || trim($summary) === '') {
            return null;
        }

        $rating = $decoded['rating'] ?? null;
        if (is_string($rating)) {
            $rating = (float) preg_replace('/[^0-9.]/', '', $rating);
        }

        $tags = $decoded['tags'] ?? [];
        if (is_string($tags)) {
            $tags = array_filter(array_map('trim', explode(',', $tags)));
        }

        return [
            'summary' => trim($summary),
            'rating' => is_numeric($rating) ? (float) $rating : null,
            'tags' => array_values(array_filter((array) $tags)),
        ];
    }

    private function repairTruncatedJson(string $content): ?array
    {
        $summary = null;
        $rating = null;
        $tags = [];

        if (preg_match('/"summary"\s*:\s*"((?:[^"\\\\]|\\\\.)*)"/s', $content, $m)) {
            $summary = stripcslashes($m[1]);
        }

        if (preg_match('/"rating"\s*:\s*([0-9.]+)/', $content, $m)) {
            $rating = (float) $m[1];
        }

        if (preg_match('/"tags"\s*:\s*\[(.*?)\]/s', $content, $m)) {
            preg_match_all('/"((?:[^"\\\\]|\\\\.)*)"/', $m[1], $tagMatches);
            $tags = array_map('stripcslashes', $tagMatches[1] ?? []);
        }

        if ($summary === null) {
            return null;
        }

        return [
            'summary' => $summary,
            'rating' => $rating,
            'tags' => $tags,
        ];
    }

    private function logUsage($action, $provider, $model, $prompt, $response, $tokens, ?int $userId = null)
    {
        try {
            AiLog::create([
                'user_id' => $userId ?? Auth::id(),
                'action' => $action,
                'provider' => $provider,
                'model' => $model,
                'prompt' => is_string($prompt) ? $prompt : json_encode($prompt),
                'response' => is_string($response) ? $response : json_encode($response),
                'tokens_used' => $tokens,
            ]);
        } catch (\Exception $e) {
            Log::error("Failed to log AI usage: " . $e->getMessage());
        }
    }
}
