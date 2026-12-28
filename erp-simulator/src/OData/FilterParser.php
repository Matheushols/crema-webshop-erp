<?php

declare(strict_types=1);

namespace Crema\Erp\OData;

/** Accepts eq, ge, le and "and". Anything else is refused: never answer with more than was asked for. */
final class FilterParser
{
    private const array OPERATORS = ['eq' => '=', 'ge' => '>=', 'le' => '<='];

    /** @return array{string, list<string>} SQL condition and its parameters */
    public static function parse(string $filter, EntitySet $set): array
    {
        $conditions = [];
        $values = [];
        $rest = trim($filter);

        while (true) {
            $matched = preg_match(
                "/^([A-Za-z_]+)\s+([a-z]+)\s+(?:datetime'(\d{4}-\d{2}-\d{2})(?:T[\d:.]+)?'|'((?:[^']|'')*)')/",
                $rest, $part, PREG_UNMATCHED_AS_NULL,
            );

            if ($matched !== 1) {
                throw ODataError::malformed("Unsupported \$filter near: {$rest}");
            }

            [$text, $field, $operator, $date, $string] = $part;
            $sql = self::OPERATORS[(string) $operator]
                ?? throw ODataError::malformed("Unsupported \$filter operator: {$operator}");
            [$column, $type] = $set->fields[(string) $field]
                ?? throw ODataError::malformed("Unknown field in \$filter: {$field}");

            if (! $type->filterable() || ($type === FieldType::Date) !== ($date !== null)) {
                throw ODataError::malformed("Field {$field} cannot be filtered like this.");
            }

            $conditions[] = "{$column} {$sql} ?";
            $values[] = $date ?? str_replace("''", "'", (string) $string);
            $rest = substr($rest, strlen((string) $text));

            if (trim($rest) === '') {
                return [implode(' AND ', $conditions), $values];
            }
            if (preg_match('/^\s+and\s+/', $rest, $and) !== 1) {
                throw ODataError::malformed('Unsupported $filter near: '.trim($rest));
            }
            $rest = substr($rest, strlen($and[0]));
        }
    }
}
