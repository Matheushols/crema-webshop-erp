<?php

declare(strict_types=1);

namespace Crema\Erp\Domain;

/** ER04: roasting loses weight. Only full bags are received; the remainder is waste. */
final readonly class Roast
{
    public const string DEFAULT_LOSS = '15';

    public string $roastedKg;

    public string $bags;

    public function __construct(public string $greenKg, public string $lossPercent, string $bagKg)
    {
        if (Decimal::compare($lossPercent, '0') < 0 || Decimal::compare($lossPercent, '100') >= 0) {
            throw DomainError::invalid('The loss must be at least 0% and below 100%.');
        }

        $kept = Decimal::subtract('1', Decimal::multiply($lossPercent, '0.01'));
        $this->roastedKg = Decimal::quantity(Decimal::multiply($greenKg, $kept));
        $this->bags = Decimal::wholeUnits($this->roastedKg, $bagKg);

        if (Decimal::compare($this->bags, '1') < 0) {
            throw DomainError::invalid('This roast is too small to fill one bag.');
        }
    }
}
