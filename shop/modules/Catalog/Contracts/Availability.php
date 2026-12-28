<?php

declare(strict_types=1);

namespace Crema\Catalog\Contracts;

/** BR02: ERP stock minus shop orders, paid or reserved, that the ERP has not yet issued. */
interface Availability
{
    /**
     * @param  list<string>  $skus
     * @return array<string, int>
     */
    public function of(array $skus): array;

    /**
     * The same, after locking the products until the current transaction ends.
     * Two customers cannot both take the last bag.
     *
     * @param  list<string>  $skus
     * @return array<string, int>
     */
    public function lockAndGet(array $skus): array;
}
