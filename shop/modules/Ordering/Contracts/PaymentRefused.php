<?php

declare(strict_types=1);

namespace Crema\Ordering\Contracts;

use DomainException;

final class PaymentRefused extends DomainException {}
