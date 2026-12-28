<?php

declare(strict_types=1);

namespace Crema\Erp\Console;

use Crema\Erp\Domain\DomainError;
use Crema\Erp\Domain\Roast;
use Crema\Erp\FailureModes\FailureMode;
use Crema\Erp\FailureModes\FailureSwitchboard;
use Crema\Erp\Kernel;

final readonly class CommandLine
{
    private const string USAGE = <<<'TXT'
        Crema ERP Simulator. This is a simulated ERP, not a real one.

          seed                                          load the seed data into an empty database
          reset                                         delete everything and load the seed data
          stock                                         stock by batch
          roast <green> <finished> --kg= [--loss=15] [--date=2027-03-09]
          order:list
          order:rekey <order or customer reference>     key the same order in again
          order:ship <order>                            create the delivery and post the goods issue
          failure:set <mode> [--service=] [--count=] [--probability=100] [--minutes=15] [--delay=8000]
          failure:list
          failure:clear

        TXT;

    public function __construct(private Kernel $erp) {}

    /** @param list<string> $argv */
    public function run(array $argv): int
    {
        $arguments = [];
        $options = [];
        foreach ($argv as $part) {
            if (preg_match('/^--([a-z]+)=(.*)$/', $part, $match) === 1) {
                $options[$match[1]] = $match[2];
            } else {
                $arguments[] = $part;
            }
        }

        try {
            $output = $this->dispatch($arguments, $options);
        } catch (DomainError $error) {
            fwrite(STDERR, "Refused: {$error->getMessage()}\n");

            return 1;
        }

        fwrite($output === null ? STDERR : STDOUT, ($output ?? self::USAGE)."\n");

        return $output === null ? 2 : 0;
    }

    /**
     * @param  list<string>  $arguments
     * @param  array<string, string>  $options
     */
    private function dispatch(array $arguments, array $options): ?string
    {
        $command = $arguments[0] ?? '';
        $first = $arguments[1] ?? '';

        return match (true) {
            $command === 'seed' => $this->erp->reset->seedIfEmpty() ? 'Seed data loaded.' : 'The database already has data.',
            $command === 'reset' => $this->reset(),
            $command === 'stock' => $this->table('SELECT material, batch, quantity FROM stock ORDER BY material, id'),
            $command === 'order:list' => $this->table(
                'SELECT sales_order, purchase_order_by_customer, total_net_amount, overall_sd_process_status
                 FROM sales_order ORDER BY CAST(sales_order AS INTEGER)',
            ),
            $command === 'roast' && isset($arguments[2], $options['kg']) => $this->roast($first, $arguments[2], $options),
            $command === 'order:rekey' && $first !== '' => 'Created sales order '.$this->erp->createSalesOrder->rekey($first)
                ." with the same customer reference as {$first}.",
            $command === 'order:ship' && $first !== '' => $this->ship($first),
            $command === 'failure:set' && $first !== '' => $this->setFailure($first, $options),
            $command === 'failure:list' => $this->failures(),
            $command === 'failure:clear' => $this->clearFailures(),
            default => null,
        };
    }

    private function reset(): string
    {
        $this->erp->reset->handle();

        return 'Back to the seed data.';
    }

    /** @param array<string, string> $options */
    private function roast(string $green, string $finished, array $options): string
    {
        $loss = $options['loss'] ?? Roast::DEFAULT_LOSS;
        $result = $this->erp->roast->handle($green, $finished, $options['kg'], $loss, $options['date'] ?? null);

        return "Roasted {$options['kg']} kg of {$green}, lost {$loss}%: {$result['roastedKg']} kg.\n"
            ."{$result['bags']} x {$finished} in batch {$result['batch']} "
            ."(material documents {$result['issue']} and {$result['receipt']}).";
    }

    private function ship(string $order): string
    {
        $delivery = $this->erp->createDelivery->handle($order);
        $document = $this->erp->postGoodsIssue->handle($delivery);

        return "Delivery {$delivery} shipped with material document {$document}.";
    }

    /** @param array<string, string> $options */
    private function setFailure(string $name, array $options): string
    {
        $mode = FailureMode::tryFrom($name) ?? throw DomainError::invalid(
            "Unknown mode {$name}. Use: ".implode(', ', array_column(FailureMode::cases(), 'value')),
        );
        $number = static fn (string $option, ?int $default): ?int => match (true) {
            ! isset($options[$option]) => $default,
            ctype_digit($options[$option]) => (int) $options[$option],
            default => throw DomainError::invalid("--{$option} must be a whole number."),
        };

        $this->erp->failures->set(
            $mode, $options['service'] ?? '', $number('count', null),
            $number('probability', 100) ?? 100,
            $number('minutes', FailureSwitchboard::DEFAULT_MINUTES) ?? FailureSwitchboard::DEFAULT_MINUTES,
            $number('delay', FailureSwitchboard::DEFAULT_DELAY_MS) ?? FailureSwitchboard::DEFAULT_DELAY_MS,
        );

        return "Failure mode {$name} is on. {$mode->effect()}.\n".$this->failures();
    }

    private function clearFailures(): string
    {
        $this->erp->failures->clear();

        return 'All failure modes are off.';
    }

    private function failures(): string
    {
        $lines = array_map(static fn (array $mode): string => sprintf(
            '%s on %s, %s%%, %s, until %s UTC',
            $mode['mode'], $mode['service'] ?: 'all services', $mode['probability'],
            $mode['remaining'] === null ? 'no count limit' : "{$mode['remaining']} left", $mode['until'],
        ), $this->erp->failures->active());

        return $lines === [] ? 'No active failure mode.' : implode("\n", $lines);
    }

    private function table(string $sql): string
    {
        $rows = $this->erp->db->all($sql);

        return $rows === [] ? 'Nothing here yet.' : implode("\n", array_map(
            static fn (array $row): string => implode("\t", $row), $rows,
        ));
    }
}
