<?php

declare(strict_types=1);

namespace Crema\Erp\Application;

use Crema\Erp\Domain\BatchPicker;
use Crema\Erp\Domain\Clock;
use Crema\Erp\Domain\Decimal;
use Crema\Erp\Domain\DomainError;
use Crema\Erp\Domain\MovementLine;
use Crema\Erp\Domain\MovementType;
use Crema\Erp\Domain\Roast;
use Crema\Erp\Persistence\Database;
use Crema\Erp\Persistence\MasterData;
use Crema\Erp\Persistence\StockLedger;

/** ER04: 261 for the green coffee, 101 for the finished bags. */
final readonly class RoastBatch
{
    public function __construct(
        private Database $db,
        private MasterData $masterData,
        private StockLedger $ledger,
        private Clock $clock,
    ) {}

    /** @return array{batch: string, bags: string, roastedKg: string, issue: string, receipt: string} */
    public function handle(
        string $green,
        string $finished,
        string $kg,
        string $lossPercent = Roast::DEFAULT_LOSS,
        ?string $date = null,
    ): array {
        $date ??= $this->clock->today();
        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        if ($day === false || $day->format('Y-m-d') !== $date) {
            throw DomainError::invalid('The date must look like 2027-03-09.');
        }

        $kg = Decimal::positive($kg, 'The amount of green coffee');
        $lossPercent = Decimal::parse($lossPercent, 'The loss');

        return $this->db->transaction(function () use ($green, $finished, $kg, $lossPercent, $date): array {
            $input = $this->masterData->product($green);
            $output = $this->masterData->product($finished);

            if ($input['product_type'] !== 'ROH' || $output['product_type'] !== 'FERT') {
                throw DomainError::invalid('Roasting turns a raw material (ROH) into a finished product (FERT).');
            }

            $roast = new Roast($kg, $lossPercent, $output['net_weight_kg']);
            $picks = BatchPicker::pick($green, $kg, $this->ledger->batches($green));

            if ($picks === []) {
                throw new \LogicException('A positive quantity always has at least one pick.');
            }

            $batch = $this->ledger->nextBatch($date);
            $issue = $this->ledger->post(array_map(static fn (array $pick): MovementLine => new MovementLine(
                MovementType::IssueToProduction, $green, $pick['batch'], $pick['quantity'],
            ), $picks), text: "Roast {$batch}", date: $date);
            $receipt = $this->ledger->post([
                new MovementLine(MovementType::GoodsReceipt, $finished, $batch, $roast->bags),
            ], text: "Roast {$batch}", date: $date);

            return [
                'batch' => $batch, 'bags' => $roast->bags, 'roastedKg' => $roast->roastedKg,
                'issue' => $issue['document'], 'receipt' => $receipt['document'],
            ];
        });
    }
}
