<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WooPolylang\Wp;

use WC_Cart;
use WC_Product;
use wpdb;

/**
 * One stock for all languages of a product. WooCommerce counts and holds stock by product ID, so its own queries are made to
 * cover the translations: a sale lowers every language in the same statement, a checkout sees what other languages' checkouts
 * hold, and a cart with the product in two languages needs enough for both.
 */
final class Stock
{
    /** The product whose stock its translations are taking over, while they do. */
    private static ?int $source = null;

    public static function register(): void
    {
        add_filter('woocommerce_update_product_stock_query', self::write(...), 10, 2);
        add_filter('woocommerce_query_for_reserved_stock', self::held(...), 10, 2);
        add_action('woocommerce_check_cart_items', self::check(...), 10, 0);
    }

    /** Has the translation take over the source's stock as the database holds it now, whatever this request has read before. */
    public static function copy(int $source, int $translation): void
    {
        clean_post_cache($translation);
        $product = wc_get_product($translation);
        $from = wc_get_product($source);
        if (!$product instanceof WC_Product || !$from instanceof WC_Product || !$product->managing_stock() || !$from->managing_stock()) {
            return;
        }
        self::$source = $source;
        try {
            wc_update_product_stock($product, $from->get_stock_quantity() ?? 0, 'set');
        } finally {
            self::$source = null;
        }
    }

    /** WooCommerce's statement that changes a product's stock, for its translations as well. */
    public static function write(mixed $sql, mixed $productId): mixed
    {
        global $wpdb;
        if (!is_string($sql) || !is_numeric($productId) || !$wpdb instanceof wpdb) {
            return $sql;
        }
        $id = (int) $productId;
        if (self::$source !== null) {
            return $wpdb->prepare(
                "UPDATE %i copy JOIN %i source ON source.post_id = %d AND source.meta_key = '_stock'"
                . " SET copy.meta_value = source.meta_value WHERE copy.post_id = %d AND copy.meta_key = '_stock'",
                $wpdb->postmeta,
                $wpdb->postmeta,
                self::$source,
                $id,
            );
        }

        return self::forAll($sql, 'post_id', $id);
    }

    /** WooCommerce's question how many units unpaid orders hold, for the product's translations as well. */
    public static function held(mixed $sql, mixed $productId): mixed
    {
        return is_string($sql) && is_numeric($productId) ? self::forAll($sql, 'stock_table.`product_id`', (int) $productId) : $sql;
    }

    /** The cart and checkout, blocks included, refuse more units over all languages than there are. */
    public static function check(): void
    {
        /** @var WC_Cart|null $cart */
        $cart = WC()->cart;
        $units = [];
        $products = [];
        foreach ($cart === null ? [] : $cart->get_cart() as $line) {
            $product = is_array($line) ? $line['data'] ?? null : null;
            if (!is_array($line) || !$product instanceof WC_Product || !$product->managing_stock() || $product->backorders_allowed()) {
                continue;
            }
            $id = $product->get_stock_managed_by_id();
            $goods = min([$id, ...array_values(Translations::of($id))]);
            $quantity = $line['quantity'] ?? 0;
            $units[$goods][$id] = ($units[$goods][$id] ?? 0) + (is_numeric($quantity) ? (float) $quantity : 0.0);
            $products[$goods] = $product;
        }
        foreach ($products as $goods => $product) {
            // In one language, WooCommerce counts for itself.
            if (count($units[$goods]) < 2) {
                continue;
            }
            $left = (float) ($product->get_stock_quantity() ?? 0) - (float) wc_get_held_stock_quantity($product, self::ownOrder());
            if (array_sum($units[$goods]) > $left) {
                wc_add_notice(esc_html(sprintf(
                    /* translators: 1: product name, 2: how many units */
                    __('Your cart has %1$s in more than one language, and only %2$s are left in all. Please lower the quantity.', 'wp-woo-polylang'),
                    $product->get_name(),
                    (string) max(0.0, $left),
                )), 'error');
            }
        }
    }

    /** The visitor's order that isn't paid yet, from the classic or the block checkout: what it holds is theirs. */
    private static function ownOrder(): int
    {
        /** @var \WC_Session|null $session */
        $session = WC()->session;
        foreach (['store_api_draft_order', 'order_awaiting_payment'] as $key) {
            $id = $session?->get($key);
            if (is_numeric($id) && (int) $id > 0) {
                return (int) $id;
            }
        }

        return 0;
    }

    private static function forAll(string $sql, string $column, int $id): string
    {
        $ids = array_values(array_unique([$id, ...array_values(Translations::of($id))]));
        sort($ids);

        return count($ids) < 2 ? $sql : (string) preg_replace(
            '/' . preg_quote($column, '/') . '\s*=\s*' . $id . '\b/',
            $column . ' IN (' . implode(', ', $ids) . ')',
            $sql,
        );
    }
}
