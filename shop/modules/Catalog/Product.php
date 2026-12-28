<?php

declare(strict_types=1);

namespace Crema\Catalog;

use App\Support\Money;
use Crema\Catalog\Contracts\ProductInfo;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $sku
 * @property string $name
 * @property string|int|float $price
 * @property string $facts
 * @property string $stored_text
 * @property string|null $generated_text
 */
final class Product extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $primaryKey = 'sku';

    protected $keyType = 'string';

    protected $guarded = [];

    public function info(): ProductInfo
    {
        return new ProductInfo(
            $this->sku, $this->name, Money::fromDatabase($this->price), $this->facts,
            $this->generated_text ?? $this->stored_text,
        );
    }
}
