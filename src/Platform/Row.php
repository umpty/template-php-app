<?php

declare(strict_types=1);

namespace Umpty\TemplatePhpApp\Platform;

use UnexpectedValueException;

/**
 * One row of a result, read column by column with the type the schema promises.
 */
final readonly class Row
{
    /**
     * @param array<array-key, mixed> $columns
     */
    public function __construct(private array $columns) {}

    public function text(string $column): string
    {
        $value = $this->columns[$column] ?? null;
        if (!is_string($value)) {
            throw new UnexpectedValueException("Column {$column} is not text");
        }

        return $value;
    }

    public function number(string $column): int
    {
        $value = $this->columns[$column] ?? null;
        if (!is_int($value)) {
            throw new UnexpectedValueException("Column {$column} is not a number");
        }

        return $value;
    }

    public function has(string $column): bool
    {
        return isset($this->columns[$column]);
    }
}
