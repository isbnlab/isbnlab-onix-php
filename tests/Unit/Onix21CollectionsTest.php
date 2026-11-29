<?php

declare(strict_types=1);

namespace ISBNLab\Onix\Tests\Unit;

use ISBNLab\Onix\Exception\InvalidProductException;
use ISBNLab\Onix\InvalidProductReason;
use ISBNLab\Onix\Model\Identifier;
use ISBNLab\Onix\Model\Product;
use ISBNLab\Onix\OnixVersion;
use ISBNLab\Onix\ProductParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class Onix21CollectionsTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string|null, string|null}>
     */
    public static function collections(): iterable
    {
        $title = '<Title><TitleType>01</TitleType><TitlePrefix>The</TitlePrefix><TitleWithoutPrefix>Box</TitleWithoutPrefix></Title>';
        yield 'set named in Title' => ["<Set>$title<ItemNumberWithinSet>2</ItemNumberWithinSet></Set>", 'The Box', '2'];
        yield 'set, SetPartNumber' => ["<Set>$title<SetPartNumber>3</SetPartNumber></Set>", 'The Box', '3'];
        yield 'set, no number' => ["<Set>$title</Set>", 'The Box', null];
        yield 'set with both names' => ["<Set><TitleOfSet>Bare</TitleOfSet>$title</Set>", 'Bare', null];
        yield 'set, number only' => ['<Set><ItemNumberWithinSet>2</ItemNumberWithinSet></Set>', null, '2'];
        yield 'set, short tags' => ['<set><title><b202>01</b202><b203>Box</b203></title><b026>2</b026></set>', 'Box', '2'];
        yield 'empty set' => ['<Set/>', null, null];
        yield 'series named in Title' => ["<Series>$title<NumberWithinSeries>4</NumberWithinSeries></Series>", 'The Box', '4'];
        yield 'series, number only' => ['<Series><NumberWithinSeries>4</NumberWithinSeries></Series>', null, '4'];
    }

    #[DataProvider('collections')]
    public function testTitleAndNumber(string $xml, ?string $title, ?string $number): void
    {
        $collection = self::parse($xml)->collections[0];

        self::assertSame($title, $collection->title());
        self::assertSame($number, $collection->partNumber());
    }

    public function testTitleCompositeKeepsItsYearOfAnnualBesideTheNumber(): void
    {
        $element = self::parse('<Series><Title><TitleText>Annual</TitleText><YearOfAnnual>2005</YearOfAnnual></Title><NumberWithinSeries>4</NumberWithinSeries></Series>')->collections[0]->titles[0]->elements[0];

        self::assertSame('4', $element->partNumber);
        self::assertSame('2005', $element->yearOfAnnual);
    }

    public function testNothingIsInventedForAnEmptySet(): void
    {
        self::assertSame([], self::parse('<Set/>')->collections[0]->titles);
    }

    public function testSetIdentifiers(): void
    {
        $set = self::parse('<Set><ProductIdentifier><ProductIDType>02</ProductIDType><IDValue>123456789X</IDValue></ProductIdentifier><ISBN>123456789X</ISBN><EAN13>9781234567897</EAN13></Set>')->collections[0];

        self::assertSame(['02:123456789X', '03:9781234567897'], self::ids($set->identifiers));
    }

    public function testSeriesIssn(): void
    {
        $series = self::parse('<Series><SeriesISSN>12345678</SeriesISSN></Series>')->collections[0];
        self::assertSame(['02:12345678'], self::ids($series->identifiers));
        self::assertSame(13, $series->identifiers[0]->type?->list);
        self::assertSame('ISSN', $series->identifiers[0]->type->label);

        $both = '<Series><SeriesIdentifier><SeriesIDType>02</SeriesIDType><IDValue>12345678</IDValue></SeriesIdentifier><SeriesISSN>12345678</SeriesISSN></Series>';
        self::assertSame(['02:12345678'], self::ids(self::parse($both)->collections[0]->identifiers));
    }

    public function testNoSeries(): void
    {
        self::assertTrue(self::parse('<NoSeries/>')->noCollection);
        self::assertTrue(self::parse('<n338/>')->noCollection);
        self::assertFalse(self::parse('')->noCollection);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function bareIdentifiers(): iterable
    {
        yield 'publisher product no' => ['PublisherProductNo', '01'];
        yield 'ISBN' => ['ISBN', '02'];
        yield 'EAN13' => ['EAN13', '03'];
        yield 'UPC' => ['UPC', '04'];
        yield 'ISMN' => ['ISMN', '05'];
        yield 'DOI' => ['DOI', '06'];
    }

    #[DataProvider('bareIdentifiers')]
    public function testABareIdentifierIdentifiesAProduct(string $element, string $type): void
    {
        $product = (new ProductParser())->parse("<Product><$element>X1</$element></Product>");

        self::assertSame(OnixVersion::V21, $product->version);
        self::assertSame(["$type:X1"], self::ids($product->identifiers));
    }

    public function testAnEmptyOrOnix3LegacyIdentifierDoesNot(): void
    {
        foreach (['<UPC> </UPC>', '<UPC>X1</UPC><DescriptiveDetail/>'] as $content) {
            try {
                (new ProductParser())->parse("<Product>$content</Product>");
                self::fail('Expected an exception');
            } catch (InvalidProductException $e) {
                self::assertSame(InvalidProductReason::NoIdentifier, $e->reason);
            }
        }
    }

    /**
     * @param list<Identifier> $identifiers
     *
     * @return list<string>
     */
    private static function ids(array $identifiers): array
    {
        return array_map(static fn(Identifier $id): string => $id->type . ':' . $id->value, $identifiers);
    }

    private static function parse(string $content): Product
    {
        return (new ProductParser())->parse("<Product><RecordReference>r</RecordReference><DistinctiveTitle>T</DistinctiveTitle>$content</Product>");
    }
}
