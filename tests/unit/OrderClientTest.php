<?php

namespace supertext\crafttranslation\tests\unit;

use PHPUnit\Framework\TestCase;
use supertext\crafttranslation\api\OrderClient;
use supertext\crafttranslation\api\SupertextException;

/** Supertext's order API for professional translation (api/OrderClient). */
final class OrderClientTest extends TestCase
{
    /** @var list<array{method: string, url: string, headers: array<string, string>, body: ?string}> */
    private array $calls = [];

    /** @param callable(string, string, ?string): array{status: int, body: string} $handler */
    private function client(callable $handler, string $email = 'shop@example.com', string $key = 'order-key'): OrderClient
    {
        $transport = function (string $method, string $url, array $headers, ?string $body) use ($handler): array {
            $this->calls[] = compact('method', 'url', 'headers', 'body');

            return $handler($method, $url, $body) + ['headers' => []];
        };

        return new OrderClient($email, $key, 'https://order.test/', $transport, 'de-CH,de;q=0.9', 'CraftCms-Supertext-Translation/1.5.0');
    }

    public function testSendsBasicAuthAndTheUsersLanguage(): void
    {
        $client = $this->client(static fn() => ['status' => 200, 'body' => '[{"OrderTypeConfigurationId":166,"OrderTypeId":54,"Name":"Übersetzung BASIC","ShortDescription":"Für allgemeine Texte"}]']);

        $types = $client->orderTypes(46);

        self::assertSame([['id' => 166, 'orderTypeId' => 54, 'name' => 'Übersetzung BASIC', 'description' => 'Für allgemeine Texte']], $types);
        self::assertSame('GET', $this->calls[0]['method']);
        self::assertSame('https://order.test/api/v1/util/ordertype/46', $this->calls[0]['url']);
        self::assertSame('Basic ' . base64_encode('shop@example.com:order-key'), $this->calls[0]['headers']['Authorization']);
        self::assertSame('de-CH,de;q=0.9', $this->calls[0]['headers']['Accept-Language']);
    }

    public function testTheAccountCheckReadsTrueOrFalse(): void
    {
        self::assertTrue($this->client(static fn() => ['status' => 200, 'body' => 'true'])->checkAccount());
        self::assertSame('https://order.test/api/v1/translation/accountcheck', $this->calls[0]['url']);
        // Supertext answers wrong credentials with HTTP 200 and false.
        self::assertFalse($this->client(static fn() => ['status' => 200, 'body' => 'false'])->checkAccount());
    }

    public function testMarksAnOrderCollected(): void
    {
        $this->client(static fn() => ['status' => 200, 'body' => ''])->markCollected(715113);

        self::assertSame('PUT', $this->calls[0]['method']);
        self::assertSame('https://order.test/api/v1/order/status/715113/9', $this->calls[0]['url']);
    }

    public function testSkipsTypesWithoutConfigurationId(): void
    {
        self::assertSame([], OrderClient::parseOrderTypes([['Name' => 'x'], 'junk', ['OrderTypeConfigurationId' => 0]]));
        self::assertSame([], OrderClient::parseOrderTypes('not a list'));
    }

    public function testUploadsAMultipartFileAndReturnsTheNewestDocumentId(): void
    {
        $client = $this->client(static fn() => ['status' => 200, 'body' => '[{"Id":11},{"Id":42}]']);

        self::assertSame(42, $client->uploadFile('<html>…</html>', 'craft 5 "de".html'));
        $call = $this->calls[0];
        self::assertSame('https://order.test/api/v1/files/files', $call['url']);
        self::assertStringStartsWith('multipart/form-data; boundary=supertext-', $call['headers']['Content-Type']);
        self::assertStringContainsString("name=\"DocumentTypeId\"\r\n\r\n1\r\n", (string) $call['body']);
        self::assertStringContainsString('filename="craft-5-de-.html"', (string) $call['body']);
        self::assertStringContainsString("Content-Type: text/html\r\n\r\n<html>…</html>\r\n", (string) $call['body']);
    }

