<?php

declare(strict_types=1);

namespace ISBNLab\Onix\Tests\Unit;

use ISBNLab\Onix\Internal\EntityFixer;
use ISBNLab\Onix\OnixReader;
use ISBNLab\Onix\ProductParser;
use ISBNLab\Onix\ReaderOptions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EntityFixerTest extends TestCase
{
    public function testRewritesHtmlEntitiesAndLeavesXmlOnes(): void
    {
        self::assertSame('caf&#233; &amp; &lt;b&gt; &#8212; &#169; &#38; &#x26;', EntityFixer::fix('caf&eacute; &amp; &lt;b&gt; &mdash; &copy; &#38; &#x26;'));
        self::assertSame('&amp;bogus;', EntityFixer::fix('&bogus;'));
        self::assertSame('no entities', EntityFixer::fix('no entities'));
    }

    public function testEntitiesSplitAcrossReadChunksAreRepaired(): void
    {
        // Place an entity across every offset around PHP's 8192-byte stream chunk.
        $file = sys_get_temp_dir() . '/isbnlab-onix-chunk-' . getmypid() . '.xml';
        $products = '';
        for ($i = 0; $i < 400; ++$i) {
            $products .= '<Product><RecordReference>r' . $i . '</RecordReference><DescriptiveDetail><TitleDetail><TitleType>01</TitleType><TitleElement><TitleElementLevel>01</TitleElementLevel><TitleText>' . str_repeat('x', $i % 13) . '&eacute;&mdash;</TitleText></TitleElement></TitleDetail></DescriptiveDetail></Product>';
        }
        file_put_contents($file, '<ONIXMessage release="3.0">' . $products . '</ONIXMessage>');

        try {
            $reader = OnixReader::open($file);
            $count = 0;
            foreach ($reader as $index => $product) {
                ++$count;
                self::assertStringEndsWith('é—', (string) $product->title(), 'product ' . $index);
            }
            self::assertSame(400, $count);
            self::assertSame(0, $reader->errorCount());
        } finally {
            unlink($file);
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function documents(): iterable
    {
        yield 'aliases' => ['&ldquo;a&rdquo; &lsquo;b&rsquo; &frac12; &hellip; &fjlig;', '&#8220;a&#8221; &#8216;b&#8217; &#189; &#8230; &#102;&#106;'];
        yield 'longest name' => ['&CounterClockwiseContourIntegral;', '&#8755;'];
        yield 'XML names' => ['&amp;&lt;&gt;&quot;&apos;&#38;&#x26;', '&amp;&lt;&gt;&quot;&apos;&#38;&#x26;'];
        yield 'unknown names' => ['&bogus; &x; &x_y; &x-y.z; &é; &ldquo1;', '&amp;bogus; &amp;x; &amp;x_y; &amp;x-y.z; &amp;é; &amp;ldquo1;'];
        yield 'bare ampersands' => ['a & b &c d &; &', 'a & b &c d &; &'];
        yield 'unfinished name' => ['a &hellip', 'a &hellip'];
        yield 'overlong name' => ['&' . str_repeat('n', 100) . ';&ldquo;', '&amp;' . str_repeat('n', 100) . ';&#8220;'];
        yield 'CDATA' => ['&ldquo;<![CDATA[&ldquo;&bogus;]] ]>&amp;]]]>&ldquo;', '&#8220;<![CDATA[&ldquo;&bogus;]] ]>&amp;]]]>&#8220;'];
        yield 'empty sections' => ['<![CDATA[]]>&ldquo;<!---->&ldquo;', '<![CDATA[]]>&#8220;<!---->&#8220;'];
        yield 'comment' => ['<!-- &ldquo; <![CDATA[ -- > -->&ldquo;', '<!-- &ldquo; <![CDATA[ -- > -->&#8220;'];
        yield 'comment needs its own dashes' => ['<!-->&ldquo;-->&ldquo;', '<!-->&ldquo;-->&#8220;'];
        yield 'CDATA holding a comment' => ['<![CDATA[<!-- ]]>&ldquo;', '<![CDATA[<!-- ]]>&#8220;'];
        yield 'processing instruction' => ['<?p <!-- &ldquo; <![CDATA[ ?>&ldquo;', '<?p <!-- &ldquo; <![CDATA[ ?>&#8220;'];
        yield 'near openers' => ['<!-&ldquo;<![CDATA&ldquo;<b a="&ldquo;">&ldquo;</b>', '<!-&#8220;<![CDATA&#8220;<b a="&#8220;">&#8220;</b>'];
        yield 'markers in DTD values' => [
            '<!DOCTYPE a [<!ENTITY p "<![CDATA["><!ENTITY q \'<!-- "]>\'><!-- it\'s " ]> --><?p "]> ?>]><a>&p;&ldquo;</a>',
            '<!DOCTYPE a [<!ENTITY p "<![CDATA["><!ENTITY q \'<!-- "]>\'><!-- it\'s " ]> --><?p "]> ?>]><a>&amp;p;&#8220;</a>',
        ];
        yield 'DOCTYPE without a subset' => ['<!DOCTYPE a SYSTEM "x>[y"><a>\'<![CDATA[&ldquo;]]>&ldquo;</a>', '<!DOCTYPE a SYSTEM "x>[y"><a>\'<![CDATA[&ldquo;]]>&#8220;</a>'];
        yield 'unfinished CDATA' => ['<![CDATA[&ldquo;]]', '<![CDATA[&ldquo;]]'];
        yield 'unfinished opener' => ['&ldquo;<![CDA', '&#8220;<![CDA'];
    }

    #[DataProvider('documents')]
    public function testEveryPieceSizeGivesTheSameResult(string $xml, string $expected): void
    {
        self::assertSame($expected, EntityFixer::fix($xml));
        for ($size = 1; $size <= \strlen($xml); ++$size) {
            $fixer = new EntityFixer();
            $out = '';
            foreach (str_split($xml, $size) as $piece) {
                $out .= $fixer->write($piece);
            }
            self::assertSame($expected, $out . $fixer->write('', true), 'pieces of ' . $size);
        }
    }

    public function testEveryNameHtmlKnowsIsConverted(): void
    {
        foreach (get_html_translation_table(\HTML_ENTITIES, \ENT_QUOTES | \ENT_HTML5, 'UTF-8') as $character => $entity) {
            self::assertSame($character, html_entity_decode(EntityFixer::fix($entity), \ENT_QUOTES | \ENT_HTML5, 'UTF-8'), $entity);
        }
    }

    public function testCdataAndEntitiesCutByFileChunks(): void
    {
        $file = sys_get_temp_dir() . '/isbnlab-onix-cdata-' . getmypid() . '.xml';
        $products = '';
        for ($i = 0; $i < 1500; ++$i) {
            $products .= '<Product><!-- &bogus; --><RecordReference>' . str_repeat('x', $i % 17) . '&ldquo;<![CDATA[&ldquo;]]>&frac12;</RecordReference></Product>';
        }
        file_put_contents($file, '<ONIXMessage release="3.0">' . $products . '</ONIXMessage>');

        try {
            $reader = OnixReader::open($file);
            $count = 0;
            foreach ($reader as $product) {
                self::assertSame(str_repeat('x', $count % 17) . '“&ldquo;½', $product->recordReference);
                ++$count;
            }
            self::assertSame(1500, $count);
            self::assertSame(0, $reader->errorCount());
        } finally {
            unlink($file);
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function declaredEntities(): iterable
    {
        foreach (['x', 'xy', 'x_y', 'x-y', 'é', 'hellip', str_repeat('n', 40), str_repeat('n', 200)] as $name) {
            foreach (['', '<![CDATA[a]]>', '<?p <!-- ?>', '<?p <![CDATA[ ?>', '<!-- <![CDATA[ -->'] as $before) {
                yield $before . ' ' . $name => [$name, $before];
            }
        }
    }

    #[DataProvider('declaredEntities')]
    public function testDeclaredEntitiesAreNeverExpanded(string $name, string $before): void
    {
        $xml = '<!DOCTYPE Product [<!ENTITY c "<![CDATA["><!ENTITY d \'<!--\'><!ENTITY ' . $name . ' "SECRET">]>'
            . '<Product><RecordReference>a' . $before . '&' . $name . ';b</RecordReference></Product>';

        $references = [(new ProductParser())->parse($xml)->recordReference];
        foreach (OnixReader::fromString($xml) as $product) {
            $references[] = $product->recordReference;
        }

        self::assertCount(2, $references);
        foreach ($references as $reference) {
            self::assertIsString($reference);
            self::assertStringNotContainsString('SECRET', $reference);
            self::assertStringEndsWith('hellip' === $name ? '…b' : '&' . $name . ';b', $reference);
        }
    }

    public function testDeclaredEntitiesAreNotExpandedInUtf16OrWithoutTheFixer(): void
    {
        $xml = '<!DOCTYPE Product [<!ENTITY xy "SECRET">]><Product><RecordReference datestamp="&xy;">a&xy;b</RecordReference><NotificationType><b>&xy;</b></NotificationType></Product>';
        $utf16 = "\xFF\xFE" . implode('', array_map(static fn(string $c): string => $c . "\0", str_split($xml)));

        self::assertSame('a&xy;b', (new ProductParser())->parse($utf16)->recordReference);
        $product = (new ProductParser(new ReaderOptions(fixEntities: false)))->parse($xml);
        self::assertSame('a&xy;b', $product->recordReference);
        self::assertStringNotContainsString('SECRET', serialize([$product->recordReference, $product->warnings]));
    }
}
