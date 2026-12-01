<?php

namespace supertext\crafttranslation\tests\unit;

use PHPUnit\Framework\TestCase;
use supertext\crafttranslation\api\ReviewQuotes;
use supertext\crafttranslation\api\SupertextClient;
use supertext\crafttranslation\api\SupertextException;

/** Reviewed translation: Supertext's "fused" file service on the platform API, and its quotes. */
final class ReviewsTest extends TestCase
{
    private const PAGE = '<html><head><meta name="supertext:reference" content="entry:12:1:2"></head><body><p data-st-id="1">Hello</p></body></html>';

    /** @var list<array{method: string, url: string, headers: array<string, string>, body: ?string}> */
    private array $calls = [];

    /** @param list<array{status: int, body: string, headers?: array<string, string>}> $answers */
    private function client(array $answers, bool $classic = false): SupertextClient
    {
        $transport = function (string $method, string $url, array $headers, ?string $body) use (&$answers): array {
            $this->calls[] = compact('method', 'url', 'headers', 'body');

            return (array_shift($answers) ?? ['status' => 500, 'body' => '']) + ['headers' => []];
        };

        return new SupertextClient('st_live_test', 'https://api.test/v1', $transport, 10, 0.01, static function (): void {
        }, classic: $classic, baseUrlV2: 'https://platform.test/v1/');
    }

    public function testQuotesAndOrdersTheHtmlFileWithBriefing(): void
    {
        $client = $this->client([
            ['status' => 200, 'body' => '{"prices":{"chf":48.5},"estimated_duration_in_seconds":7200,"word_count":120,"character_count":700,"briefing_applied":true,"service_label":"Optimisation"}'],
            ['status' => 202, 'body' => '{"translation_id":"6f1c","briefing_applied":true,"service_label":"Optimisation"}'],
        ]);

        $quote = $client->quoteReview(self::PAGE, 'page.html', 'en', 'de-CH', 'more', "  Formal, for customers  ");
        self::assertSame(['chf' => 48.5], $quote->prices);
        self::assertSame([7200, 120, true], [$quote->estimatedDurationSeconds, $quote->wordCount, $quote->briefingApplied]);
        $order = $client->orderReview(self::PAGE, 'page.html', 'en', 'de-CH', 'more', 'Formal, for customers');
        self::assertSame('6f1c', $order->translationId);

        self::assertSame('https://platform.test/v1/translate/fused/file/quote', $this->calls[0]['url']);
        self::assertSame('https://platform.test/v1/translate/fused/file', $this->calls[1]['url']);
        foreach ($this->calls as $call) {
            $body = (string) $call['body'];
            self::assertSame('Bearer st_live_test', $call['headers']['Authorization']);
            self::assertStringContainsString("name=\"source_lang\"\r\n\r\nen", $body);
            self::assertStringContainsString("name=\"target_lang\"\r\n\r\nde-CH", $body);
            self::assertStringContainsString("name=\"politeness\"\r\n\r\nmore", $body);
            self::assertStringContainsString("name=\"briefing\"\r\n\r\nFormal, for customers\r\n", $body);
            self::assertStringContainsString("filename=\"page.html\"\r\nContent-Type: text/html", $body);
            self::assertStringContainsString('<p data-st-id="1">Hello</p>', $body);
        }
    }

    public function testRegistersTheWebhookForReviewedTranslations(): void
    {
        $client = $this->client([
            ['status' => 201, 'body' => '{"id":"wh_9","url":"https://a.ch/hook","event_types":["translation.fused_file.completed","translation.fused_file.failed"],"description":"x","status":"active","created_at":"2026-12-01T22:00:00Z","consecutive_failures":0,"secret":"whsec_c2VjcmV0"}'],
            ['status' => 204, 'body' => ''],
        ]);

        $webhook = $client->registerReviewWebhook('https://a.ch/hook');
        self::assertSame(['wh_9', 'whsec_c2VjcmV0'], [$webhook->id, $webhook->secret]);
        $client->deleteWebhook('wh_9');

        self::assertSame(['POST', 'https://platform.test/v1/webhooks'], [$this->calls[0]['method'], $this->calls[0]['url']]);
        $body = json_decode((string) $this->calls[0]['body'], true);
        self::assertSame(['url' => 'https://a.ch/hook', 'event_types' => ['translation.fused_file.completed', 'translation.fused_file.failed'], 'description' => 'Supertext Translation for Craft CMS: reviewed translations'], $body);
        self::assertSame(['DELETE', 'https://platform.test/v1/webhooks/wh_9'], [$this->calls[1]['method'], $this->calls[1]['url']]);
    }

