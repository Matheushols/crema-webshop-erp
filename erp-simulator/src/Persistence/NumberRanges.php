<?php

declare(strict_types=1);

namespace Crema\Erp\Persistence;

final readonly class NumberRanges
{
    private const array START = [
        'sales_order' => 50412,
        'delivery' => 80000000,
        'billing_document' => 90000000,
        'material_document' => 4900000000,
    ];

    public function __construct(private Database $db) {}

    /** @param key-of<self::START> $object */
    public function next(string $object): string
    {
        $this->db->run('INSERT OR IGNORE INTO number_range (object, next) VALUES (?, ?)', [$object, self::START[$object]]);
        $this->db->run('UPDATE number_range SET next = next + 1 WHERE object = ?', [$object]);

        return (string) ((int) $this->db->value('SELECT next FROM number_range WHERE object = ?', [$object]) - 1);
    }
}
