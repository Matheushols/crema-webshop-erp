<?php

declare(strict_types=1);

namespace Crema\ErpIntegration\Contracts;

use RuntimeException;

final class ErpRefused extends RuntimeException
{
    public function __construct(public readonly string $erpCode, string $message)
    {
        parent::__construct($message);
    }
}
