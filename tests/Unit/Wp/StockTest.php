<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WooPolylang\Tests\Unit\Wp;

use WooPolylang\Wp\Stock;
use WooPolylang\Wp\Translations;

final class StockTest extends ShopTestCase
{
    private int $mug = 0;
    private int $tasse = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mug = self::product('Mug', '18', 5);
        $this->tasse = self::product('Tasse', '5', 3);
        Translations::link(['en' => $this->mug, 'fr' => $this->tasse]);
    }

    /** @return array{int, int} */
    private function left(): array
    {
        return [(int) self::read($this->mug)->get_stock_quantity(), (int) self::read($this->tasse)->get_stock_quantity()];
    }

    public function testBothLanguagesHaveOneStock(): void
    {
        self::assertSame([5, 5], $this->left());
        self::assertSame('18', self::read($this->tasse)->get_regular_price());
        wc_update_product_stock($this->tasse, 2, 'decrease');
        self::assertSame([3, 3], $this->left());

        $mug = self::read($this->mug);
        $mug->set_stock_quantity(0);
        $mug->save();
        self::assertSame([0, 0], $this->left());
        self::assertSame('outofstock', self::read($this->tasse)->get_stock_status());
    }

    public function testAnOldCopyDoesNotUndoASale(): void
    {
        self::database()->query('UPDATE ' . self::database()->postmeta . " SET meta_value = '2' WHERE post_id = {$this->mug} AND meta_key = '_stock'");
        wp_cache_flush();
        Stock::copy($this->mug, $this->tasse);

        self::assertSame([2, 2], $this->left());
    }

    public function testHoldsCountInEveryLanguage(): void
    {
        $sql = Stock::held("SELECT 1 WHERE stock_table.`product_id` = {$this->tasse} AND 1", $this->tasse);

        self::assertSame("SELECT 1 WHERE stock_table.`product_id` IN ({$this->mug}, {$this->tasse}) AND 1", $sql);
    }

    public function testOneCartInTwoLanguages(): void
    {
        self::cart()->add_to_cart($this->mug, 3);
        self::cart()->add_to_cart($this->tasse, 3);
        self::assertStringContainsString('in more than one language', (string) self::order());
        self::cart()->set_quantity((string) array_key_first(self::cart()->get_cart()), 2);
        self::assertInstanceOf(\WC_Order::class, self::order());
    }

    public function testABlockOrderIsInTheLanguageOfTheLastPage(): void
    {
        $language = PLL()->curlang;
        PLL()->curlang = null; // as in the Store API
        $order = new \WC_Order();
        $_COOKIE['pll_language'] = 'fr';
        do_action('woocommerce_store_api_checkout_update_order_meta', $order);
        self::assertSame('fr', $order->get_meta('_wcpl_language'));

        $other = new \WC_Order();
        $_COOKIE['pll_language'] = 'xx';
        do_action('woocommerce_store_api_checkout_update_order_meta', $other);
        self::assertSame('', $other->get_meta('_wcpl_language'), 'no such language');
        unset($_COOKIE['pll_language']);
        PLL()->curlang = $language;
    }

    private static function database(): \wpdb
    {
        /** @var \wpdb $wpdb */
        global $wpdb;

        return $wpdb;
    }
}
