<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
//
// The Polylang functions this plugin calls (Polylang 3.x's public API, includes/api.php), for static analysis
// only: the plugin calls them only once Polylang is active. Signatures follow Polylang's own docblocks.

/** The name of the cookie that remembers the visitor's language. */
const PLL_COOKIE = 'pll_language';

/**
 * @param array<string, mixed> $args
 * @return list<string>|list<mixed>
 */
function pll_languages_list($args = [])
{
}

/** @return string|false */
function pll_default_language($field = 'slug')
{
}

/** @return string|false */
function pll_current_language($field = 'slug')
{
}

/** @return string|false */
function pll_get_post_language(int $post_id, string $field = 'slug')
{
}

/** @return string|false */
function pll_get_term_language(int $term_id, string $field = 'slug')
{
}

function pll_set_post_language(int $id, string $lang): bool
{
}

function pll_set_term_language(int $id, string $lang): bool
{
}

/** @param array<string, int> $arr */
function pll_save_post_translations(array $arr): array
{
}

/** @param array<string, int> $arr */
function pll_save_term_translations(array $arr): array
{
}

/** @return array<string, int> */
function pll_get_post_translations(int $post_id): array
{
}

/** @return array<string, int> */
function pll_get_term_translations(int $term_id): array
{
}

/** @return int|false|null */
function pll_get_post(int $post_id, string $lang = '')
{
}

/** @return int|false|null */
function pll_get_term(int $term_id, string $lang = '')
{
}

/** @return bool */
function pll_is_translated_post_type(string $post_type)
{
}

/** @return bool */
function pll_is_translated_taxonomy(string $taxonomy)
{
}
