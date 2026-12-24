<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WooPolylang\Wp;

use InvalidArgumentException;
use WC_Product;
use WC_Product_Variation;
use WooPolylang\Languages;
use WooPolylang\VariationPairing;

/**
 * The plugin's PHP API: link translations of posts (products, pages, posts) and terms (categories, tags,
 * attribute terms) through Polylang, by language. Languages may be given as the site's slugs, locales or BCP 47
 * tags. Writes are idempotent: linking what is already linked writes nothing. Linking products also links their
 * variations and copies the shared fields (prices, stock, SKU, shipping) from the first product given.
 *
 * ```php
 * Translations::link(['en' => 41, 'fr-CA' => 57]);              // the English product and its French translation
 * Translations::linkTerms(['en' => 12, 'fr' => 19]);            // a category in both languages
 * Translations::of(57);                                          // ['en' => 41, 'fr' => 57]
 * ```
 */
final class Translations
{
    public static function languages(): Languages
    {
        $slugs = pll_languages_list(['fields' => 'slug']);
        $locales = pll_languages_list(['fields' => 'locale']);
        $languages = [];
        foreach ($slugs as $index => $slug) {
            $locale = $locales[$index] ?? '';
            if (is_string($slug)) {
                $languages[] = ['slug' => $slug, 'locale' => is_string($locale) ? $locale : ''];
            }
        }

        return new Languages($languages);
    }

    /**
     * The site's slug for a language code; throws when the site has no such language.
     *
     * @api
     */
    public static function slug(string $code): string
    {
        return self::languages()->match($code) ?? throw new InvalidArgumentException("The site has no language matching \"{$code}\".");
    }

    /** @return array<string, int> language slug → post ID */
    public static function of(int $postId): array
    {
        return pll_get_post_translations($postId);
    }

    /** @return array<string, int> language slug → term ID */
    public static function ofTerm(int $termId): array
    {
        return pll_get_term_translations($termId);
    }

    public static function language(int $postId): ?string
    {
        $language = pll_get_post_language($postId);

        return is_string($language) ? $language : null;
    }

    /**
     * Links posts as translations of each other; returns whether anything was written.
     *
     * @api
     *
     * @param array<string, int> $posts language code → post ID; the first is the source of shared product fields
     */
    public static function link(array $posts): bool
    {
        $wanted = self::bySlug($posts);
        $changed = false;
        foreach ($wanted as $slug => $id) {
            if (self::language($id) !== $slug) {
                pll_set_post_language($id, $slug);
                $changed = true;
            }
        }
        $current = self::of((int) reset($wanted));
        ksort($current);
        $sorted = $wanted;
        ksort($sorted);
        if ($current !== $sorted) {
            pll_save_post_translations($wanted);
            $changed = true;
        }
        $source = wc_get_product((int) reset($wanted));
        if ($source instanceof WC_Product && !$source instanceof WC_Product_Variation) {
            $changed = self::linkVariations($source, $wanted) || $changed;
            $changed = Sync::fromProduct($source->get_id()) || $changed;
        }

        return $changed;
    }

    /**
     * Links terms as translations of each other; returns whether anything was written.
     *
     * @api
     *
     * @param array<string, int> $terms language code → term ID
     */
    public static function linkTerms(array $terms): bool
    {
        $wanted = self::bySlug($terms);
        $changed = false;
        foreach ($wanted as $slug => $id) {
            if (pll_get_term_language($id) !== $slug) {
                pll_set_term_language($id, $slug);
                $changed = true;
            }
        }
        $current = self::ofTerm((int) reset($wanted));
        ksort($current);
        $sorted = $wanted;
        ksort($sorted);
        if ($current !== $sorted) {
            pll_save_term_translations($wanted);
            $changed = true;
        }

        return $changed;
    }

    /**
     * Links each variation of the source product to the matching variation of each translation.
     *
     * @param array<string, int> $products language slug → product ID
     */
    private static function linkVariations(WC_Product $source, array $products): bool
    {
        $sourceSlug = (string) array_key_first($products);
        $sourceVariations = self::variations($source);
        if ($sourceVariations === []) {
            return false;
        }
        $groups = [];
        foreach ($sourceVariations as $variation) {
            $groups[$variation['id']] = [$sourceSlug => $variation['id']];
        }
        foreach ($products as $slug => $id) {
            $product = wc_get_product($id);
            if ($slug === $sourceSlug || !$product instanceof WC_Product) {
                continue;
            }
            $translate = static function (string $name, string $value) use ($slug): string {
                $term = taxonomy_exists($name) ? get_term_by('slug', $value, $name) : false;
                if (!$term instanceof \WP_Term) {
                    return $value;
                }
                $translated = pll_get_term($term->term_id, $slug);
                $other = is_int($translated) ? get_term($translated, $name) : null;

                return $other instanceof \WP_Term ? $other->slug : $value;
            };
            foreach (VariationPairing::pair($sourceVariations, self::variations($product), $translate) as $from => $to) {
                $groups[$from][$slug] = $to;
            }
        }
        $changed = false;
        foreach ($groups as $group) {
            if (count($group) < 2) {
                continue;
            }
            foreach ($group as $slug => $id) {
                if (self::language($id) !== $slug) {
                    pll_set_post_language($id, $slug);
                    $changed = true;
                }
            }
            $current = self::of((int) reset($group));
            ksort($current);
            ksort($group);
            if ($current !== $group) {
                pll_save_post_translations($group);
                $changed = true;
            }
        }

        return $changed;
    }

    /** @return list<array{id: int, sku: string, attributes: array<string, string>}> */
    private static function variations(WC_Product $product): array
    {
        $variations = [];
        foreach ($product->get_children() as $childId) {
            $child = wc_get_product($childId);
            if ($child instanceof WC_Product_Variation) {
                $attributes = [];
                foreach ($child->get_attributes() as $name => $value) {
                    $attributes[(string) $name] = is_string($value) ? $value : '';
                }
                $variations[] = ['id' => $child->get_id(), 'sku' => $child->get_sku('edit'), 'attributes' => $attributes];
            }
        }

        return $variations;
    }

    /**
     * @param array<string, int> $items language code → ID
     * @return non-empty-array<string, int> language slug → ID
     */
    private static function bySlug(array $items): array
    {
        $languages = self::languages();
        $bySlug = [];
        foreach ($items as $code => $id) {
            $slug = $languages->match($code) ?? throw new InvalidArgumentException("The site has no language matching \"{$code}\".");
            if (isset($bySlug[$slug]) || $id < 1) {
                throw new InvalidArgumentException("Two items, or none, for the language \"{$slug}\".");
            }
            $bySlug[$slug] = $id;
        }
        if ($bySlug === []) {
            throw new InvalidArgumentException('Nothing to link.');
        }

        return $bySlug;
    }
}
