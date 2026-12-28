<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;

/**
 * Access layer for the declarative module registry (see module_registry.php).
 *
 * The registry holds closures, so it is kept in a plain PHP file that is
 * loaded at runtime — never registered in config — to keep config:cache safe.
 */
class Modules
{
    /** @var array<string, array>|null */
    protected static ?array $definitions = null;

    /**
     * @return array<string, array>
     */
    public static function all(): array
    {
        if (static::$definitions === null) {
            static::$definitions = require __DIR__.'/module_registry.php';
        }

        return static::$definitions;
    }

    public static function get(string $key): ?array
    {
        return static::all()[$key] ?? null;
    }

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_keys(static::all());
    }

    /**
     * Resolve the raw (unformatted) value of a registry column for a row.
     */
    public static function raw(array $column, Model $row): mixed
    {
        if (isset($column['value'])) {
            return ($column['value'])($row);
        }

        return data_get($row, $column['field'] ?? '');
    }

    /**
     * Resolve a human-readable reference for a registry row (menu titles, CSV, headings).
     */
    public static function reference(array $column, Model $row): string
    {
        $raw = static::raw($column, $row);
        if (is_array($raw) && isset($raw['name'])) {
            return (string) $raw['name'];
        }

        return is_scalar($raw) && (string) $raw !== '' ? (string) $raw : '#'.$row->getKey();
    }

    /**
     * Resolve and format one column value for a registry row.
     */
    public static function value(array $column, Model $row): string
    {
        return static::format(static::raw($column, $row), $column);
    }

    /**
     * Render a raw value according to the column's declared type.
     */
    protected static function format(mixed $value, array $column): string
    {
        $type = $column['type'] ?? 'text';

        if ($value === null || $value === '') {
            return '—';
        }

        if ($type === 'avatar' && is_array($value)) {
            return (string) ($value['name'] ?? '');
        }

        return match ($type) {
            'money' => money($value),
            'money_full' => money($value),
            'number' => is_numeric($value) ? number_format((float) $value) : (string) $value,
            'pct' => pct($value, (int) ($column['decimals'] ?? 1)),
            'date' => $value instanceof \DateTimeInterface ? $value->format('d M Y') : (string) $value,
            'datetime' => $value instanceof \DateTimeInterface ? $value->format('d M Y H:i') : (string) $value,
            'title' => ucfirst(str_replace('_', ' ', (string) $value)),
            'bool' => $value ? 'Yes' : 'No',
            default => (string) $value,
        };
    }
}
