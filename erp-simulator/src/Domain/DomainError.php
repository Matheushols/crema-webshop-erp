<?php

declare(strict_types=1);

namespace Crema\Erp\Domain;

/** A business refusal. The OData layer decides which HTTP status and code it becomes. */
final class DomainError extends \DomainException
{
    private function __construct(public readonly ErrorKind $kind, string $message)
    {
        parent::__construct($message);
    }

    public static function invalid(string $message): self
    {
        return new self(ErrorKind::Invalid, $message);
    }

    public static function notFound(string $message): self
    {
        return new self(ErrorKind::NotFound, $message);
    }

    public static function unknownMasterData(string $message): self
    {
        return new self(ErrorKind::UnknownMasterData, $message);
    }

    public static function documentStatus(string $message): self
    {
        return new self(ErrorKind::DocumentStatus, $message);
    }

    public static function notEnoughStock(string $message): self
    {
        return new self(ErrorKind::NotEnoughStock, $message);
    }
}