    public function testUploadWithoutDocumentIdFails(): void
    {
        $client = $this->client(static fn() => ['status' => 200, 'body' => '[]']);

        try {
            $client->uploadFile('x', 'x.html');
            self::fail('expected an exception');
        } catch (SupertextException $e) {
            self::assertSame('no_document_id', $e->reason);
        }
    }

    public function testQuoteSendsTheDocumentsAndReadsTheDeliveryOptions(): void
    {
        $client = $this->client(static fn() => ['status' => 200, 'body' => json_encode([
            'Currency' => 'CHF',
            'CurrencySymbol' => 'CHF',
            'WordCount' => 120,
            'Options' => [['DeliveryOptions' => [
                ['DeliveryId' => 3, 'Name' => '48 Stunden', 'Price' => 61.5, 'DeliveryDate' => '2026-12-03T17:00:00', 'IsDefaultDeliveryOption' => true],
                ['DeliveryId' => 1, 'Name' => 'Express', 'Price' => 99, 'DeliveryDate' => '2026-12-01T17:00:00'],
                ['Name' => 'no id'],
            ]]],
        ])]);

        $quote = $client->quote(166, 54, 'en', ['de-CH'], [42]);

        self::assertSame(['OrderTypeConfigurationId' => 166, 'OrderTypeId' => 54, 'SourceLang' => 'en', 'TargetLanguages' => ['de-CH'], 'Files' => [['Id' => 42]]], json_decode((string) $this->calls[0]['body'], true));
        self::assertSame('https://order.test/api/v1/translation/quote', $this->calls[0]['url']);
        self::assertSame('CHF', $quote['currency']);
        self::assertSame(120, $quote['wordCount']);
        self::assertNull($quote['accountValid']);
        self::assertFalse(OrderClient::parseQuote(['AccountValid' => false])['accountValid']);
        self::assertSame([
            ['id' => 3, 'name' => '48 Stunden', 'price' => 61.5, 'date' => '2026-12-03T17:00:00', 'isDefault' => true],
            ['id' => 1, 'name' => 'Express', 'price' => 99.0, 'date' => '2026-12-01T17:00:00', 'isDefault' => false],
        ], $quote['deliveries']);
    }

    public function testCombinesQuotesOfSeveralSites(): void
    {
        $de = ['currency' => 'CHF', 'symbol' => 'CHF', 'wordCount' => 100, 'accountValid' => true, 'deliveries' => [
            ['id' => 1, 'name' => 'Express', 'price' => 50.0, 'date' => '2026-12-01', 'isDefault' => false],
            ['id' => 3, 'name' => '48h', 'price' => 30.1, 'date' => '2026-12-03', 'isDefault' => true],
        ]];
        $fr = ['currency' => 'CHF', 'symbol' => 'CHF', 'wordCount' => 100, 'accountValid' => null, 'deliveries' => [
            ['id' => 3, 'name' => '48h', 'price' => 30.2, 'date' => '2026-12-04', 'isDefault' => true],
        ]];

        $total = OrderClient::combineQuotes([$de, $fr]);

        self::assertSame(200, $total['wordCount']);
        self::assertTrue($total['accountValid']);
        self::assertFalse(OrderClient::combineQuotes([['accountValid' => false] + $de, $fr])['accountValid']);
        // Express isn't offered for French, so it can't be ordered for both.
        self::assertSame([['id' => 3, 'name' => '48h', 'price' => 60.3, 'date' => '2026-12-04', 'isDefault' => true]], $total['deliveries']);
    }

    public function testCreatesTheOrderAndReturnsItsId(): void
    {
        $client = $this->client(static fn() => ['status' => 200, 'body' => '[{"Id":9876,"Status":"New"}]']);

        self::assertSame([9876], $client->createOrder(['DeliveryId' => 3, 'ReferenceData' => 'craft-order:x']));
        self::assertSame('https://order.test/api/v1.1/translation/order', $this->calls[0]['url']);
        self::assertSame('application/json; charset=UTF-8', $this->calls[0]['headers']['Content-Type']);
        self::assertSame(['DeliveryId' => 3, 'ReferenceData' => 'craft-order:x'], json_decode((string) $this->calls[0]['body'], true));
    }

