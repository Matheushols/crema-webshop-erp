<?php

declare(strict_types=1);

namespace Crema\Erp\Domain;

final readonly class MovementLine
{
    public function __construct(
        public MovementType $type,
        public string $material,
        public string $batch,
        public string $quantity,
    ) {}
}
