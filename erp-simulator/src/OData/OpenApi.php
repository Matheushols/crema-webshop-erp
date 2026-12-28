<?php

declare(strict_types=1);

namespace Crema\Erp\OData;

/** Describes the API for Swagger UI. Reads come from the Catalogue, so they cannot drift from what is served. */
final class OpenApi
{
    private const array WRITES = [
        '/API_SALES_ORDER_SRV/A_SalesOrder' => ['post', 'Create a sales order with its items', 'A_SalesOrder', [], [
            'SalesOrderType' => 'OR', 'SalesOrganization' => 'CR01', 'DistributionChannel' => '10', 'OrganizationDivision' => '00',
            'SoldToParty' => '10100001', 'PurchaseOrderByCustomer' => 'SWAGGER-0001', 'TransactionCurrency' => 'EUR',
            'to_Item' => [
                ['Material' => 'ESP-HOUSE-250', 'RequestedQuantity' => '2', 'RequestedQuantityUnit' => 'EA', 'NetPriceAmount' => '9.50'],
                ['Material' => 'FIL-ETHIO-1000', 'RequestedQuantity' => '1', 'RequestedQuantityUnit' => 'EA', 'NetPriceAmount' => '24.00'],
            ],
        ]],
        "/API_SALES_ORDER_SRV/A_SalesOrderItem(SalesOrder='{SalesOrder}',SalesOrderItem='{SalesOrderItem}')" => [
            'patch', 'Reject an order item', null, [], ['SalesDocumentRjcnReason' => '61'],
        ],
        '/API_OUTBOUND_DELIVERY_SRV/A_OutbDeliveryHeader' => ['post', 'Create a delivery for an order', 'A_OutbDeliveryHeader', [], [
            'to_DeliveryDocumentItem' => [['ReferenceSDDocument' => '50412']],
        ]],
        '/API_OUTBOUND_DELIVERY_SRV/PostGoodsIssue' => [
            'post', 'Post the goods issue, which also bills the delivery', 'A_OutbDeliveryHeader', ['DeliveryDocument' => "'80000000'"], null,
        ],
        '/API_MATERIAL_DOCUMENT_SRV/A_MaterialDocumentHeader' => ['post', 'Post a goods movement', 'A_MaterialDocumentHeader', [], [
            'MaterialDocumentHeaderText' => 'Test receipt from Swagger',
            'to_MaterialDocumentItem' => [[
                'Material' => 'ESP-HOUSE-250', 'Plant' => 'RO01', 'Batch' => 'SWAGGER01', 'GoodsMovementType' => '101', 'QuantityInEntryUnit' => '10',
            ]],
        ]],
        '/API_MATERIAL_DOCUMENT_SRV/Cancel' => ['post', 'Reverse a material document', 'A_MaterialDocumentHeader', [
            'MaterialDocument' => "'4900000000'", 'MaterialDocumentYear' => null,
        ], null],
    ];

