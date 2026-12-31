<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mencatat seluruh request API dari aplikasi mobile myInU Staff & myInU Student
 * ke kanal log harian terpisah agar error/kendala mudah ditelusuri di project RAG.
 */
class LogMobileClientRequests
{
    private const CLIENT_STAFF = 'myinu_staff';

    private const CLIENT_STUDENT = 'myinu_student';

    private const CLIENT_UNKNOWN = 'myinu_mobile';

    private const MAX_DEPTH = 4;

    private const MAX_ARRAY_ITEMS = 50;

    private const MAX_STRING_LENGTH = 500;

    private const SENSITIVE_KEY_FRAGMENTS = [
        'password',
        'secret',
        'token',
        'authorization',
        'cookie',
        'api_key',
        'apikey',
        'otp',
        'pin',
        'embedding',
        'face_image',
        'image_base64',
        'selfie_base64',
        'photo_base64',
        'signature',
    ];

    /**
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->is('api/*')) {
            return $next($request);
        }

        $startedAt = hrtime(true);
        $requestId = $this->resolveRequestId($request);
        $request->attributes->set('mobile_request_id', $requestId);

        try {
            $response = $next($request);
        } catch (\Throwable $e) {
            $this->safeLog($request, null, $e, $requestId, $this->elapsedMs($startedAt));

            throw $e;
        }

        $this->safeLog($request, $response, null, $requestId, $this->elapsedMs($startedAt));

        return $response;
    }

    private function safeLog(
        Request $request,
        ?Response $response,
        ?\Throwable $thrown,
        string $requestId,
        float $durationMs,
    ): void {
        try {
            $detection = $this->detectClient($request);
            if ($detection === null) {
                return;
            }

            [$channel, $clientLabel, $detectedBy] = $detection;

            if ($response !== null && ! $response->headers->has('X-Request-Id')) {
                $response->headers->set('X-Request-Id', $requestId);
            }

            $status = $response?->getStatusCode() ?? 500;
            $level = $status >= 500 ? 'error' : ($status >= 400 ? 'warning' : 'info');

            $exception = $thrown ?? $this->extractException($request, $response);
            $user = $this->resolveUser($request);
            $tokenName = $this->resolveTokenName($user);
            $responseMeta = $this->extractResponseMeta($response, $status);

            $context = [
                'request_id' => $requestId,
                'client' => $clientLabel,
                'detected_by' => $detectedBy,
                'environment' => $response?->headers->get('X-Environment') ?? (config('database.default') === 'mysql_demo' ? 'demo' : 'production'),
                'method' => $request->method(),
                'path' => $request->path(),
                'route_name' => $request->route()?->getName(),
                'status' => $status,
                'duration_ms' => round($durationMs, 2),
                'ip' => $request->ip(),
                'app_version' => $this->truncate($request->header('X-App-Version') ?? ''),
                'user_agent' => $this->truncate((string) $request->userAgent()),
                'user_id' => $user?->id,
                'username' => $user?->username,
                'token_name' => $tokenName,
                'query' => $this->sanitizeArray($request->query()),
            ];

            if (! in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
                $payload = $request->except(array_keys($request->allFiles()));
                $context['payload'] = $this->sanitizeArray($payload);
            }

            $files = $this->extractFileMeta($request->allFiles());
            if ($files !== []) {
                $context['files'] = $files;
            }

            if ($responseMeta !== []) {
                $context = array_merge($context, $responseMeta);
            }

            if ($exception !== null) {
                $context['exception'] = $this->formatException($exception, $status >= 500);
            }

            $message = sprintf(
                '[%s] %s %s -> %d (%.1fms)',
                $clientLabel,
                $request->method(),
                $request->path(),
                $status,
                $durationMs
            );

            Log::channel($channel)->log($level, $message, $context);
        } catch (\Throwable) {
            // Logging non-blocking: kegagalan penulisan log tidak boleh menggagalkan request utama.
        }
    }

    /**
     * @return array{0: string, 1: string, 2: string}|null [channel, label, detectedBy]
     */
    private function detectClient(Request $request): ?array
    {
        // 1. Header eksplisit (untuk versi aplikasi yang mengirim X-Client-App / X-App-Client)
        $clientHeader = (string) ($request->header('X-Client-App') ?: $request->header('X-App-Client', ''));
        if ($clientHeader !== '') {
            $classified = $this->classifyIdentifier($clientHeader);
            if ($classified !== null) {
                return [$classified[0], $classified[1], 'header'];
            }
        }

        // 2. Prefix route khusus mobile
        if ($request->is('api/v1/mobile/staff') || $request->is('api/v1/mobile/staff/*')) {
            return [self::CLIENT_STAFF, 'myinu-staff', 'route'];
        }
        if ($request->is('api/v1/mobile/mahasiswa') || $request->is('api/v1/mobile/mahasiswa/*')) {
            return [self::CLIENT_STUDENT, 'myinu-student', 'route'];
        }
        if ($request->is('api/v1/attendance') || $request->is('api/v1/attendance/*')) {
            return [self::CLIENT_STAFF, 'myinu-staff', 'route'];
        }

        // 3. Field device_name (saat login atau registrasi push token)
        $deviceName = (string) $request->input('device_name', '');
        if ($deviceName !== '') {
            $classified = $this->classifyIdentifier($deviceName);
            if ($classified !== null) {
                return [$classified[0], $classified[1], 'device_name'];
            }
        }

        // 4. Nama Passport access token (menangkap endpoint bersama seperti /api/simpeg/*, /api/modules/*, dll.)
        $tokenName = $this->resolveTokenName($this->resolveUser($request));
        if ($tokenName !== null && $tokenName !== '') {
            $classified = $this->classifyIdentifier($tokenName);
            if ($classified !== null) {
                return [$classified[0], $classified[1], 'token_name'];
            }
        }

        // 5. Fallback User-Agent
        $userAgent = strtolower((string) $request->userAgent());
        if ($userAgent !== '') {
            $classified = $this->classifyIdentifier($userAgent);
            if ($classified !== null) {
                return [$classified[0], $classified[1], 'user_agent'];
            }
            if (str_contains($userAgent, 'dart/')) {
                return [self::CLIENT_UNKNOWN, 'myinu-unknown', 'user_agent'];
            }
        }

        return null;
    }

