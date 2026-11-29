<?php

declare(strict_types=1);

namespace ISBNLab\Onix\Tests\Unit;

use ISBNLab\Onix\TagName;
use PHPUnit\Framework\TestCase;

final class TagNameTest extends TestCase
{
    public function testToReference(): void
    {
        self::assertSame('RecordReference', TagName::toReference('a001'));
        self::assertSame('Product', TagName::toReference('product'));
        self::assertSame('ONIXMessage', TagName::toReference('ONIXmessage'));
        self::assertSame('RecordReference', TagName::toReference('RecordReference'));
        self::assertSame('VendorElement', TagName::toReference('VendorElement'));
        self::assertSame('A001', TagName::toReference('A001'), 'names are case-sensitive');
        self::assertSame('', TagName::toReference(''));
    }
}
