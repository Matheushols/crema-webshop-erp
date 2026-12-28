<?php

declare(strict_types=1);

namespace Crema\ErpIntegration\Contracts;

enum ExportStopReason
{
    case Refused;
    case Duplicated;
}
