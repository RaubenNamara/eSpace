<?php

declare(strict_types=1);

namespace eSpace\App\Services;

use eSpace\Config\Config;
use RuntimeException;

/**
 * The one way Tusome's own features ask an AI for something (marking, drafting questions, simple
 * English, the help desk...). It asks Tusome AI, the school's own model on its own server
 * (tusome-ai: backend/app/routers/service.py), with a signature made from the secret both sides
 * already share for sign-in.
 *
 * Google Gemini is only the spare: used when GEMINI_API_KEY is set and Tusome AI is not set up or
 * does not answer. Leave the key out and nothing is ever sent to Google.
 *
 * A request is written once, in Gemini's shape (contents, systemInstruction, generationConfig).
 */
class AiEngine
{
    private const GEMINI_MODEL = 'gemini-3.6-flash';
    private const BUSY = 'The AI is busy just now. Please try again in a few minutes.';

    public static function own(): bool
    {
        return strlen((string) Config::get('TUSOME_AI_SSO_SECRET', '')) >= 32 && self::url() !== '' && function_exists('curl_init');
    }

    public static function isConfigured(): bool
    {
        return self::own() || (self::geminiKey() !== '' && function_exists('curl_init'));
    }

    /**
     * The AI's answer, as text (JSON text when the request has a responseSchema).
     * @param string $quality careful: the larger, slower model. quick: for a person waiting
     * @throws RuntimeException with words that can be shown to the person
     */
    public static function ask(array $request, string $quality = 'careful', int $seconds = 60): string
    {
        if (self::own()) {
            try {
                return self::wait(self::start($request, $quality), $seconds);
            } catch (RuntimeException $e) {
                error_log('Tusome AI: ' . $e->getMessage());
                if (self::geminiKey() === '') {
                    throw new RuntimeException(self::BUSY);
                }
            }
        }
        if (self::geminiKey() === '') {
            throw new RuntimeException('The AI is not set up yet.');
        }
        return self::gemini($request, $seconds);
    }

    // ---- Tusome AI ---------------------------------------------------------------------------

    /**
     * Hands the work to Tusome AI and returns its number; result() gives the answer when ready. Waiting
     * work nobody asks about for two minutes is dropped. Work in one group is asked about together.
     */
    public static function start(array $request, string $quality = 'careful', string $group = ''): string
    {
        $config = $request['generationConfig'] ?? [];
        $job = [
            'system' => self::words($request['systemInstruction'] ?? []),
            'messages' => array_map(fn ($c) => ['role' => ($c['role'] ?? 'user') === 'model' ? 'assistant' : 'user', 'content' => self::words($c)], $request['contents']),
            'max_tokens' => max(16, min(4000, (int) ($config['maxOutputTokens'] ?? 800))),
            'temperature' => (float) ($config['temperature'] ?? 0.3),
            'quality' => $quality,
            'group' => $group,
        ];
        if (isset($config['responseSchema'])) {
            $job['json_schema'] = self::schema($config['responseSchema']);
        }
        $r = self::call('POST', '/api/service/jobs', $job);
        return (string) ($r['id'] ?? throw new RuntimeException('no job number came back'));
    }

    /**
     * Hands a photo or PDF of written work to Tusome AI to be read; result()'s text is a JSON list,
     * the words on each page. Only ever the school's own AI: a learner's handwriting goes nowhere else.
     * @return array{id: string, pages: int, of: int}
     */
    public static function read(string $bytes, string $group = ''): array
    {
        $r = self::call('POST', '/api/service/read', ['file' => base64_encode($bytes), 'group' => $group], 0, 60);
        return ['id' => (string) ($r['id'] ?? throw new RuntimeException('no job number came back')), 'pages' => (int) ($r['pages'] ?? 1), 'of' => (int) ($r['of'] ?? 1)];
    }

    /** @return array{state: string, ahead: int, text: ?string, error: ?string} state: waiting, working, done, failed */
    public static function result(string $job, int $wait = 0): array
    {
        if (!preg_match('/^[0-9a-f]{32}$/', $job)) {
            throw new RuntimeException('not a job number');
        }
        return self::call('GET', "/api/service/jobs/{$job}", null, $wait) + ['state' => 'failed', 'ahead' => 0, 'text' => null, 'error' => null];
    }

    /** A job number that can be handed to a browser: it only opens for the same person and purpose */
    public static function ticket(string $job, string $purpose): string
    {
        return $job . '.' . substr(hash_hmac('sha256', "ticket\n{$job}\n{$purpose}", (string) Config::get('TUSOME_AI_SSO_SECRET', '')), 0, 32);
    }

    /** The job number in a ticket, or null when it is not one of ours for this purpose */
    public static function opened(mixed $ticket, string $purpose): ?string
    {
        $job = is_string($ticket) ? explode('.', $ticket)[0] : '';
        return preg_match('/^[0-9a-f]{32}$/', $job) && hash_equals(self::ticket($job, $purpose), $ticket) ? $job : null;
    }

