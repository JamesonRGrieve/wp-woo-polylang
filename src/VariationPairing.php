<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WooPolylang;

/**
 * Pairs a product's variations with its translation's variations. Two variations pair when their attributes
 * match once the source's values are translated (taxonomy terms have other slugs in another language; custom
 * attribute values are compared as they are, case and spacing aside). A SKU match pairs them too. What is left
 * pairs in order, so a translation built by copying still links up.
 */
final class VariationPairing
{
    /**
     * @param list<array{id: int, sku: string, attributes: array<string, string>}> $source variations, in menu order
     * @param list<array{id: int, sku: string, attributes: array<string, string>}> $target the translation's
     * @param callable(string, string): string $translate (attribute name, source value) → the value in the target language
     * @return array<int, int> source variation ID → target variation ID
     */
    public static function pair(array $source, array $target, callable $translate): array
    {
        $pairs = [];
        $free = [];
        foreach ($target as $variation) {
            $free[$variation['id']] = $variation;
        }
        foreach ($source as $variation) {
            $wanted = [];
            foreach ($variation['attributes'] as $name => $value) {
                $wanted[$name] = self::norm($value === '' ? '' : $translate($name, $value));
            }
            ksort($wanted);
            foreach ($free as $id => $candidate) {
                $has = array_map(self::norm(...), $candidate['attributes']);
                ksort($has);
                if (($wanted !== [] && $has === $wanted) || ($variation['sku'] !== '' && $variation['sku'] === $candidate['sku'])) {
                    $pairs[$variation['id']] = $id;
                    unset($free[$id]);
                    break;
                }
            }
        }
        $left = array_values($free);
        foreach ($source as $variation) {
            if (!isset($pairs[$variation['id']]) && $left !== []) {
                $pairs[$variation['id']] = array_shift($left)['id'];
            }
        }

        return $pairs;
    }

    private static function norm(string $value): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $value) ?? $value));
    }
}
