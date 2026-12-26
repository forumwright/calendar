<?php

namespace Forumwright\Calendar;

use Forumwright\Calendar\Dates\Day;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * A date column as a day's number.
 *
 * @implements CastsAttributes<int, int>
 */
final class AsDay implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?int
    {
        return $value === null ? null : Day::of((string) $value);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : Day::text((int) $value);
    }
}
