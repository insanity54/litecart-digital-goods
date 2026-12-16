<?php

declare(strict_types=1);

namespace LiteCartDigitalGoods\Tests;

use LiteCartDigitalGoods\Personalization;
use PHPUnit\Framework\TestCase;

final class PersonalizationTest extends TestCase
{
    public function testExtractsTheProductFormOptionKey(): void
    {
        $options = [
            Personalization::OPTION_KEY => '  Name on the card: Ada  ',
            'Other' => 'ignored',
        ];

        self::assertSame('Name on the card: Ada', Personalization::extract($options));
    }

    public function testAcceptsAlternativeKeys(): void
    {
        self::assertSame('Gift wrap', Personalization::extract(['personalization' => 'Gift wrap']));
        self::assertSame('Blue', Personalization::extract(['DG_PERSONALIZATION' => 'Blue']));
        self::assertSame('Engraved text', Personalization::extract(['custom_personalisation_field' => 'Engraved text']));
    }

    public function testFlattensArrayValues(): void
    {
        self::assertSame('Red, Gold', Personalization::extract(['personalization' => ['Red', 'Gold']]));
    }

    public function testReturnsEmptyStringWhenMissingOrBlank(): void
    {
        self::assertSame('', Personalization::extract([]));
        self::assertSame('', Personalization::extract(['personalization' => '   ']));
        self::assertSame('', Personalization::extract(['color' => 'Blue']));
        self::assertSame('', Personalization::extract(['personalization' => ['']]));
    }
}
