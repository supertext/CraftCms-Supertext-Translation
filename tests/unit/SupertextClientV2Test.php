<?php

namespace supertext\crafttranslation\tests\unit;

use PHPUnit\Framework\TestCase;
use supertext\crafttranslation\api\SupertextClient;
use supertext\crafttranslation\api\SupertextException;

/** *Classic API* off: Supertext's platform API (API v2) through the same client. */
final class SupertextClientV2Test extends TestCase
{
    /** @var list<array{method: string, url: string, headers: array<string, string>, body: ?string}> */
    private array $calls = [];

    /** @param callable(string, string, ?string): array{status: int, body: string, headers?: array<string, string>} $handler */
    private function client(callable $handler, string $key = 'st_live_test', string $reviewUrl = ''): SupertextClient
    {
        $transport = function (string $method, string $url, array $headers, ?string $body) use ($handler): array {
            $this->calls[] = compact('method', 'url', 'headers', 'body');

            return $handler($method, $url, $body) + ['headers' => []];
        };

        return new SupertextClient($key, 'https://api.test/v1', $transport, 10, 0.01, static function (): void {
        }, reviewUrl: $reviewUrl, classic: false, baseUrlV2: 'https://platform.test/v1/');
    }

    /** @return list<string> */
    private function paths(): array
    {
        return array_map(static fn (array $c): string => $c['method'] . ' ' . str_replace('https://platform.test/v1/', '', $c['url']), $this->calls);
    }

    public function testTranslatesSegmentsAsTextRequestsWithTheWorkspaceKey(): void
    {
        $client = $this->client(function (string $method, string $url, ?string $body): array {
            $request = json_decode((string) $body, true);
            $out = array_map(static fn (string $t): string => 'DE:' . $t, $request['text']);

            return ['status' => 200, 'body' => (string) json_encode(['translated_text' => $out, 'detected_source_lang' => 'en'])];
        }, 'Bearer st_live_test');

        $result = $client->translateSegments([
            1 => ['text' => 'Hello', 'html' => false],
            2 => ['text' => '<p>A <b>new</b> shop</p>', 'html' => true],
            3 => ['text' => '  ', 'html' => false],
        ], 'de-CH', 'en', 'more');

        self::assertSame([1 => 'DE:Hello', 2 => 'DE:<p>A <b>new</b> shop</p>'], $result);
        self::assertSame(['POST translate/ai/text', 'POST translate/ai/text'], $this->paths());
        self::assertSame('Bearer st_live_test', $this->calls[0]['headers']['Authorization']);
        self::assertSame(['text' => ['Hello'], 'target_lang' => 'de-CH', 'source_lang' => 'en', 'politeness' => 'more'], json_decode((string) $this->calls[0]['body'], true));
        self::assertSame('html', json_decode((string) $this->calls[1]['body'], true)['tag_handling']);
        self::assertTrue(!$client->isClassic());
    }

    public function testSendsNothingForBlankSegments(): void
    {
        $client = $this->client(static fn () => ['status' => 500, 'body' => '']);

        self::assertSame([], $client->translateSegments([1 => ['text' => ' ', 'html' => false]], 'de-CH'));
        self::assertSame([], $this->calls);
    }

    public function testExplainsUsedUpCreditAndRefusedRequests(): void
    {
        $credit = $this->client(static fn () => ['status' => 402, 'body' => '{"code":"payment_required","detail":"Top up.","reason":"insufficient_credit"}']);
        try {
            $credit->translateSegments([1 => ['text' => 'Hi', 'html' => false]], 'de-CH');
            self::fail('Expected an exception');
        } catch (SupertextException $e) {
            self::assertSame('insufficient_credit', $e->reason);
            self::assertSame(402, $e->getCode());
        }

        $refused = $this->client(static fn () => ['status' => 422, 'body' => '{"code":"validation_error","detail":"body.target_lang: unsupported"}']);
        try {
            $refused->translateSegments([1 => ['text' => 'Hi', 'html' => false]], 'xx');
            self::fail('Expected an exception');
        } catch (SupertextException $e) {
            self::assertSame('invalid_request', $e->reason);
            self::assertStringContainsString('unsupported', $e->detail);
        }
    }

    public function testChecksTheKeyWithTheAccount(): void
    {
        $client = $this->client(static fn () => ['status' => 401, 'body' => '{"code":"api_key_invalid"}']);

        self::assertSame('invalid', $client->checkApiKey()->status);
        self::assertSame(['GET account'], $this->paths());
    }

    public function testNeverUsesTheReviewService(): void
    {
        $client = $this->client(static fn () => ['status' => 200, 'body' => '{}'], reviewUrl: 'https://review.test/v1/');

        self::assertSame($client, $client->forReview(true));
    }

    public function testAcceptsBothKeyPrefixes(): void
    {
        self::assertSame('st_live_x', SupertextClient::normalizeKey('Bearer st_live_x'));
        self::assertSame('abc', SupertextClient::normalizeKey(' Supertext-Auth-Key abc '));
    }
}
