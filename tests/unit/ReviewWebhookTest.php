<?php

/**
 * @package     Supertext Translation for Craft CMS
 * @copyright   (C) Supertext AG
 * @license     MIT
 */

namespace supertext\crafttranslation\tests\unit;

use PHPUnit\Framework\TestCase;
use supertext\crafttranslation\api\ReviewWebhook;
use supertext\crafttranslation\sdk\V2\WebhookEvent;

final class ReviewWebhookTest extends TestCase
{
    public function testOnlyPublicHttpsAddressesGetAWebhook(): void
    {
        self::assertTrue(ReviewWebhook::isPublicUrl('https://craftcms-production-4aa0.up.railway.app/actions/supertext-translation/reviews/webhook'));
        self::assertTrue(ReviewWebhook::isPublicUrl('https://www.example.ch/index.php?p=actions/supertext-translation/reviews/webhook'));
        self::assertTrue(ReviewWebhook::isPublicUrl('https://8.8.8.8/webhook'));
        foreach ([
            'http://www.example.ch/webhook',
            'https://localhost/webhook',
            'https://127.0.0.1:8090/webhook',
            'https://192.168.1.20/webhook',
            'https://10.0.0.5/webhook',
            'https://[::1]/webhook',
            'https://intranet/webhook',
            'https://craft.test/webhook',
            'https://site.ddev.local/webhook',
            'https://app.localhost/webhook',
            'not a url',
            '',
        ] as $url) {
            self::assertFalse(ReviewWebhook::isPublicUrl($url), $url);
        }
    }

    public function testARegistrationIsReusedOnlyForTheSameAddressAndKey(): void
    {
        $tag = ReviewWebhook::keyTag('st_live_abc');
        self::assertSame(16, \strlen($tag));
        self::assertStringNotContainsString('abc', $tag);
        self::assertNotSame($tag, ReviewWebhook::keyTag('st_live_xyz'));

        $stored = ['id' => 'wh_1', 'url' => 'https://a.ch/hook', 'key' => $tag, 'secret' => 'encrypted'];
        self::assertTrue(ReviewWebhook::isCurrent($stored, 'https://a.ch/hook', $tag));
        self::assertFalse(ReviewWebhook::isCurrent($stored, 'https://b.ch/hook', $tag));
        self::assertFalse(ReviewWebhook::isCurrent($stored, 'https://a.ch/hook', ReviewWebhook::keyTag('st_live_xyz')));
        self::assertFalse(ReviewWebhook::isCurrent(['secret' => ''] + $stored, 'https://a.ch/hook', $tag));
        self::assertFalse(ReviewWebhook::isCurrent(null, 'https://a.ch/hook', $tag));
    }

    public function testOnlyReviewedTranslationEventsNameATranslation(): void
    {
        $id = '7d3f9a12-4b6c-4e8d-a1f2-3c5b7d9e0f14';
        self::assertSame($id, ReviewWebhook::translationId(new WebhookEvent('e1', 'translation.fused_file.completed', '2026-12-01T12:00:00Z', ['translation_id' => $id])));
        self::assertSame($id, ReviewWebhook::translationId(new WebhookEvent('e2', 'translation.fused_file.failed', '2026-12-01T12:00:00Z', ['translation_id' => $id, 'error' => 'x'])));
        self::assertNull(ReviewWebhook::translationId(new WebhookEvent('e3', 'webhook.test', '2026-12-01T12:00:00Z', [])));
        self::assertNull(ReviewWebhook::translationId(new WebhookEvent('e4', 'translation.ai_file.completed', '2026-12-01T12:00:00Z', ['translation_id' => $id])));
        self::assertNull(ReviewWebhook::translationId(new WebhookEvent('e5', 'translation.fused_file.completed', '2026-12-01T12:00:00Z', ['translation_id' => "x' OR 1=1"])));
        self::assertSame(['translation.fused_file.completed', 'translation.fused_file.failed'], ReviewWebhook::EVENT_TYPES);
    }
}