    /** @return array<string, mixed> */
    public static function document(): array
    {
        $paths = [];
        $schemas = ['Error' => self::object(['error' => self::object([
            'code' => ['type' => 'string', 'example' => 'CREMA/001'],
            'message' => self::object(['lang' => ['type' => 'string'], 'value' => ['type' => 'string']]),
        ])])];

        foreach (Catalogue::services() as $service) {
            foreach (Catalogue::entitySets($service) as $name) {
                $set = Catalogue::entity($name);
                $schemas[$name] = self::schema($set);
                $paths["/{$service}/{$name}"]['get'] = self::operation($service, "List {$name}", self::listOptions($set), [
                    '200' => self::answer('The matching entities', self::object([
                        'results' => ['type' => 'array', 'items' => self::reference($name)],
                    ])),
                ]);
                $paths["/{$service}/{$name}".self::keyTemplate($set)]['get'] = self::operation(
                    $service, "Read one {$name}", [...self::keys($set), ...self::shapeOptions($set)],
                    ['200' => self::answer('The entity', self::reference($name))],
                );
            }
        }

        foreach (self::WRITES as $path => [$method, $summary, $entity, $arguments, $body]) {
            $service = explode('/', $path)[1];
            $parameters = $entity === null ? self::keys(Catalogue::entity('A_SalesOrderItem')) : [];

            foreach ($arguments as $argument => $example) {
                $parameters[] = self::query($argument, 'In single quotes.', $example ?? "'".gmdate('Y')."'", required: true);
            }
            $parameters[] = [
                'name' => 'x-csrf-token', 'in' => 'header', 'schema' => ['type' => 'string'],
                'description' => 'Leave it empty: this page fetches a token for you. Type any other value to see the 403.',
            ];

            $status = match (true) {
                $entity === null => '204',
                str_ends_with($path, '/PostGoodsIssue') => '200',
                default => '201',
            };
            $paths[$path][$method] = self::operation($service, $summary, $parameters, [
                $status => $entity === null ? ['description' => 'Done'] : self::answer('The document', self::reference($entity)),
                '403' => self::error('Missing or expired CSRF token'),
            ]) + ($body === null ? [] : ['requestBody' => [
                'required' => true, 'content' => ['application/json' => ['schema' => ['type' => 'object'], 'example' => $body]],
            ]]);
        }

        return [
            'openapi' => '3.0.3',
            'info' => [
                'title' => 'Crema ERP Simulator (simulated, not a real SAP system)',
                'version' => '1.0.0',
                'description' => 'Press **Authorize** first, with `ERP_API_USER` and `ERP_API_PASSWORD` from the `.env` file. '
                    .'Requests are real: they change the data of this simulator, which the webshop also uses.',
            ],
            'servers' => [['url' => '/sap/opu/odata/sap']],
            'security' => [['basic' => []]],
            'paths' => $paths,
            'components' => [
                'securitySchemes' => ['basic' => ['type' => 'http', 'scheme' => 'basic']],
                'schemas' => $schemas,
            ],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $parameters
     * @param  array<array-key, mixed>  $responses
     * @return array<string, mixed>
     */
    private static function operation(string $service, string $summary, array $parameters, array $responses): array
    {
        return [
            'tags' => [$service], 'summary' => $summary, 'parameters' => $parameters,
            'responses' => $responses + [
                '400' => self::error('Refused by a rule, or malformed'),
                '401' => self::error('Wrong credentials'),
                '404' => self::error('Not found'),
                '503' => self::error('A failure mode is active'),
            ],
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function listOptions(EntitySet $set): array
    {
        $field = $set->keys[0];

        return [
            self::query('$filter', "Accepts eq, ge, le and \"and\". Example: `{$field} eq 'value'`"),
            self::query('$top', 'At most 1000.', '20'),
            self::query('$skip', 'How many to jump over.'),
            self::query('$inlinecount', 'Adds the total as __count.', values: ['allpages', 'none']),
            ...self::shapeOptions($set),
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function shapeOptions(EntitySet $set): array
    {
        return [
            self::query('$select', 'Field names, separated by commas.'),
            ...($set->navigation === [] ? [] : [
                self::query('$expand', 'Brings the items too.', values: array_keys($set->navigation)),
            ]),
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function keys(EntitySet $set): array
    {
        return array_map(static fn (string $key): array => [
            'name' => $key, 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string'],
        ], $set->keys);
    }

    private static function keyTemplate(EntitySet $set): string
    {
        return '('.(count($set->keys) === 1
            ? "'{{$set->keys[0]}}'"
            : implode(',', array_map(static fn (string $key): string => "{$key}='{{$key}}'", $set->keys))).')';
    }

    /**
     * @param  list<string>  $values
     * @return array<string, mixed>
     */
    private static function query(string $name, string $description, ?string $example = null, array $values = [], bool $required = false): array
    {
        return [
            'name' => $name, 'in' => 'query', 'required' => $required, 'description' => $description,
            'schema' => ['type' => 'string'] + ($values === [] ? [] : ['enum' => $values]),
        ] + ($example === null ? [] : ['example' => $example]);
    }

    /** @return array<string, mixed> */
    private static function schema(EntitySet $set): array
    {
        $properties = [];
        foreach ($set->fields as $name => [, $type]) {
            $properties[$name] = match ($type) {
                FieldType::Text => ['type' => 'string'],
                FieldType::Decimal => ['type' => 'string', 'example' => '9.50'],
                FieldType::Date => ['type' => 'string', 'nullable' => true, 'example' => '/Date(1804550400000)/'],
                FieldType::Flag => ['type' => 'boolean'],
            };
        }
        foreach ($set->navigation as $name => [$child]) {
            $properties[$name] = ['description' => 'Only with $expand, or right after creating.'] + self::object([
                'results' => ['type' => 'array', 'items' => self::reference($child)],
            ]);
        }

        return self::object($properties);
    }

    /**
     * @param  array<string, mixed>  $properties
     * @return array<string, mixed>
     */
    private static function object(array $properties): array
    {
        return ['type' => 'object', 'properties' => $properties];
    }

    /** @return array<string, string> */
    private static function reference(string $schema): array
    {
        return ['$ref' => "#/components/schemas/{$schema}"];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function answer(string $description, array $data): array
    {
        return ['description' => $description, 'content' => ['application/json' => ['schema' => self::object(['d' => $data])]]];
    }

    /** @return array<string, mixed> */
    private static function error(string $description): array
    {
        return ['description' => $description, 'content' => ['application/json' => ['schema' => self::reference('Error')]]];
    }
}
