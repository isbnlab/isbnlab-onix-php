<?php

declare(strict_types=1);

namespace ISBNLab\Onix\Tests\Unit;

use ISBNLab\Onix\CodeList\ArrayCodeLists;
use ISBNLab\Onix\CodeList\BundledCodeLists;
use ISBNLab\Onix\CodeList\CodeLists;
use ISBNLab\Onix\CodeList\EditeurCodeLists;
use ISBNLab\Onix\CodeList\NoCodeLists;
use ISBNLab\Onix\Internal\Onix21Labels;
use ISBNLab\Onix\Model\Product;
use ISBNLab\Onix\ProductParser;
use ISBNLab\Onix\ReaderOptions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class Onix21LabelsTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function forms(): iterable
    {
        yield 'dropped: ebook' => ['DG', 'Ebook (electronic text)'];
        yield 'dropped: online' => ['DH', 'Online product'];
        yield 'reused, BR-ROM in 150' => ['DO', 'License key for a digital product'];
        yield 'narrowed to carriers in 150' => ['DA', 'Digital, format unspecified'];
        yield 'narrowed to empty in 150' => ['XJ', 'Spinner display'];
        yield 'unchanged' => ['BB', 'Hardback'];
        yield 'same meaning, 150 wording' => ['PF', 'Diary or journal'];
        yield 'unknown' => ['QQ', null];
    }

    #[DataProvider('forms')]
    public function testProductForm(string $code, ?string $label): void
    {
        $product = self::product($code, 'B102');

        self::assertSame(7, $product->productForm?->list);
        self::assertSame($code, $product->productForm->value);
        self::assertSame($label, $product->productForm->label);
        self::assertSame(7, $product->relatedProducts[0]->productForm?->list);
        self::assertSame($label, $product->relatedProducts[0]->productForm->label);
    }

    public function testEveryListedCodeIsLabelledWithItsOwnLabel(): void
    {
        foreach (Onix21Labels::LABELS[7] as $code => $label) {
            self::assertSame($label, self::product($code, 'B102')->productForm?->label);
        }
        foreach (Onix21Labels::LABELS[78] as $code => $label) {
            self::assertSame($label, self::product('BB', $code)->productFormDetails[0]->label);
        }
    }

    public function testOtherDetailsAndSchemesKeepTheirSuccessorsLabels(): void
    {
        $product = self::product('BB', 'B102');

        self::assertSame('Trade paperback (US)', $product->productFormDetails[0]->label);
        self::assertSame(26, $product->subjects[0]->scheme?->list);
        self::assertSame('BISAC Subject Heading', $product->subjects[0]->scheme->label);
    }

    public function testOnix3CodesAreNotAffected(): void
    {
        $xml = '<Product><RecordReference>r</RecordReference><DescriptiveDetail><ProductForm>DO</ProductForm><ProductFormDetail>B407</ProductFormDetail></DescriptiveDetail></Product>';
        $product = (new ProductParser())->parse($xml);

        self::assertSame('BR-ROM', $product->productForm?->label);
        self::assertSame('Head and tail bands', $product->productFormDetails[0]->label);
    }

    public function testNoCodeListsGivesNone(): void
    {
        foreach (['DG', 'DO', 'BB'] as $form) {
            $product = self::product($form, 'B407', new NoCodeLists());
            self::assertSame($form, $product->productForm?->value);
            self::assertNull($product->productForm->label);
            self::assertNull($product->productFormDetails[0]->label);
            self::assertNull($product->relatedProducts[0]->productForm?->label);
            self::assertNull($product->subjects[0]->scheme?->label);
        }
    }

    public function testOwnCodeListsCanLabelList7AndNeverGetALabelOfAnotherMeaning(): void
    {
        $lists = new ArrayCodeLists([7 => ['DG' => 'Livre numérique'], 150 => ['DO' => 'BR-ROM', 'BB' => 'Relié'], 175 => ['B407' => 'Tranchefile']]);

        self::assertSame('Livre numérique', self::product('DG', 'B407', $lists)->productForm?->label);
        self::assertSame('Relié', self::product('BB', 'B407', $lists)->productForm?->label);
        self::assertNull(self::product('DO', 'B407', $lists)->productForm?->label);
        self::assertNull(self::product('DO', 'B407', $lists)->productFormDetails[0]->label);
    }

    public function testLoadedFilesGetTheLabelsButKeepTheirOwn(): void
    {
        foreach (['json', 'xml'] as $format) {
            $lists = EditeurCodeLists::fromFile(__DIR__ . '/../Fixtures/codelists-sample.' . $format);
            self::assertSame('Ebook (electronic text)', $lists->label(7, 'DG'));
        }
        $old = EditeurCodeLists::fromJson('{"ONIXCodeTable":{"CodeList":[{"CodeListNumber":7,"Code":[{"CodeValue":"DG","CodeDescription":"From the file"}]}]}}');
        self::assertSame('From the file', $old->label(7, 'DG'));
        self::assertSame('Ebook (electronic text)', (new BundledCodeLists())->label(7, 'DG'));
    }

    private static function product(string $form, string $detail, ?CodeLists $codeLists = null): Product
    {
        $xml = <<<XML
            <Product><RecordReference>r</RecordReference><ProductForm>$form</ProductForm><ProductFormDetail>$detail</ProductFormDetail>
            <MainSubject><MainSubjectSchemeIdentifier>10</MainSubjectSchemeIdentifier><SubjectCode>FIC000000</SubjectCode></MainSubject>
            <RelatedProduct><RelationCode>13</RelationCode><ISBN>123456789X</ISBN><ProductForm>$form</ProductForm></RelatedProduct></Product>
            XML;

        return (new ProductParser(new ReaderOptions(codeLists: $codeLists ?? new BundledCodeLists())))->parse($xml);
    }
}
