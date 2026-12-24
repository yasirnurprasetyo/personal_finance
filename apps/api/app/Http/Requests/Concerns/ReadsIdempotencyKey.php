<?php

namespace App\Http\Requests\Concerns;

trait ReadsIdempotencyKey
{
    protected function prepareIdempotencyKey(): void
    {
        if ($this->headers->has('Idempotency-Key')) {
            $this->merge([
                'idempotency_key' => trim((string) $this->header('Idempotency-Key')),
            ]);
        }
    }

    public function idempotencyKey(): ?string
    {
        $val = $this->header('Idempotency-Key');

        return is_string($val) && trim($val) !== '' ? trim($val) : null;
    }
}
