<?php

declare(strict_types=1);

namespace App\Console;

use Crema\Catalog\Contracts\Products;
use Crema\ControlDesk\Contracts\RuntimePrompts;
use Illuminate\Console\Command;

/** Refreshes the product texts. Whatever goes wrong, the shop shows its stored text. */
final class DescribeProducts extends Command
{
    protected $signature = 'catalog:describe';

    protected $description = 'Write product descriptions with the active runtime prompt';

    public function handle(Products $products, RuntimePrompts $prompts): int
    {
        foreach ($products->all() as $product) {
            $text = $prompts->text('product-description', $product->sku, ['product' => $product->name, 'facts' => $product->facts]);
            $products->describe($product->sku, $text);
            $this->line("{$product->sku}: ".($text === null ? 'stored text' : 'new text'));
        }

        return self::SUCCESS;
    }
}
