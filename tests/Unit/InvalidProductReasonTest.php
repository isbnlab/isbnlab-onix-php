<?php

declare(strict_types=1);

namespace ISBNLab\Onix\Tests\Unit;

use ISBNLab\Onix\CodeList\CodeLists;
use ISBNLab\Onix\Exception\InvalidProductException;
use ISBNLab\Onix\InvalidProductReason;
use ISBNLab\Onix\OnixReader;
use ISBNLab\Onix\ProductError;
use ISBNLab\Onix\ProductParser;
use ISBNLab\Onix\ReaderOptions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class InvalidProductReasonTest extends TestCase
{
    /**
     * @return iterable<string, array{string, InvalidProductReason}>
     */
    public static function badXml(): iterable
    {
        yield 'empty' => ['', InvalidProductReason::MalformedXml];
        yield 'truncated' => ['<Product><RecordReference>r</RecordReference>', InvalidProductReason::MalformedXml];
        yield 'no product' => ['<ONIXMessage release="3.0"><Header/></ONIXMessage>', InvalidProductReason::NoProduct];
        yield 'no identifier' => ['<Product><NotificationType>03</NotificationType></Product>', InvalidProductReason::NoIdentifier];
        yield 'empty reference' => ['<Product><RecordReference> </RecordReference></Product>', InvalidProductReason::NoIdentifier];
    }

    #[DataProvider('badXml')]
    public function testReason(string $xml, InvalidProductReason $reason): void
    {
        try {
            (new ProductParser())->parse($xml);
            self::fail('Expected an exception');
        } catch (InvalidProductException $e) {
            self::assertSame($reason, $e->reason);
            self::assertSame($reason, $e->error?->reason);
        }
    }

    public function testMappingFailed(): void
    {
        $codeLists = new class implements CodeLists {
            public function label(int $list, string $value): ?string
            {
                throw new RuntimeException('broken lists');
            }

            public function issue(): ?int
            {
                return null;
            }
        };
        try {
            (new ProductParser(new ReaderOptions(codeLists: $codeLists)))->parse('<Product><RecordReference>r</RecordReference><NotificationType>03</NotificationType></Product>');
            self::fail('Expected an exception');
        } catch (InvalidProductException $e) {
            self::assertSame(InvalidProductReason::MappingFailed, $e->reason);
            self::assertSame(InvalidProductReason::MappingFailed, $e->error?->reason);
            self::assertSame('broken lists', $e->getPrevious()?->getMessage());
        }
    }

    public function testReaderReportsTheReason(): void
    {
        $reader = OnixReader::open(__DIR__ . '/../Fixtures/onix30-problems.xml');
        iterator_to_array($reader);

        self::assertSame(InvalidProductReason::NoIdentifier, $reader->errors()[0]->reason);
    }

    public function testOldConstructorCallsStillWork(): void
    {
        self::assertNull((new ProductError(1, null, 'm', '<x/>'))->reason);
        self::assertNull((new InvalidProductException('m'))->reason);
    }
}