    /**
     * @return array{0: string, 1: string}|null
     */
    private function classifyIdentifier(string $raw): ?array
    {
        $normalized = str_replace(['_', ' '], '-', strtolower(trim($raw)));

        if (
            str_contains($normalized, 'myinu-staff')
            || str_contains($normalized, 'myin-u-staff')
            || str_contains($normalized, 'mobile-absen')
        ) {
            return [self::CLIENT_STAFF, 'myinu-staff'];
        }

        if (
            str_contains($normalized, 'myinu-student')
            || str_contains($normalized, 'myin-u-student')
            || str_contains($normalized, 'myinu-mahasiswa')
        ) {
            return [self::CLIENT_STUDENT, 'myinu-student'];
        }

        return null;
    }

    private function resolveRequestId(Request $request): string
    {
        $incoming = trim((string) $request->header('X-Request-Id', ''));
        if ($incoming !== '' && strlen($incoming) <= 100 && preg_match('/^[a-zA-Z0-9._-]+$/', $incoming)) {
            return $incoming;
        }

        return (string) Str::uuid();
    }

    private function resolveUser(Request $request): mixed
    {
        try {
            return $request->user('api') ?? $request->user();
        } catch (\Throwable) {
            return null;
        }
    }

    private function resolveTokenName(mixed $user): ?string
    {
        if (! $user) {
            return null;
        }

        try {
            $token = method_exists($user, 'token')
                ? $user->token()
                : (method_exists($user, 'currentAccessToken') ? $user->currentAccessToken() : null);

            if ($token && isset($token->name) && is_string($token->name)) {
                return $token->name;
            }
        } catch (\Throwable) {
            return null;
        }

        return null;
    }

