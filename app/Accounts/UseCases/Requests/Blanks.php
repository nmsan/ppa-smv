<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Requests;

/** Forms send empty strings for fields left blank; the requests want null. */
final class Blanks
{
    /**
     * @param  array<string, mixed>  $properties
     * @param  list<string>  $fields
     * @return array<string, mixed>
     */
    public static function toNull(array $properties, array $fields): array
    {
        foreach ($fields as $field) {
            if (array_key_exists($field, $properties) && is_string($properties[$field]) && trim($properties[$field]) === '') {
                $properties[$field] = null;
            }
        }
        if (isset($properties['lines']) && is_array($properties['lines'])) {
            $properties['lines'] = array_values(array_filter($properties['lines'], fn ($line) => is_array($line)));
        }

        return $properties;
    }
}
