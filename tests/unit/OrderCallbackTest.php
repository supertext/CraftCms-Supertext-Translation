<?php

namespace supertext\crafttranslation\tests\unit;

use PHPUnit\Framework\TestCase;
use supertext\crafttranslation\api\OrderCallback;
use supertext\crafttranslation\sdk\Files\FileJob;
use supertext\crafttranslation\sdk\Files\FileSegment;
use supertext\crafttranslation\sdk\Files\TranslationFiles;

/** ReferenceData and the callback of professional translation orders (api/OrderCallback). */
final class OrderCallbackTest extends TestCase
{
    private const UID = '0b0f6b53-3f6e-4f1c-9f0e-1b2c3d4e5f60';

    public function testAValidReferenceReturnsTheOrderUid(): void
    {
        $reference = OrderCallback::reference(self::UID, 'secret');

        self::assertMatchesRegularExpression('/^craft-order:' . self::UID . ':[0-9a-f]{64}$/', $reference);
        self::assertSame(self::UID, OrderCallback::verify($reference, 'secret'));
    }

    public function testForgedReferencesAreRejected(): void
    {
        $reference = OrderCallback::reference(self::UID, 'secret');

        self::assertNull(OrderCallback::verify($reference, 'other secret'));
        self::assertNull(OrderCallback::verify(str_replace(self::UID, '1b0f6b53-3f6e-4f1c-9f0e-1b2c3d4e5f60', $reference), 'secret'));
        self::assertNull(OrderCallback::verify(substr($reference, 0, -1) . '0', 'secret'));
        self::assertNull(OrderCallback::verify('', 'secret'));
        self::assertNull(OrderCallback::verify('42:de:abc', 'secret'));
        self::assertNull(OrderCallback::verify($reference, ''));
    }

    public function testReadsOneOrderOrAList(): void
    {
        self::assertSame(['reference' => 'ref', 'orderIds' => [7], 'status' => 'Completed'], OrderCallback::read(['Id' => 7, 'ReferenceData' => 'ref', 'Status' => 'Completed']));
        self::assertSame(['reference' => 'ref', 'orderIds' => [7, 8], 'status' => 'Completed'], OrderCallback::read([['Id' => 7, 'ReferenceData' => 'ref', 'Status' => 'Completed'], ['Id' => 8]]));
        self::assertSame(['reference' => '', 'orderIds' => [], 'status' => ''], OrderCallback::read('nonsense'));
    }

    public function testKeepsAReturnedFileWithItsMetadata(): void
    {
        $original = $this->file('Hello');
        $translated = str_replace('>Hello<', '>Hallo<', $original);

        self::assertSame($translated, OrderCallback::restoreHead($original, $translated));
    }

    public function testPutsTheBodyOfAFileWithoutMetadataIntoTheUploadedHead(): void
    {
        $original = $this->file('Hello');
        preg_match('/<body\b[^>]*>(.*)<\/body>/is', str_replace('>Hello<', '>Hallo<', $original), $body);
        $stripped = "<!DOCTYPE html><html><head><meta charset=\"utf-8\"></head><body>{$body[1]}</body></html>";

        $restored = OrderCallback::restoreHead($original, $stripped);

        $files = TranslationFiles::read($restored);
        self::assertSame('entry:5:site-1:site-2', $files[0]->reference);
        $imported = TranslationFiles::importTranslations($files[0], [new FileSegment('5.title', 'Hello', false)]);
        self::assertSame('Hallo', $imported[0]->text);
    }

    private function file(string $title): string
    {
        return TranslationFiles::exportHtml(new FileJob('CraftCms-Supertext-Translation', 'entry:5:site-1:site-2', 'en', 'de-CH', [new FileSegment('5.title', $title, false)]));
    }
}
