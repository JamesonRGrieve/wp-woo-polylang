# SPDX-License-Identifier: AGPL-3.0-or-later
# Copyright (C) 2026 Jameson Grieve
"""One product in two languages, sold in both, on a real WordPress with WooCommerce and Polylang.

python3 -I tests/WordPress <site url>, with WP set to the wp command.
"""

import json
import sys

from shop import Shop, Visitor, at, together

SETUP = r"""
use WooPolylang\Wp\Translations;
foreach (['en_CA', 'fr_CA'] as $locale) {
    $made = PLL()->model->languages->add(['locale' => $locale]);
    if (is_wp_error($made)) {
        fwrite(STDERR, $made->get_error_message());
        exit(1);
    }
}
echo wp_json_encode(['languages' => count(pll_languages_list())]);
"""
GOODS = r"""
use WooPolylang\Wp\Translations;
$make = static function (string $name, string $price, int $stock): int {
    $product = new WC_Product_Simple();
    $product->set_name($name);
    $product->set_regular_price($price);
    $product->set_manage_stock(true);
    $product->set_stock_quantity($stock);
    return $product->save();
};
$mug = $make('Mug', '18', 20);
$tasse = $make('Tasse', '5', 3);
Translations::link(['en' => $mug, 'fr' => $tasse]);
$last = $make('Last lamp', '30', 1);
$lampe = $make('Lampe', '30', 1);
Translations::link(['en' => $last, 'fr' => $lampe]);
$cart = (int) get_option('woocommerce_cart_page_id');
$panier = wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Panier']);
Translations::link(['en' => $cart, 'fr' => $panier]);
echo wp_json_encode(['mug' => $mug, 'tasse' => $tasse, 'last' => $last, 'lampe' => $lampe, 'panier' => $panier]);
"""


def stock(shop: Shop, *products: str) -> list[int]:
    """Count the units each language says there are, as another request reads them."""
    ids = ", ".join(str(shop.id[product]) for product in products)
    counted: list[int] = json.loads(
        shop.php(
            "echo wp_json_encode(array_map(static fn($id) => (int) wc_get_product($id)->get_stock_quantity(), "
            f"[{ids}]));"
        )
    )
    return counted


def buy(who: Visitor) -> tuple[int, object]:
    """Pay for the cart by bank transfer."""
    status, answer = who.pay()
    return status, at(answer, "order_id") if status == 200 else at(answer, "message")


def linked(shop: Shop) -> None:
    """Link two products and edit one."""
    shop.check(
        "linked, both have the first one's stock",
        passed=stock(shop, "mug", "tasse") == [20, 20],
        found=stock(shop, "mug", "tasse"),
    )
    price = shop.php(f"echo wc_get_product({shop.id['tasse']})->get_regular_price();")
    shop.check("and its price", passed=price == "18", found=price)
    shop.php(
        f"$p = wc_get_product({shop.id['tasse']}); $p->set_stock_quantity(30); $p->set_regular_price('19'); $p->save();"
    )
    shop.check(
        "an edit in French changes both",
        passed=stock(shop, "mug", "tasse") == [30, 30],
        found=stock(shop, "mug", "tasse"),
    )
    price = shop.php(f"echo wc_get_product({shop.id['mug']})->get_regular_price();")
    shop.check("the price too", passed=price == "19", found=price)


def sold(shop: Shop) -> None:
    """Sell in both languages at once."""
    job = "wc_update_product_stock({0}, 1, 'decrease');"
    jobs = [job.format(shop.id["mug"]), job.format(shop.id["tasse"])] * 4
    together([lambda code=code: shop.php(code) for code in jobs])
    shop.check(
        "eight sales at once in two languages count as eight",
        passed=stock(shop, "mug", "tasse") == [22, 22],
        found=stock(shop, "mug", "tasse"),
    )
    buyers = [shop.visitor() for _ in range(6)]
    for number, who in enumerate(buyers):
        who.add(shop.id["lampe" if number % 2 else "last"])
    results = together([lambda who=who: buy(who) for who in buyers])
    got = [answer for status, answer in results if status == 200]
    shop.check("six at once for the last one: one gets it", passed=len(got) == 1, found=results)
    shop.check(
        "and it is gone in both languages",
        passed=stock(shop, "last", "lampe") == [0, 0],
        found=stock(shop, "last", "lampe"),
    )
    states = shop.php(
        f"echo wc_get_product({shop.id['last']})->get_stock_status(), ' ',"
        f"wc_get_product({shop.id['lampe']})->get_stock_status();"
    )
    shop.check("both say so", passed=states == "outofstock outofstock", found=states)
    if got:
        shop.php(f"wc_get_order({got[0]})->update_status('cancelled');")
    shop.check(
        "cancelled, it is back in both",
        passed=stock(shop, "last", "lampe") == [1, 1],
        found=stock(shop, "last", "lampe"),
    )


def both(shop: Shop) -> None:
    """Put the last one in one cart in two languages."""
    who = shop.visitor()
    who.add(shop.id["last"])
    who.add(shop.id["lampe"])
    status, answer = who.pay()
    shop.check(
        "one cart can't have the last one twice",
        passed=status >= 400 and "in more than one language" in str(answer),
        found=answer,
    )
    key = at(who.store("cart")[1], "items", 1, "key")
    who.store("cart/remove-item", {"key": key})
    who.page(shop.id["lampe"])
    status, answer = who.pay()
    shop.check("without the second it is sold", passed=status == 200, found=answer)
    language = shop.php(f"echo wc_get_order({at(answer, 'order_id') or 0})->get_meta('_wcpl_language');")
    shop.check("the order knows its language", passed=language == "fr", found=language)


def spoken(shop: Shop) -> None:
    """Read the shop in French."""
    who = shop.visitor()
    who.add(shop.id["mug"])
    page = who.ask("/?lang=fr")[0]
    shop.check("the French shop opens", passed=page == 200, found=page)
    names = shop.php(
        "PLL()->curlang = PLL()->model->get_language('fr');"
        f"$mug = wc_get_product({shop.id['mug']});"
        "echo apply_filters('woocommerce_cart_item_product', $mug, [], '')->get_name(), ' ', wc_get_page_id('cart');"
    )
    shop.check("in French the cart shows French", passed=names == f"Tasse {shop.id['panier']}", found=names)


def main() -> int:
    """Run every check; 1 when one failed."""
    shop = Shop(sys.argv[1], SETUP)
    shop.check("the site speaks two languages", passed=shop.id["languages"] == 2, found=shop.id)
    # Polylang reads its languages when it starts.
    shop.id |= json.loads(shop.php(GOODS))
    linked(shop)
    sold(shop)
    both(shop)
    spoken(shop)
    return shop.finish("WooPolylang", "wp-woo-polylang")


if __name__ == "__main__":
    sys.exit(main())
