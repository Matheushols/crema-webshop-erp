<?php

declare(strict_types=1);

namespace Crema\Erp\OData;

use Psr\Http\Message\ServerRequestInterface;

/** Reads a JSON body strictly. An unknown field is an error, not a surprise for later. */
final readonly class Payload
{
    /** @param array<mixed> $data */
    private function __construct(private array $data) {}

    public static function from(ServerRequestInterface $request): self
    {
        $data = json_decode((string) $request->getBody(), true);

        if (! is_array($data)) {
            throw ODataError::malformed('The body must be a JSON object.');
        }

        return new self(isset($data['d']) && is_array($data['d']) ? $data['d'] : $data);
    }

    /** @param list<string> $fields */
    public function allow(array $fields): self
    {
        if (($unknown = array_diff(array_keys($this->data), $fields)) !== []) {
            throw ODataError::malformed('Unknown field: '.implode(', ', $unknown));
        }

        return $this;
    }

    public function text(string $field, ?string $default = null): string
    {
        $value = $this->data[$field] ?? $default;

        return match (true) {
            is_string($value) => $value,
            $value === null => throw ODataError::malformed("{$field} is required."),
            default => throw ODataError::malformed("{$field} must be a string."),
        };
    }

    public function expect(string $field, string $only): self
    {
        if ($this->text($field, $only) !== $only) {
            throw ODataError::malformed("{$field} accepts only {$only} in this simulator.");
        }

        return $this;
    }

    /** @return list<self> a deep insert, with or without the "results" wrapper */
    public function children(string $field): array
    {
        $items = $this->data[$field] ?? null;
        $items = is_array($items) && isset($items['results']) ? $items['results'] : $items;

        if (! is_array($items) || ! array_is_list($items) || $items === []) {
            throw ODataError::malformed("{$field} must be a list with at least one item.");
        }

        return array_map(static fn (mixed $item): self => is_array($item)
            ? new self($item)
            : throw ODataError::malformed("Each {$field} must be an object."), $items);
    }
}
