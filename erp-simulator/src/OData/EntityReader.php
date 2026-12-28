<?php

declare(strict_types=1);

namespace Crema\Erp\OData;

use Crema\Erp\Persistence\Database;

final readonly class EntityReader
{
    private const array OPTIONS = ['$filter', '$select', '$expand', '$top', '$skip', '$inlinecount', '$format'];

    private const int PAGE_LIMIT = 1000;

    public function __construct(private Database $db) {}

    /**
     * @param  array<mixed>  $query
     * @return array<string, mixed>
     */
    public function collection(EntitySet $set, array $query): array
    {
        $this->refuseUnknownOptions($query);
        [$where, $values] = isset($query['$filter'])
            ? FilterParser::parse($this->text($query, '$filter'), $set)
            : ['1 = 1', []];
        $top = $this->number($query, '$top', self::PAGE_LIMIT);
        $skip = $this->number($query, '$skip', 0);

        $rows = $this->db->all(
            sprintf('SELECT %s FROM %s WHERE %s ORDER BY %s LIMIT %d OFFSET %d',
                $this->columns($set), $set->from, $where, $this->order($set), min($top, self::PAGE_LIMIT), $skip),
            $values,
        );
        $result = ['results' => array_map(fn (array $row): array => $this->shape($set, $row, $query), $rows)];

        return match ($query['$inlinecount'] ?? 'none') {
            'none' => $result,
            'allpages' => [
                '__count' => (string) $this->db->value("SELECT COUNT(*) FROM {$set->from} WHERE {$where}", $values),
                ...$result,
            ],
            default => throw ODataError::malformed('$inlinecount accepts allpages or none.'),
        };
    }

    /**
     * @param  array<string, string>  $key
     * @param  array<mixed>  $query
     * @return array<string, mixed>
     */
    public function single(EntitySet $set, array $key, array $query = []): array
    {
        $this->refuseUnknownOptions($query, ['$select', '$expand', '$format']);
        $row = $this->rows($set, $key)[0]
            ?? throw ODataError::notFound("{$set->name} ".implode('/', $key).' does not exist.');

        return $this->shape($set, $row, $query);
    }

    /**
     * @param  array<string, string>  $match
     * @return list<array<string, string|null>>
     */
    private function rows(EntitySet $set, array $match): array
    {
        $where = implode(' AND ', array_map(static fn (string $field): string => $set->fields[$field][0].' = ?', array_keys($match)));

        return $this->db->all(
            "SELECT {$this->columns($set)} FROM {$set->from} WHERE {$where} ORDER BY {$this->order($set)}",
            array_values($match),
        );
    }

    private function columns(EntitySet $set): string
    {
        return implode(', ', array_map(
            static fn (string $name, array $field): string => "{$field[0]} AS \"{$name}\"",
            array_keys($set->fields), $set->fields,
        ));
    }

    /** Numbers are text: shorter first, then alphabetical, sorts them as numbers. */
    private function order(EntitySet $set): string
    {
        return implode(', ', array_map(
            static fn (string $key): string => "LENGTH({$set->fields[$key][0]}), {$set->fields[$key][0]}", $set->keys,
        ));
    }

    /**
     * @param  array<string, string|null>  $row
     * @param  array<mixed>  $query
     * @return array<string, mixed>
     */
    private function shape(EntitySet $set, array $row, array $query): array
    {
        $entity = [];
        foreach ($set->fields as $name => [, $type]) {
            $entity[$name] = $type->format($row[$name] ?? null);
        }

        $expand = $this->names($query, '$expand');
        foreach ($expand as $name) {
            [$child, $shared] = $set->navigation[$name] ?? throw ODataError::malformed("Unknown \$expand: {$name}");
            $childSet = Catalogue::entity($child);
            $match = [];
            foreach ($shared as $field) {
                $match[$field] = (string) $row[$field];
            }
            $entity[$name] = ['results' => array_map(
                fn (array $item): array => $this->shape($childSet, $item, []), $this->rows($childSet, $match),
            )];
        }

        $select = $this->names($query, '$select');
        if ($select === []) {
            return $entity;
        }
        if (($unknown = array_diff($select, array_keys($entity))) !== []) {
            throw ODataError::malformed('Unknown field in $select: '.implode(', ', $unknown));
        }

        return array_intersect_key($entity, array_flip([...$select, ...$expand]));
    }

    /**
     * @param  array<mixed>  $query
     * @param  list<string>  $allowed
     */
    private function refuseUnknownOptions(array $query, array $allowed = self::OPTIONS): void
    {
        foreach (array_keys($query) as $option) {
            if (! in_array($option, $allowed, true)) {
                throw ODataError::malformed("Unsupported query option: {$option}");
            }
        }
        if (isset($query['$format']) && $query['$format'] !== 'json') {
            throw ODataError::malformed('Only $format=json is supported.');
        }
    }

    /** @param array<mixed> $query */
    private function text(array $query, string $option): string
    {
        $value = $query[$option] ?? '';

        return is_string($value) ? $value : throw ODataError::malformed("{$option} must be text.");
    }

    /** @param array<mixed> $query */
    private function number(array $query, string $option, int $default): int
    {
        $value = $this->text($query, $option);

        return match (true) {
            $value === '' && ! isset($query[$option]) => $default,
            preg_match('/^\d{1,6}$/', $value) === 1 => (int) $value,
            default => throw ODataError::malformed("{$option} must be a whole number."),
        };
    }

    /**
     * @param  array<mixed>  $query
     * @return list<string>
     */
    private function names(array $query, string $option): array
    {
        $value = $this->text($query, $option);

        return $value === '' ? [] : array_map(trim(...), explode(',', $value));
    }
}
