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

    public function testShortToReferenceIsTheWholeMap(): void
    {
        $map = TagName::shortToReference();

        self::assertGreaterThan(700, \count($map));
        self::assertSame('RecordReference', $map['a001']);
        self::assertSame('ONIXMessage', $map['ONIXmessage']);
        self::assertSame('Set', $map['set'], 'ONIX 2.1 names are included');
        self::assertSame('DescriptiveDetail', $map['descriptivedetail'], 'ONIX 3.0 names are included');
        foreach ($map as $short => $reference) {
            self::assertSame($reference, TagName::toReference($short));
            self::assertSame($reference, TagName::toReference($reference));
        }
    }
}