    /** A question a teacher approved, kept by Tusome AI to train its own model on. Never in the way: failures are only logged */
    public static function teach(string $school, int $id, string $title, string $question, string $answer): void
    {
        if (!self::own()) {
            return;
        }
        try {
            self::call('POST', '/api/service/examples', ['school' => $school, 'source_id' => $id, 'title' => mb_substr($title, 0, 300), 'question' => mb_substr($question, 0, 500), 'answer' => mb_substr($answer, 0, 3000)], 0, 4);
        } catch (RuntimeException $e) {
            error_log('Tusome AI training example: ' . $e->getMessage());
        }
    }

    private static function wait(string $job, int $seconds): string
    {
        $until = microtime(true) + $seconds;
        do {
            $r = self::result($job, (int) max(1, min(20, $until - microtime(true))));
            if ($r['state'] === 'done') {
                return (string) $r['text'];
            }
            if ($r['state'] === 'failed') {
                throw new RuntimeException('failed: ' . ($r['error'] ?? ''));
            }
        } while (microtime(true) < $until);
        throw new RuntimeException("no answer in {$seconds} seconds");
    }

    private static function call(string $method, string $path, ?array $body = null, int $wait = 0, int $timeout = 15): array
    {
        $json = $body === null ? '' : json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        $ch = curl_init(self::url() . $path . ($wait ? "?wait={$wait}" : ''));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => $timeout + $wait,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json', 'X-Tusome-Service: ' . self::signature($method, $path, $json, time(), bin2hex(random_bytes(16)))],
        ] + ($body === null ? [] : [CURLOPT_POSTFIELDS => $json]));
        $response = curl_exec($ch);
        $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        $decoded = is_string($response) ? json_decode($response, true) : null;
        if ($http < 200 || $http > 299 || !is_array($decoded)) {
            throw new RuntimeException($response === false ? "not reached: {$error}" : "{$path} answered {$http}");
        }
        return $decoded;
    }

    /** The same text Tusome AI signs: a label, the time, a one-time number, method, path and the body's hash */
    public static function signature(string $method, string $path, string $body, int $time, string $nonce): string
    {
        $text = implode("\n", ['tusome-service', $time, $nonce, $method, $path, hash('sha256', $body)]);
        return "{$time}.{$nonce}." . hash_hmac('sha256', $text, (string) Config::get('TUSOME_AI_SSO_SECRET', ''));
    }

    /** TUSOME_AI_API_URL only when servers must reach it at another address than people do */
    private static function url(): string
    {
        return rtrim((string) (Config::get('TUSOME_AI_API_URL', '') ?: Config::get('TUSOME_AI_URL', '')), '/');
    }

    private static function words(array $content): string
    {
        return implode("\n", array_column($content['parts'] ?? [], 'text'));
    }

    /** Gemini writes types in capitals; JSON Schema, which Tusome AI uses, in small letters */
    public static function schema(array $s): array
    {
        $out = [];
        foreach ($s as $k => $v) {
            $out[$k] = match (true) {
                $k === 'type' && is_string($v) => strtolower($v),
                $k === 'properties' => array_map([self::class, 'schema'], $v),
                $k === 'items' => self::schema($v),
                default => $v,
            };
        }
        return $out;
    }

    // ---- Google Gemini, the spare ------------------------------------------------------------

    private static function geminiKey(): string
    {
        return (string) (Config::getGeminiConfig()['api_key'] ?? '');
    }

    private static function gemini(array $request, int $seconds): string
    {
        // "thinking" shares maxOutputTokens with the answer and once cut answers short: kept small
        $request['generationConfig']['thinkingConfig'] = ['thinkingLevel' => 'minimal'];
        if (isset($request['generationConfig']['responseSchema'])) {
            $request['generationConfig']['responseMimeType'] = 'application/json';
        }
        $ch = curl_init('https://generativelanguage.googleapis.com/v1beta/models/' . self::GEMINI_MODEL . ':generateContent');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_TIMEOUT => $seconds,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'x-goog-api-key: ' . self::geminiKey()],
            CURLOPT_POSTFIELDS => json_encode($request, JSON_INVALID_UTF8_SUBSTITUTE),
        ]);
        $response = curl_exec($ch);
        $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        $decoded = json_decode((string) $response, true);
        $text = $decoded['candidates'][0]['content']['parts'][0]['text'] ?? null;
        if ($http !== 200 || !is_string($text) || ($decoded['candidates'][0]['finishReason'] ?? 'STOP') !== 'STOP') {
            error_log("Gemini answered {$http}: " . ($decoded['error']['message'] ?? $error));
            throw new RuntimeException(self::BUSY);
        }
        return $text;
    }
}
