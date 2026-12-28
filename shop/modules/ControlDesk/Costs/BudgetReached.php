<?php

declare(strict_types=1);

namespace Crema\ControlDesk\Costs;

use RuntimeException;

final class BudgetReached extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('The monthly AI budget is used up. Evaluations stop until next month or a higher budget.');
    }
}
