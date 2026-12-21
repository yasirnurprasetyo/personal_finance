<?php

namespace App\Support;

class AuditMetadataSanitizer
{
    /** @var array<int, string> */
    private const FORBIDDEN_KEYS = [
        'password',
        'token',
        'secret',
        'cookie',
        'authorization',
        'pin',
        'cvv',
        'card_number',
    ];

    /**
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>
     */
    public static function sanitize(array $metadata): array
    {
        $cleaned = [];

        foreach ($metadata as $key => $value) {
            if (in_array(strtolower((string) $key), self::FORBIDDEN_KEYS, true)) {
                continue;
            }

            if (is_array($value)) {
                $cleaned[$key] = self::sanitize($value);
            } else {
                $cleaned[$key] = $value;
            }
        }

        return $cleaned;
    }
}
