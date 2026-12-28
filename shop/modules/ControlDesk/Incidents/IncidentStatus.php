<?php

declare(strict_types=1);

namespace Crema\ControlDesk\Incidents;

enum IncidentStatus: string
{
    case Open = 'OPEN';
    case Repairing = 'REPAIRING';
    case Resolved = 'RESOLVED';
}
