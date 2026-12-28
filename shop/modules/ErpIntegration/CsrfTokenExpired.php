<?php

declare(strict_types=1);

namespace Crema\ErpIntegration;

use RuntimeException;

final class CsrfTokenExpired extends RuntimeException {}
