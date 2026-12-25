<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

/* Run by `bootstrap.php` in a process of its own: Polylang starts differently on a site that has its languages. */

const PLL_ADMIN = true;
/** @var list<string> $argv */
$content = $argv[1];
require __DIR__ . '/wordpress.php';

foreach (['en_CA', 'fr_CA'] as $locale) {
    $made = PLL()->model->languages->add(['locale' => $locale]);
    if (is_wp_error($made)) {
        throw new RuntimeException($made->get_error_message());
    }
}
