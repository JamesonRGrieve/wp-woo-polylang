<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WooPolylang\Wp;

use WC_Product;
use WooPolylang\Shared;

/**
 * Keeps translations the same goods: when a product or variation is saved, or its stock changes (an order, a
 * refund, the stock screen), its translations take the same shared fields (see Shared::PROPS). A guard stops the
 * copies from copying back.
 */
final class Sync
{
    private static bool $running = false;

    public static function register(): void
    {
        add_action('woocommerce_update_product', self::saved(...));
        add_action('woocommerce_update_product_variation', self::saved(...));
        add_action('woocommerce_product_set_stock', self::stock(...));
        add_action('woocommerce_variation_set_stock', self::stock(...));
        add_filter('wc_product_has_unique_sku', self::skuTaken(...), 10, 3);
    }

    /** A SKU held by one of the product's own translations doesn't count as taken: they are the same goods. */
    public static function skuTaken(mixed $taken, mixed $productId, mixed $sku): mixed
    {
        if ($taken !== true || !is_numeric($productId) || !is_string($sku) || (int) $productId < 1) {
            return $taken;
        }
        $holder = wc_get_product_id_by_sku($sku);

        return $holder > 0 && in_array($holder, Translations::of((int) $productId), true) ? false : $taken;
    }

    public static function saved(mixed $id): void
    {
        if (is_numeric($id)) {
            self::fromProduct((int) $id);
        }
    }

    public static function stock(mixed $product): void
    {
        if (!$product instanceof WC_Product || self::$running || !$product->managing_stock()) {
            return;
        }
        $quantity = $product->get_stock_quantity();
        self::$running = true;
        try {
            foreach (self::translations($product->get_id()) as $id) {
                $translation = wc_get_product($id);
                if ($translation instanceof WC_Product && $translation->managing_stock() && $translation->get_stock_quantity() !== $quantity) {
                    wc_update_product_stock($translation, $quantity, 'set');
                }
            }
        } finally {
            self::$running = false;
        }
    }

    /** Copies the product's shared fields to its translations; returns whether any changed. */
    public static function fromProduct(int $id): bool
    {
        $product = wc_get_product($id);
        if (!$product instanceof WC_Product || self::$running) {
            return false;
        }
        $source = self::values($product);
        $changed = false;
        self::$running = true;
        try {
            foreach (self::translations($id) as $translationId) {
                $translation = wc_get_product($translationId);
                if (!$translation instanceof WC_Product) {
                    continue;
                }
                $changes = Shared::changes($source, self::values($translation));
                if ($changes === []) {
                    continue;
                }
                foreach ($changes as $prop => $value) {
                    $setter = 'set_' . $prop;
                    try {
                        if (is_callable([$translation, $setter])) {
                            $translation->{$setter}($value);
                        }
                    } catch (\WC_Data_Exception $e) {
                        wc_get_logger()->warning(sprintf('Product %d: %s not copied to translation %d: %s', $id, $prop, $translationId, $e->getMessage()), ['source' => 'wp-woo-polylang']);
                    }
                }
                $translation->save();
                $changed = true;
            }
        } finally {
            self::$running = false;
        }

        return $changed;
    }

    /** @return array<string, mixed> */
    public static function values(WC_Product $product): array
    {
        $values = [];
        foreach (Shared::PROPS as $prop) {
            $getter = 'get_' . $prop;
            if (is_callable([$product, $getter])) {
                $value = $product->{$getter}('edit');
                $values[$prop] = $value instanceof \WC_DateTime ? $value->getTimestamp() : $value;
            }
        }

        return $values;
    }

    /** @return list<int> the product's translations, itself excluded */
    private static function translations(int $id): array
    {
        return array_values(array_filter(Translations::of($id), static fn(int $other): bool => $other !== $id));
    }
}
