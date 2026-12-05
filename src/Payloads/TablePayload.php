<?php

namespace LaraDumps\LaraDumpsCore\Payloads;

use LaraDumps\LaraDumpsCore\Actions\WireEncoder;

/**
 * Contract v5 `table`: {name, columns, rows}. With columns it is a grid (one cell per column);
 * without, each row is a [key, value] pair. Cells are raw scalars or DumpTrees.
 */
class TablePayload extends Payload
{
    /** @var list<string> */
    private array $columns = [];

    /** @var list<list<mixed>> */
    private array $rows = [];

    public function __construct(iterable|object $data = [], private string $name = '')
    {
        $this->name = $this->name === '' ? 'Table' : $this->name;

        if (is_object($data) && method_exists($data, 'toArray')) {
            $data = $data->toArray();
        }

        $records = [];

        foreach (is_iterable($data) ? $data : (array) $data as $row) {
            $normalized = $this->normalizeRow($row);
            $records[]  = $normalized;
            $this->collectColumns($normalized);
        }

        foreach ($records as $row) {
            $this->rows[] = array_map(fn (string $column): mixed => self::cell($row[$column] ?? null), $this->columns);
        }
    }

    /** @return array<array-key, mixed> */
    private function normalizeRow(mixed $row): array
    {
        if (is_object($row)) {
            return (array) $row;
        }

        return is_array($row) ? $row : ['value' => $row];
    }

    /** @param array<array-key, mixed> $row */
    private function collectColumns(array $row): void
    {
        foreach (array_keys($row) as $key) {
            $col = (string) $key;

            if (!in_array($col, $this->columns, true)) {
                $this->columns[] = $col;
            }
        }
    }

    /** Key/value table: one [key, value] row per entry. */
    public static function pairs(array $values, string $name = 'Table'): self
    {
        $table = new self([], $name);

        foreach ($values as $key => $value) {
            $table->rows[] = [(string) $key, self::cell($value)];
        }

        return $table;
    }

    private static function cell(mixed $value): mixed
    {
        return WireEncoder::encode($value)[0];
    }

    public function type(): string
    {
        return 'table';
    }

    public function content(): array
    {
        return ['name' => $this->name, 'columns' => $this->columns, 'rows' => $this->rows];
    }

    public function label(): ?string
    {
        return $this->name;
    }
}
