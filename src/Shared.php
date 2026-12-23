<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WooPolylang;

/**
 * What a product has in common with its translations: the same goods in another language, so the same stock,
 * prices and shipping facts. Names, descriptions, slugs and attribute labels are per language.
 */
final class Shared
{
    /** Product setters (and their getters, `get_` for `set_`) copied to every translation. */
    public const PROPS = [
        'regular_price',
        'sale_price',
        'date_on_sale_from',
        'date_on_sale_to',
        'sku',
        'manage_stock',
        'stock_quantity',
        'stock_status',
        'backorders',
        'low_stock_amount',
        'sold_individually',
        'weight',
        'length',
        'width',
        'height',
        'tax_status',
        'tax_class',
        'shipping_class_id',
        'virtual',
        'downloadable',
    ];

    /**
     * The shared values that differ between two products' values: what a translation must take from its source.
     *
     * @param array<string, mixed> $source
     * @param array<string, mixed> $target
     * @return array<string, mixed>
     */
    public static function changes(array $source, array $target): array
    {
        $changes = [];
        foreach (self::PROPS as $prop) {
            if (array_key_exists($prop, $source) && ($target[$prop] ?? null) !== $source[$prop]) {
                $changes[$prop] = $source[$prop];
            }
        }

        return $changes;
    }
}
