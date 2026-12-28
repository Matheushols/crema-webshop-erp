<?php

declare(strict_types=1);

namespace Crema\Erp\OData;

final readonly class EntitySet
{
    /**
     * @param  array<string, array{string, FieldType}>  $fields  OData name => SQL expression and type
     * @param  non-empty-list<string>  $keys
     * @param  array<string, array{string, list<string>}>  $navigation  name => child entity set and shared key fields
     */
    public function __construct(
        public string $name,
        public string $from,
        public array $fields,
        public array $keys,
        public array $navigation = [],
    ) {}
}
