<?php

declare(strict_types=1);

namespace Crema\Erp\OData;

use Crema\Erp\Domain\DomainError;
use Crema\Erp\Domain\ErrorKind;

final class ODataError extends \RuntimeException
{
    /** @param array<string, string> $headers */
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
        public readonly array $headers = [],
    ) {
        parent::__construct($message);
    }

    public static function malformed(string $message): self
    {
        return new self(400, 'CREMA/001', $message);
    }

    public static function unauthorized(): self
    {
        return new self(401, 'CREMA/002', 'Wrong user or password.', ['WWW-Authenticate' => 'Basic realm="Simulated ERP API"']);
    }

    public static function csrf(): self
    {
        return new self(403, 'CREMA/003', 'CSRF token validation failed.', ['x-csrf-token' => 'Required']);
    }

    public static function notFound(string $message): self
    {
        return new self(404, 'CREMA/004', $message);
    }

    public static function unavailable(string $message): self
    {
        return new self(503, 'CREMA/090', $message);
    }

    public static function fromDomain(DomainError $error): self
    {
        [$status, $code] = match ($error->kind) {
            ErrorKind::Invalid => [400, 'CREMA/001'],
            ErrorKind::NotFound => [404, 'CREMA/004'],
            ErrorKind::UnknownMasterData => [400, 'CREMA/010'],
            ErrorKind::DocumentStatus => [400, 'CREMA/011'],
            ErrorKind::NotEnoughStock => [400, 'CREMA/012'],
        };

        return new self($status, $code, $error->getMessage());
    }
}
