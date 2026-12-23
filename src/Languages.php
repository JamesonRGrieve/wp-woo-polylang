<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WooPolylang;

/**
 * Matches a language code from a source store (a Polylang slug like `fr`, a locale like `fr_CA`, or a BCP 47 tag
 * like `fr-CA`) to one of the site's languages. Exact matches win: slug, then locale; then the first language
 * whose primary subtag is the same (`fr-BE` → the site's `fr_FR` when it has no Belgian French).
 */
final class Languages
{
    /** @param list<array{slug: string, locale: string}> $languages the site's languages, in Polylang's order */
    public function __construct(private readonly array $languages) {}

    /** The matching language's slug, or null when the site has none in that language. */
    public function match(string $code): ?string
    {
        $wanted = self::normalise($code);
        if ($wanted === '') {
            return null;
        }
        foreach ($this->languages as $language) {
            if (strtolower($language['slug']) === $wanted) {
                return $language['slug'];
            }
        }
        foreach ($this->languages as $language) {
            if (self::normalise($language['locale']) === $wanted) {
                return $language['slug'];
            }
        }
        $primary = explode('_', $wanted)[0];
        foreach ($this->languages as $language) {
            if (explode('_', self::normalise($language['locale']))[0] === $primary || strtolower($language['slug']) === $primary) {
                return $language['slug'];
            }
        }

        return null;
    }

    /** `fr-CA`, `FR_ca` and ` fr_CA ` all become `fr_ca`. */
    public static function normalise(string $code): string
    {
        return strtolower(str_replace('-', '_', trim($code)));
    }
}