    private function extractException(Request $request, ?Response $response): ?\Throwable
    {
        if ($response !== null && property_exists($response, 'exception') && $response->exception instanceof \Throwable) {
            return $response->exception;
        }

        $reported = $request->attributes->get('mobile_log_exception');
        if ($reported instanceof \Throwable) {
            return $reported;
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function extractResponseMeta(?Response $response, int $status): array
    {
        if ($response === null) {
            return [];
        }

        $data = null;
        if ($response instanceof JsonResponse) {
            $decoded = $response->getData(true);
            if (is_array($decoded)) {
                $data = $decoded;
            }
        } elseif (str_contains(strtolower((string) $response->headers->get('Content-Type')), 'application/json')) {
            $decoded = json_decode((string) $response->getContent(), true);
            if (is_array($decoded)) {
                $data = $decoded;
            }
        }

        if ($data === null) {
            return [];
        }

        $meta = [];
        if (isset($data['status']) && is_scalar($data['status'])) {
            $meta['response_status'] = (string) $data['status'];
        }
        if (isset($data['message']) && is_scalar($data['message'])) {
            $meta['response_message'] = $this->truncate((string) $data['message']);
        }
        if ($status >= 400 && isset($data['errors']) && is_array($data['errors'])) {
            $meta['validation_errors'] = $this->sanitizeArray($data['errors']);
        }

        return $meta;
    }

    /**
     * @return array<string, mixed>
     */
    private function formatException(\Throwable $e, bool $includeTrace): array
    {
        $basePath = base_path().DIRECTORY_SEPARATOR;
        $file = str_starts_with($e->getFile(), $basePath)
            ? substr($e->getFile(), strlen($basePath))
            : $e->getFile();

        $formatted = [
            'class' => $e::class,
            'message' => $this->truncate($e->getMessage()),
            'location' => $file.':'.$e->getLine(),
        ];

        if ($includeTrace) {
            $frames = [];
            foreach (array_slice($e->getTrace(), 0, 8) as $frame) {
                $frameFile = $frame['file'] ?? '[internal]';
                if (str_starts_with($frameFile, $basePath)) {
                    $frameFile = substr($frameFile, strlen($basePath));
                }
                $frames[] = sprintf(
                    '%s:%s %s%s%s()',
                    $frameFile,
                    $frame['line'] ?? '?',
                    $frame['class'] ?? '',
                    $frame['type'] ?? '',
                    $frame['function'] ?? ''
                );
            }
            $formatted['trace'] = $frames;
        }

        return $formatted;
    }

    /**
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    private function sanitizeArray(array $data, int $depth = 0): array
    {
        if ($depth >= self::MAX_DEPTH) {
            return ['_truncated' => 'max_depth'];
        }

        $sanitized = [];
        $count = 0;

        foreach ($data as $key => $value) {
            if ($count >= self::MAX_ARRAY_ITEMS) {
                $sanitized['_truncated'] = 'max_items';
                break;
            }
            $count++;

            $keyStr = (string) $key;
            if ($this->isSensitiveKey($keyStr)) {
                $sanitized[$key] = '[REDACTED]';
                continue;
            }

            if (is_array($value)) {
                $sanitized[$key] = $this->sanitizeArray($value, $depth + 1);
            } elseif (is_string($value)) {
                $sanitized[$key] = $this->truncate($value);
            } elseif ($value instanceof UploadedFile) {
                $sanitized[$key] = $this->describeFile($value);
            } elseif (is_scalar($value) || $value === null) {
                $sanitized[$key] = $value;
            } else {
                $sanitized[$key] = '['.get_debug_type($value).']';
            }
        }

        return $sanitized;
    }

    /**
     * @param  array<mixed>  $files
     * @return array<mixed>
     */
    private function extractFileMeta(array $files): array
    {
        $meta = [];
        foreach ($files as $key => $file) {
            if ($file instanceof UploadedFile) {
                $meta[$key] = $this->describeFile($file);
            } elseif (is_array($file)) {
                $meta[$key] = $this->extractFileMeta($file);
            }
        }

        return $meta;
    }

    /**
     * @return array<string, mixed>
     */
    private function describeFile(UploadedFile $file): array
    {
        return [
            'original_name' => $this->truncate($file->getClientOriginalName()),
            'mime' => $file->getClientMimeType(),
            'size_bytes' => $file->isValid() ? $file->getSize() : null,
        ];
    }

    private function isSensitiveKey(string $key): bool
    {
        $lower = strtolower($key);
        foreach (self::SENSITIVE_KEY_FRAGMENTS as $fragment) {
            if (str_contains($lower, $fragment)) {
                return true;
            }
        }

        return false;
    }

    private function truncate(string $value): string
    {
        if (mb_strlen($value) <= self::MAX_STRING_LENGTH) {
            return $value;
        }

        return mb_substr($value, 0, self::MAX_STRING_LENGTH).'...[truncated]';
    }

    private function elapsedMs(int $startedAt): float
    {
        return max(0.0, (hrtime(true) - $startedAt) / 1_000_000);
    }
}
