<?php

namespace App\Domain\Analytics\Reports\Support;

/** One column of a report table: its key in each row, its type and its label. */
final readonly class Column
{
    /**
     * @param  string|null  $label  a fixed label; null reads reports.columns.{key}
     */
    public function __construct(
        public string $key,
        public ColumnType $type = ColumnType::Text,
        public ?string $label = null,
    ) {}

    public static function text(string $key, ?string $label = null): self
    {
        return new self($key, ColumnType::Text, $label);
    }

    public static function int(string $key, ?string $label = null): self
    {
        return new self($key, ColumnType::Integer, $label);
    }

    public static function money(string $key, ?string $label = null): self
    {
        return new self($key, ColumnType::Money, $label);
    }

    public static function percent(string $key, ?string $label = null): self
    {
        return new self($key, ColumnType::Percent, $label);
    }

    public static function minutes(string $key, ?string $label = null): self
    {
        return new self($key, ColumnType::Minutes, $label);
    }

    public static function decimal(string $key, ?string $label = null): self
    {
        return new self($key, ColumnType::Decimal, $label);
    }

    public function label(?string $locale = null): string
    {
        return $this->label ?? __('reports.columns.'.$this->key, [], $locale);
    }
}
