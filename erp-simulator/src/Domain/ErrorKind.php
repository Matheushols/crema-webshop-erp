<?php

declare(strict_types=1);

namespace Crema\Erp\Domain;

enum ErrorKind
{
    case Invalid;
    case NotFound;
    case UnknownMasterData;
    case DocumentStatus;
    case NotEnoughStock;
}
