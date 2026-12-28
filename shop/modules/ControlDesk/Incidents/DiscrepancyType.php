<?php

declare(strict_types=1);

namespace Crema\ControlDesk\Incidents;

enum DiscrepancyType: string
{
    case MissingInErp = 'missing_in_erp';
    case DuplicateInErp = 'duplicate_in_erp';
    case AmountMismatch = 'amount_mismatch';
    case StatusDrift = 'status_drift';
    case StockDrift = 'stock_drift';
    case RefusedByErp = 'refused_by_erp';
    case LatePayment = 'late_payment';
    case SecondPayment = 'second_payment';

    public function severity(): Severity
    {
        return match ($this) {
            self::DuplicateInErp => Severity::Critical,
            self::StockDrift => Severity::Medium,
            self::StatusDrift => Severity::Low,
            default => Severity::High,
        };
    }

    public function title(): string
    {
        return match ($this) {
            self::MissingInErp => 'Paid order is missing in the ERP',
            self::DuplicateInErp => 'Order exists more than once in the ERP',
            self::AmountMismatch => 'Amounts differ',
            self::StatusDrift => 'The ERP is ahead of the shop',
            self::StockDrift => 'Stock differs after a refresh',
            self::RefusedByErp => 'The ERP refused the order',
            self::LatePayment => 'Payment arrived after the reservation expired',
            self::SecondPayment => 'A second payment for the same order',
        };
    }

    /** What a person agrees to when approving the runbook. */
    public function repair(): string
    {
        return match ($this) {
            self::MissingInErp, self::RefusedByErp => 'Queue the order again. Sending searches first, so it cannot create a duplicate.',
            self::DuplicateInErp => 'Keep one ERP order and reject the items of the others.',
            self::AmountMismatch => 'Compare again after the cause is fixed in the ERP. The shop never adjusts amounts by itself.',
            self::StatusDrift => 'Refresh the status from the ERP.',
            self::StockDrift => 'Compare again after finding the movement that did not come from the shop.',
            self::LatePayment, self::SecondPayment => 'Refund the customer at the payment provider and record the refund reference.',
        };
    }

    /** Harmless to repeat and without financial effect (BR11). */
    public function repairsItself(): bool
    {
        return $this === self::MissingInErp || $this === self::StatusDrift;
    }

    /** These repairs happen outside this system, so the approver has to say what was done. */
    public function needsNote(): bool
    {
        return in_array($this, [self::AmountMismatch, self::StockDrift, self::RefusedByErp, self::LatePayment, self::SecondPayment], true);
    }

    public function runbook(): string
    {
        return 'docs/runbooks/'.str_replace('_', '-', $this->value).'.md';
    }
}