    public function testNoBriefingOrdersVerification(): void
    {
        $client = $this->client([['status' => 200, 'body' => '{"prices":{"eur":30},"estimated_duration_in_seconds":3600,"word_count":120,"character_count":700,"briefing_applied":false,"service_label":"Verification"}']]);

        self::assertFalse($client->quoteReview(self::PAGE, 'page.html', 'en', 'fr-CH', 'default', '   ')->briefingApplied);
        self::assertStringNotContainsString('name="briefing"', (string) $this->calls[0]['body']);
        self::assertNull(SupertextClient::briefing(" \n "));
        self::assertSame(2000, mb_strlen((string) SupertextClient::briefing(str_repeat('ä', 2500))));
    }

    public function testStatusThenTheReviewedHtml(): void
    {
        $client = $this->client([
            ['status' => 200, 'body' => '{"status":"in_progress","estimated_duration_left_in_seconds":0}'],
            ['status' => 202, 'body' => '{"status":"in_progress"}'],
            ['status' => 200, 'body' => '{"status":"completed"}'],
            ['status' => 200, 'body' => '<html><body><p data-st-id="1">Grüezi</p></body></html>', 'headers' => ['content-type' => 'text/html', 'content-disposition' => 'attachment; filename="page.html"']],
            ['status' => 200, 'body' => '{"status":"failed","error":"The order was cancelled."}'],
        ]);

        self::assertSame('in_progress', $client->reviewStatus('6f1c')->status);
        self::assertNull($client->downloadReview('6f1c'));
        self::assertSame('completed', $client->reviewStatus('6f1c')->status);
        self::assertSame('<html><body><p data-st-id="1">Grüezi</p></body></html>', $client->downloadReview('6f1c'));
        $failed = $client->reviewStatus('6f1c');
        self::assertSame(['failed', 'The order was cancelled.'], [$failed->status, $failed->error]);
        self::assertSame('https://platform.test/v1/translate/fused/file/6f1c/status', $this->calls[0]['url']);
        self::assertSame('https://platform.test/v1/translate/fused/file/6f1c/translation', $this->calls[1]['url']);
    }

    public function testErrorsComeOutAsThePluginsReasons(): void
    {
        $client = $this->client([['status' => 402, 'body' => '{"code":"insufficient_credit","detail":"Top up.","reason":"insufficient_credit"}', 'headers' => ['content-type' => 'application/problem+json']]]);

        try {
            $client->orderReview(self::PAGE, 'page.html', 'en', 'de-CH');
            self::fail('no exception');
        } catch (SupertextException $e) {
            self::assertSame('insufficient_credit', $e->reason);
        }
    }

    public function testNeedsThePlatformApi(): void
    {
        $client = $this->client([], classic: true);

        try {
            $client->quoteReview(self::PAGE, 'page.html', 'en', 'de-CH');
            self::fail('no exception');
        } catch (SupertextException $e) {
            self::assertSame('review_needs_platform_api', $e->reason);
        }
        self::assertSame([], $this->calls);
    }

    public function testCombinesTheQuotesOfSeveralSites(): void
    {
        $now = 1764590400; // 2025-12-01T12:00:00Z
        $combined = ReviewQuotes::combine([
            ['siteId' => 2, 'site' => 'Deutsch', 'currency' => 'CHF', 'price' => 48.504, 'wordCount' => 120, 'seconds' => 7200, 'serviceLabel' => 'Verification', 'briefingApplied' => false],
            ['siteId' => 3, 'site' => 'Français', 'currency' => 'CHF', 'price' => 51.2, 'wordCount' => 120, 'seconds' => 14400, 'serviceLabel' => 'Verification', 'briefingApplied' => false],
        ], $now);

        self::assertSame('CHF', $combined['currency']);
        self::assertSame(99.7, $combined['total']);
        self::assertSame(240, $combined['wordCount']);
        self::assertSame(ReviewQuotes::VERIFICATION, $combined['service']);
        self::assertSame('2025-12-01T16:00:00Z', $combined['due']);
        self::assertSame([
            ['siteId' => 2, 'site' => 'Deutsch', 'price' => 48.5, 'due' => '2025-12-01T14:00:00Z'],
            ['siteId' => 3, 'site' => 'Français', 'price' => 51.2, 'due' => '2025-12-01T16:00:00Z'],
        ], $combined['sites']);
    }
}
