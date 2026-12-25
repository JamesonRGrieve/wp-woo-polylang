<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WooPolylang\Wp;

use WC_Order;
use WC_Product;

/**
 * WooCommerce in the visitor's language. Products, variations, categories, tags and attribute terms become
 * translatable in Polylang. The shop, cart, checkout, account and terms pages resolve to their translation in the
 * current language. Cart lines show the product in that language, whichever language it was added in (stock is
 * shared, so it doesn't matter which one sells). Each order records the language it was placed in.
 */
final class Storefront
{
    /** Order meta: the Polylang language slug the order was placed in. */
    public const ORDER_LANGUAGE = '_wcpl_language';
    private const PAGES = ['shop', 'cart', 'checkout', 'myaccount', 'terms', 'refund_returns'];

    public static function register(): void
    {
        add_filter('pll_get_post_types', self::postTypes(...), 10, 2);
        add_filter('pll_get_taxonomies', self::taxonomies(...), 10, 2);
        foreach (self::PAGES as $page) {
            add_filter('woocommerce_get_' . $page . '_page_id', self::page(...));
        }
        add_filter('woocommerce_cart_item_product', self::cartProduct(...), 10, 3);
        add_filter('woocommerce_cart_item_permalink', self::cartLink(...), 10, 3);
        add_action('woocommerce_checkout_create_order', self::orderLanguage(...));
        add_action('woocommerce_store_api_checkout_update_order_meta', self::orderLanguage(...));
    }

    /**
     * @return array<array-key, mixed>|mixed
     */
    public static function postTypes(mixed $types, mixed $isSettings): mixed
    {
        if (!is_array($types)) {
            return $types;
        }
        $types['product'] = 'product';
        if ($isSettings !== true) {
            // Variations follow their product; they aren't offered as a separate choice on the settings screen.
            $types['product_variation'] = 'product_variation';
        }

        return $types;
    }

    /**
     * @return array<array-key, mixed>|mixed
     */
    public static function taxonomies(mixed $taxonomies, mixed $isSettings): mixed
    {
        if (!is_array($taxonomies)) {
            return $taxonomies;
        }
        foreach (['product_cat', 'product_tag', ...wc_get_attribute_taxonomy_names()] as $taxonomy) {
            if (is_string($taxonomy)) {
                $taxonomies[$taxonomy] = $taxonomy;
            }
        }

        return $taxonomies;
    }

    /** A WooCommerce page's translation in the current language, when it has one. */
    public static function page(mixed $id): mixed
    {
        if (!is_numeric($id) || (int) $id < 1 || is_admin()) {
            return $id;
        }
        $translated = pll_get_post((int) $id);

        return is_int($translated) && $translated > 0 ? $translated : $id;
    }

    /** A cart line's product in the current language. */
    public static function cartProduct(mixed $product, mixed $item, mixed $key): mixed
    {
        if (!$product instanceof WC_Product || is_admin()) {
            return $product;
        }
        $translated = pll_get_post($product->get_id());
        if (!is_int($translated) || $translated < 1 || $translated === $product->get_id()) {
            return $product;
        }
        $other = wc_get_product($translated);

        return $other instanceof WC_Product ? $other : $product;
    }

    public static function cartLink(mixed $link, mixed $item, mixed $key): mixed
    {
        $product = is_array($item) ? $item['data'] ?? null : null;
        $translated = $product instanceof WC_Product && is_string($link) && $link !== '' ? self::cartProduct($product, $item, $key) : null;

        return $translated instanceof WC_Product && $translated !== $product ? $translated->get_permalink() : $link;
    }

    public static function orderLanguage(mixed $order): void
    {
        $current = pll_current_language();
        $language = is_string($current) && $current !== '' ? $current : self::lastLanguage();
        if ($order instanceof WC_Order && $language !== null) {
            $order->update_meta_data(self::ORDER_LANGUAGE, $language);
        }
    }

    /** The language of the visitor's last page: the block checkout's request is in none, but Polylang's cookie comes with it. */
    private static function lastLanguage(): ?string
    {
        $name = defined('PLL_COOKIE') ? constant('PLL_COOKIE') : null;
        $language = is_string($name) && is_string($_COOKIE[$name] ?? null) ? sanitize_key($_COOKIE[$name]) : '';

        return in_array($language, pll_languages_list(), true) ? $language : null;
    }
}
