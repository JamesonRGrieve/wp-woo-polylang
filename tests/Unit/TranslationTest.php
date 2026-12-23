<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WooPolylang\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WooPolylang\Languages;
use WooPolylang\Shared;
use WooPolylang\VariationPairing;

final class TranslationTest extends TestCase
{
    public function testMatchesSlugsLocalesAndPrimaryLanguages(): void
    {
        $site = new Languages([
            ['slug' => 'en', 'locale' => 'en_CA'],
            ['slug' => 'fr', 'locale' => 'fr_CA'],
            ['slug' => 'pt', 'locale' => 'pt_BR'],
        ]);

        self::assertSame('fr', $site->match('fr'));
        self::assertSame('fr', $site->match('fr-CA'));
        self::assertSame('fr', $site->match('FR_fr'), 'same primary language');
        self::assertSame('en', $site->match(' en-US '));
        self::assertSame('pt', $site->match('pt'));
        self::assertNull($site->match('de'));
        self::assertNull($site->match(''));
    }

    public function testPairsVariationsByTranslatedAttributesThenSkuThenOrder(): void
    {
        $source = [
            ['id' => 11, 'sku' => '', 'attributes' => ['pa_colour' => 'red', 'size' => 'Large']],
            ['id' => 12, 'sku' => 'MUG-BLU', 'attributes' => ['pa_colour' => 'blue', 'size' => 'Large']],
            ['id' => 13, 'sku' => '', 'attributes' => ['pa_colour' => 'green', 'size' => 'Small']],
        ];
        $target = [
            ['id' => 23, 'sku' => '', 'attributes' => ['pa_colour' => 'vert-x', 'size' => 'Petit']],
            ['id' => 22, 'sku' => 'MUG-BLU', 'attributes' => ['pa_colour' => 'bleu', 'size' => 'Grand']],
            ['id' => 21, 'sku' => '', 'attributes' => ['size' => 'large', 'pa_colour' => 'rouge']],
        ];
        $terms = ['red' => 'rouge', 'blue' => 'bleu', 'green' => 'vert'];
        $translate = static fn(string $name, string $value): string => str_starts_with($name, 'pa_') ? ($terms[$value] ?? $value) : $value;

        self::assertSame([11 => 21, 12 => 22, 13 => 23], VariationPairing::pair($source, $target, $translate));
    }

    public function testSharedChangesAreOnlyTheSharedPropsThatDiffer(): void
    {
        self::assertSame(
            ['regular_price' => '12.00', 'stock_quantity' => 4],
            Shared::changes(
                ['regular_price' => '12.00', 'stock_quantity' => 4, 'sku' => 'A', 'name' => 'Mug'],
                ['regular_price' => '10.00', 'stock_quantity' => 5, 'sku' => 'A', 'name' => 'Tasse'],
            ),
        );
    }
}