    public function testAnOrderWithoutIdIsNotConfirmed(): void
    {
        $client = $this->client(static fn() => ['status' => 200, 'body' => '[]']);

        $this->expectExceptionObject(SupertextException::because('no_order_id', 'Supertext did not confirm the order.'));
        $client->createOrder([]);
    }

    public function testRejectedCredentialsHaveTheirOwnReason(): void
    {
        $client = $this->client(static fn() => ['status' => 401, 'body' => 'Unauthorized']);

        try {
            $client->orderTypes(46);
            self::fail('expected an exception');
        } catch (SupertextException $e) {
            self::assertSame('order_auth_failed', $e->reason);
            self::assertSame(401, $e->getCode());
        }
    }

    public function testAForbiddenRequestKeepsSupertextsReason(): void
    {
        $client = $this->client(static fn() => ['status' => 403, 'body' => '{"Message":"Ordering is not enabled for this account."}']);

        try {
            $client->createOrder(['DeliveryId' => 1]);
            self::fail('expected an exception');
        } catch (SupertextException $e) {
            self::assertSame('order_forbidden', $e->reason);
            self::assertSame('Ordering is not enabled for this account.', $e->detail);
        }
    }

    public function testShowsTheApisErrorMessage(): void
    {
        $client = $this->client(static fn() => ['status' => 400, 'body' => '{"Message":"Sprache nicht unterstützt"}']);

        try {
            $client->quote(166, 54, 'en', ['xx'], [1]);
            self::fail('expected an exception');
        } catch (SupertextException $e) {
            self::assertSame('http_error', $e->reason);
            self::assertSame('Sprache nicht unterstützt', $e->detail);
        }
    }

    public function testNothingIsSentWithoutCredentials(): void
    {
        $client = $this->client(static fn() => ['status' => 200, 'body' => '[]'], '', '');

        try {
            $client->orderTypes(46);
            self::fail('expected an exception');
        } catch (SupertextException $e) {
            self::assertSame('no_order_credentials', $e->reason);
        }
        self::assertSame([], $this->calls);
    }

    public function testReadsTheFinalFiles(): void
    {
        $order = ['Files' => [
            ['Id' => 1, 'Name' => 'craft-5-de.html', 'DocumentType' => 'Original'],
            ['Id' => 2, 'Name' => 'craft-5-de_de-CH.html', 'DocumentType' => 'Final'],
        ]];

        self::assertSame([['id' => 2, 'name' => 'craft-5-de_de-CH.html']], OrderClient::finalFiles($order));
        self::assertSame([], OrderClient::finalFiles(null));
    }

    public function testDownloadsAFileByIdAndName(): void
    {
        $client = $this->client(static fn() => ['status' => 200, 'body' => '<html>übersetzt</html>']);

        self::assertSame('<html>übersetzt</html>', $client->downloadFile(2, 'craft 5.html'));
        self::assertSame('https://order.test/storage/file/2/craft%205.html', $this->calls[0]['url']);
    }

    public function testBaseUrlsAndAcceptLanguage(): void
    {
        self::assertSame('https://www.supertext.com/', OrderClient::baseUrlFor('live'));
        self::assertSame('https://staging.supertext.com/', OrderClient::baseUrlFor('staging'));
        self::assertSame('http://localhost:4010/', OrderClient::baseUrlFor('live', 'http://localhost:4010'));
        self::assertSame('de-CH,de;q=0.9', OrderClient::acceptLanguage('de-CH'));
        self::assertSame('fr', OrderClient::acceptLanguage('fr'));
        self::assertSame('en', OrderClient::acceptLanguage(''));
    }
}
