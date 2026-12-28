<?php

declare(strict_types=1);

namespace Crema\Erp;

use Crema\Erp\Application\CreateDelivery;
use Crema\Erp\Application\CreateSalesOrder;
use Crema\Erp\Application\PostGoodsIssue;
use Crema\Erp\Application\PostGoodsMovement;
use Crema\Erp\Application\RejectItem;
use Crema\Erp\Application\ResetData;
use Crema\Erp\Application\ReverseMaterialDocument;
use Crema\Erp\Application\RoastBatch;
use Crema\Erp\Domain\Clock;
use Crema\Erp\FailureModes\FailureSwitchboard;
use Crema\Erp\Persistence\Database;
use Crema\Erp\Persistence\MasterData;
use Crema\Erp\Persistence\NumberRanges;
use Crema\Erp\Persistence\SalesOrders;
use Crema\Erp\Persistence\StockLedger;

/** Wires the service by hand. It is small enough not to need a container. */
final readonly class Kernel
{
    public Database $db;

    public MasterData $masterData;

    public StockLedger $ledger;

    public CreateSalesOrder $createSalesOrder;

    public RejectItem $rejectItem;

    public CreateDelivery $createDelivery;

    public PostGoodsIssue $postGoodsIssue;

    public PostGoodsMovement $postGoodsMovement;

    public ReverseMaterialDocument $reverse;

    public RoastBatch $roast;

    public ResetData $reset;

    public FailureSwitchboard $failures;

    public function __construct(string $databasePath, public Clock $clock = new Clock)
    {
        $this->db = new Database($databasePath);
        $numbers = new NumberRanges($this->db);
        $orders = new SalesOrders($this->db);
        $this->masterData = new MasterData($this->db);
        $this->ledger = new StockLedger($this->db, $numbers, $this->masterData, $clock);
        $this->createSalesOrder = new CreateSalesOrder($this->db, $numbers, $this->masterData, $orders, $clock);
        $this->rejectItem = new RejectItem($this->db, $orders);
        $this->createDelivery = new CreateDelivery($this->db, $numbers, $orders, $clock);
        $this->postGoodsIssue = new PostGoodsIssue($this->db, $numbers, $this->ledger, $orders, $clock);
        $this->postGoodsMovement = new PostGoodsMovement($this->ledger);
        $this->reverse = new ReverseMaterialDocument($this->db, $this->ledger, $orders);
        $this->roast = new RoastBatch($this->db, $this->masterData, $this->ledger, $clock);
        $this->reset = new ResetData($this->db, $this->masterData, $this->ledger);
        $this->failures = new FailureSwitchboard($this->db, $clock);
    }

    public static function fromEnvironment(): self
    {
        return new self(self::env('ERP_DATABASE') ?: '/data/erp.sqlite');
    }

    public static function env(string $name): string
    {
        $value = getenv($name);

        return is_string($value) ? $value : '';
    }
}
