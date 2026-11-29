<?php

declare(strict_types=1);

namespace ISBNLab\Onix\Tests\Unit;

use ISBNLab\Onix\Model\CollectionKind;
use ISBNLab\Onix\Model\Product;
use ISBNLab\Onix\ProductParser;
use PHPUnit\Framework\TestCase;

final class CollectionKindTest extends TestCase
{
    private const SET = '<Set><TitleOfSet>Boxed Set</TitleOfSet><ItemNumberWithinSet>1</ItemNumberWithinSet></Set>';

    private const SERIES = '<Series><TitleOfSeries>A Series</TitleOfSeries><NumberWithinSeries>4</NumberWithinSeries></Series>';

    public function testSetIsNotASeries(): void
    {
        $product = self::parse(self::SET);

        self::assertNull($product->series());
        self::assertCount(1, $product->collections);
        self::assertSame(CollectionKind::Set, $product->collections[0]->kind);
        self::assertTrue($product->collections[0]->isSet());
        self::assertNull($product->collections[0]->type);
        self::assertSame('Boxed Set', $product->collections[0]->title());
        self::assertSame('1', $product->collections[0]->partNumber());
    }

    public function testSeriesComesFirstAndIsTheSeries(): void
    {
        $product = self::parse(self::SET . self::SERIES);

        self::assertSame(['A Series', 'Boxed Set'], array_map(static fn($c): ?string => $c->title(), $product->collections));
        self::assertSame(CollectionKind::Series, $product->collections[0]->kind);
        self::assertFalse($product->collections[0]->isSet());
        self::assertSame($product->collections[0], $product->series());
    }

    public function testShortTags(): void
    {
        $product = self::parse('<set><b023>Boxed Set</b023></set>', 'a001');

        self::assertTrue($product->collections[0]->isSet());
        self::assertSame('Boxed Set', $product->collections[0]->title());
        self::assertNull($product->series());
    }

    public function testOnix3CollectionsAreCollections(): void
    {
        $product = self::parse('<DescriptiveDetail><Collection><CollectionType>20</CollectionType></Collection><Collection><CollectionType>10</CollectionType></Collection></DescriptiveDetail>');

        self::assertSame([CollectionKind::Collection, CollectionKind::Collection], array_map(static fn($c): CollectionKind => $c->kind, $product->collections));
        self::assertSame('10', $product->series()?->type?->value);
    }

    private static function parse(string $content, string $reference = 'RecordReference'): Product
    {
        // The title makes a product with nothing but a Set recognisable as ONIX 2.1.
        $title = str_contains($content, 'DescriptiveDetail') ? '' : '<DistinctiveTitle>T</DistinctiveTitle>';

        return (new ProductParser())->parse("<Product><$reference>r</$reference>$title$content</Product>");
    }
}
