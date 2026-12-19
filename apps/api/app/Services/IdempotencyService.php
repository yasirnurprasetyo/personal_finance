<?php

namespace App\Services;

use App\Models\IdempotencyKey;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class IdempotencyService
{
    /**
     * Jalankan mutasi secara idempoten dengan penguncian baris per
     * (workspace_id, user_id, endpoint, idempotency_key).
     *
     * @param  array<string, mixed>  $requestFingerprint
     * @param  callable(): array{
     *     status: int,
     *     payload: array<string, mixed>,
     *     resource_type?: string,
     *     resource_id?: string
     * }  $callback
     * @return array{status: int, payload: array<string, mixed>, replayed: bool}
     */
    public function execute(
        string $workspaceId,
        string $userId,
        string $endpoint,
        ?string $idempotencyKey,
        array $requestFingerprint,
        callable $callback,
    ): array {
        if ($idempotencyKey === null) {
            $result = DB::transaction($callback);

            return [
                'status' => $result['status'],
                'payload' => $result['payload'],
                'replayed' => false,
            ];
        }

        $requestHash = $this->hashRequest($requestFingerprint);

        return DB::transaction(function () use (
            $workspaceId,
            $userId,
            $endpoint,
            $idempotencyKey,
            $requestHash,
            $callback,
        ): array {
            $record = $this->acquireLockedRecord(
                $workspaceId,
                $userId,
                $endpoint,
                $idempotencyKey,
                $requestHash,
            );

            if ($record->response_status !== null) {
                if (! hash_equals($record->request_hash, $requestHash)) {
                    throw new ConflictHttpException(
                        'Idempotency-Key telah digunakan untuk permintaan dengan payload yang berbeda.',
                    );
                }

                return [
                    'status' => $record->response_status,
                    'payload' => $record->response_payload ?? [],
                    'replayed' => true,
                ];
            }

            $result = $callback();

            $record->request_hash = $requestHash;
            $record->resource_type = $result['resource_type'] ?? null;
            $record->resource_id = $result['resource_id'] ?? null;
            $record->response_status = $result['status'];
            $record->response_payload = $result['payload'];
            $record->save();

            return [
                'status' => $result['status'],
                'payload' => $result['payload'],
                'replayed' => false,
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function hashRequest(array $data): string
    {
        $normalized = $this->sortRecursive($data);

        return hash('sha256', (string) json_encode($normalized, JSON_THROW_ON_ERROR));
    }

    /**
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    private function sortRecursive(array $data): array
    {
        if (! array_is_list($data)) {
            ksort($data);
        }

        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = $this->sortRecursive($value);
            }
        }

        return $data;
    }

    private function acquireLockedRecord(
        string $workspaceId,
        string $userId,
        string $endpoint,
        string $idempotencyKey,
        string $requestHash,
    ): IdempotencyKey {
        $existing = IdempotencyKey::query()
            ->where('workspace_id', $workspaceId)
            ->where('user_id', $userId)
            ->where('endpoint', $endpoint)
            ->where('idempotency_key', $idempotencyKey)
            ->lockForUpdate()
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $now = now();
        DB::table('idempotency_keys')->insertOrIgnore([
            'id' => (string) Str::uuid(),
            'workspace_id' => $workspaceId,
            'user_id' => $userId,
            'endpoint' => $endpoint,
            'idempotency_key' => $idempotencyKey,
            'request_hash' => $requestHash,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        /** @var IdempotencyKey $locked */
        $locked = IdempotencyKey::query()
            ->where('workspace_id', $workspaceId)
            ->where('user_id', $userId)
            ->where('endpoint', $endpoint)
            ->where('idempotency_key', $idempotencyKey)
            ->lockForUpdate()
            ->firstOrFail();

        return $locked;
    }
}
