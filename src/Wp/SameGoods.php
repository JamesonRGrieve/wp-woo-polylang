<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WooPolylang\Wp;

/**
 * Tells other plugins which products and categories are each other's translations, so a selling plan, discount rule or
 * price list for one holds for all: they ask through the `wp_woo_same_products` and `wp_woo_same_categories` filters.
 */
final class SameGoods
{
    public static function register(): void
    {
        add_filter('wp_woo_same_products', self::products(...), 10, 2);
        add_filter('wp_woo_same_categories', self::categories(...));
    }

    /** @return list<int> the product's own ID and its translations' */
    public static function products(mixed $ids, mixed $productId): array
    {
        $ids = self::ids($ids);

        return is_int($productId) ? self::ids([...$ids, ...array_values(Translations::of($productId))]) : $ids;
    }

    /** @return list<int> the categories and their translations */
    public static function categories(mixed $ids): array
    {
        $all = self::ids($ids);
        foreach ($all as $id) {
            $all = [...$all, ...array_values(Translations::ofTerm($id))];
        }

        return self::ids($all);
    }

    /** @return list<int> */
    private static function ids(mixed $ids): array
    {
        return array_values(array_unique(array_filter(is_array($ids) ? $ids : [], is_int(...))));
    }
}
