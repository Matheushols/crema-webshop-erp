<?php

declare(strict_types=1);

namespace Crema\Ordering;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $sku
 * @property string $name
 * @property int $quantity
 * @property string|int|float $unit_price
 */
final class OrderLine extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $primaryKey = 'sku';

    protected $keyType = 'string';

    protected $guarded = [];
}
