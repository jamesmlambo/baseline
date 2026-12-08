<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\ApiIdempotencyKey;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

/**
 * MP-05: safe retries for the staff apps. A POST, PATCH or DELETE sent with an `Idempotency-Key` header (a UUID the
 * app makes once per action, also when the action was queued offline) is done once. Sending it again returns the
 * first answer with `Idempotent-Replayed: true`; the same key for a different request is refused; a retry while
 * the first is still running gets 409 `in_progress`. Only successful answers are kept (48 hours), so a refused or
 * failed request can be corrected and sent again with the same key. Without the header nothing changes.
 */
class IdempotentRequests
{
    public const HEADER = 'Idempotency-Key';

    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->header(self::HEADER);

        if ($key === null || $request->user() === null || ! in_array($request->method(), ['POST', 'PATCH', 'PUT', 'DELETE'], true)) {
            return $next($request);
        }

        if (preg_match('/^[A-Za-z0-9_-]{8,100}$/', $key) !== 1) {
            return $this->refuse('invalid_idempotency_key', 'The Idempotency-Key must be 8 to 100 letters, digits, - or _ (a UUID is best).', 422);
        }

        $hash = $this->fingerprint($request);
        $existing = $this->find($request, $key);

        if ($existing === null) {
            try {
                $existing = ApiIdempotencyKey::query()->create([
                    'user_id' => $request->user()->getAuthIdentifier(),
                    'key' => $key,
                    'method' => $request->method(),
                    'path' => mb_substr($request->path(), 0, 255),
                    'request_hash' => $hash,
                ]);
            } catch (UniqueConstraintViolationException) {
                return $this->answerFor($this->find($request, $key), $hash) ?? $this->inProgress();
            }

            return $this->run($request, $next, $existing);
        }

        return $this->answerFor($existing, $hash) ?? $this->inProgress();
    }

    /** A reserved key with no answer after this long belongs to a request that was cut off. */
    public const ABANDONED_AFTER_MINUTES = 5;

    private function run(Request $request, Closure $next, ApiIdempotencyKey $record): Response
    {
        $response = $next($request);

        if ($response->isSuccessful()) {
            $record->forceFill(['status_code' => $response->getStatusCode(), 'response_body' => (string) $response->getContent()])->save();
        } else {
            $record->delete();
        }

        return $response;
    }

    /**
     * The stored answer, a refusal for a different request with the same key, or null while the first is running.
     */
    private function answerFor(?ApiIdempotencyKey $record, string $hash): ?Response
    {
        if ($record === null) {
            return null;
        }

        if (! hash_equals($record->request_hash, $hash)) {
            return $this->refuse('idempotency_key_reused', 'This Idempotency-Key was already used for a different request.', 422);
        }

        if ($record->status_code === null) {
            // No request runs this long: the first attempt was cut off (a crash or a restart) and nobody can say
            // whether it was saved. It is neither replayed nor run again: the person is told to check first.
            return $record->created_at !== null && $record->created_at->lt(now()->subMinutes(self::ABANDONED_AFTER_MINUTES))
                ? $this->refuse('outcome_unknown', 'We could not confirm whether this was saved. Please check before doing it again.', 409)
                : null;
        }

        return new Response((string) $record->response_body, $record->status_code, [
            'Content-Type' => 'application/json',
            'Idempotent-Replayed' => 'true',
        ]);
    }

    private function find(Request $request, string $key): ?ApiIdempotencyKey
    {
        return ApiIdempotencyKey::query()->where('user_id', $request->user()->getAuthIdentifier())->where('key', $key)->first();
    }

    /**
     * Method, path, fields and uploaded files' contents: the same action sent again matches, anything else does not.
     */
    private function fingerprint(Request $request): string
    {
        $files = [];

        foreach ($request->allFiles() as $field => $upload) {
            foreach (is_array($upload) ? $upload : [$upload] as $index => $file) {
                if ($file instanceof UploadedFile) {
                    $files["{$field}.{$index}"] = hash_file('sha256', $file->getRealPath());
                }
            }
        }

        $fields = $request->except(array_keys($request->allFiles()));
        ksort($fields);

        return hash('sha256', (string) json_encode([$request->method(), $request->path(), $fields, $files]));
    }

    private function inProgress(): JsonResponse
    {
        return $this->refuse('in_progress', 'This request is still being handled. Try again in a moment.', 409);
    }

    private function refuse(string $error, string $message, int $status): JsonResponse
    {
        return new JsonResponse(['error' => $error, 'message' => $message], $status);
    }
}
