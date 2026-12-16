<?php

namespace App\Http\Requests\Concerns;

trait NormalizesInput
{
    protected function normalizeTrimmedString(string $key): void
    {
        if (! $this->has($key) || $this->input($key) === null) {
            return;
        }

        $this->merge([
            $key => trim((string) $this->input($key)),
        ]);
    }

    protected function normalizeNullableString(string $key): void
    {
        if (! $this->has($key)) {
            return;
        }

        $value = $this->input($key);
        if ($value === null) {
            return;
        }

        $trimmed = trim((string) $value);
        $this->merge([
            $key => $trimmed === '' ? null : $trimmed,
        ]);
    }

    protected function normalizeUpperEnum(string $key): void
    {
        if (! $this->has($key)) {
            return;
        }

        $value = $this->input($key);
        if ($value === null) {
            return;
        }

        $trimmed = strtoupper(trim((string) $value));
        $this->merge([
            $key => $trimmed === '' ? null : $trimmed,
        ]);
    }

    protected function normalizeBooleanInput(string $key): void
    {
        if (! $this->has($key)) {
            return;
        }

        $value = $this->input($key);
        if ($value === null || $value === '') {
            $this->merge([$key => null]);

            return;
        }

        if (is_bool($value)) {
            return;
        }

        $parsed = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($parsed !== null) {
            $this->merge([$key => $parsed]);
        }
    }
}
