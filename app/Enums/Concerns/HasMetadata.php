<?php

namespace App\Enums\Concerns;

/**
 * @mixin \BackedEnum
 *
 * @property-read string|int $value
 *
 * @method static static[] cases()
 */
trait HasMetadata
{
    abstract public function label(): string;

    abstract public function severity(): string;

    public static function values(): array
    {
        return array_column(static::cases(), 'value');
    }

    public static function toMetadata(): array
    {
        return array_map(fn (self $case) => [
            'value' => $case->value,
            'label' => $case->label(),
            'severity' => $case->severity(),
            'color' => method_exists($case, 'color') ? $case->color() : null,
        ], static::cases());
    }
}

