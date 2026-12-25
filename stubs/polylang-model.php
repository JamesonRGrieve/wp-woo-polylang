<?php

// SPDX-License-Identifier: AGPL-3.0-or-later
//
// What the tests need of Polylang's model to give a site its languages, for static analysis only.

namespace WP_Syntex\Polylang\Model {
    class Languages
    {
        /** @param array<string, mixed> $args */
        public function add($args): true|\WP_Error {}
    }
}

namespace {
    class PLL_Model
    {
        public \WP_Syntex\Polylang\Model\Languages $languages;
    }

    class PLL_Base
    {
        public PLL_Model $model;
        public ?object $curlang;
    }

    function PLL(): PLL_Base {}
}
