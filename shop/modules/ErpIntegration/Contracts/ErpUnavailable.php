<?php

declare(strict_types=1);

namespace Crema\ErpIntegration\Contracts;

use RuntimeException;

/** No answer, or no usable one. The ERP may or may not have done what was asked. */
final class ErpUnavailable extends RuntimeException {}
