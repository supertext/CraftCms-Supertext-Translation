<?php

/**
 * @package     Supertext Translation for Craft CMS
 * @copyright   (C) Supertext AG
 * @license     MIT
 */

namespace supertext\crafttranslation\api;

use supertext\crafttranslation\sdk\V2\WebhookEvent;
use supertext\crafttranslation\sdk\V2\WebhookEventTypes;

/**
 * The webhook for reviewed translations (Supertext's fused file service), without Craft: which events it
 * subscribes to, whether a site address can receive it, the stored registration and what an event means.
 * Polling (CheckReviewsJob) stays the fallback, so nothing here may be required for a review to arrive.
 */
final class ReviewWebhook
{
    /** @var list<string> */
    public const EVENT_TYPES = [WebhookEventTypes::FUSED_FILE_COMPLETED, WebhookEventTypes::FUSED_FILE_FAILED];

    public const DESCRIPTION = 'Supertext Translation for Craft CMS: reviewed translations';

    private function __construct()
    {
    }

    /**
     * Supertext can only call public https addresses: no plain http, no localhost, no IP literals of
     * private or reserved ranges, no local-only top-level domains.
     */
    public static function isPublicUrl(string $url): bool
    {
        $parts = parse_url($url);
        if (!\is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https' || !isset($parts['host'])) {
            return false;
        }
        $host = strtolower(trim($parts['host'], '[]'));
        if ($host === '' || $host === 'localhost' || !str_contains($host, '.') && filter_var($host, \FILTER_VALIDATE_IP) === false) {
            return false;
        }
        if (filter_var($host, \FILTER_VALIDATE_IP) !== false) {
            return filter_var($host, \FILTER_VALIDATE_IP, \FILTER_FLAG_NO_PRIV_RANGE | \FILTER_FLAG_NO_RES_RANGE) !== false;
        }
        foreach (['.localhost', '.local', '.test', '.internal', '.lan', '.home.arpa', '.example', '.invalid'] as $suffix) {
            if (str_ends_with($host, $suffix)) {
                return false;
            }
        }

        return true;
    }

    /** A short, non-reversible tag of the key the webhook was registered with (never the key itself). */
    public static function keyTag(#[\SensitiveParameter] string $apiKey): string
    {
        return substr(hash('sha256', $apiKey), 0, 16);
    }

    /**
     * Whether the stored registration still fits: same address and same key. Otherwise a new one is needed.
     *
     * @param array<string, mixed>|null $stored
     */
    public static function isCurrent(?array $stored, string $url, string $keyTag): bool
    {
        return $stored !== null
            && ($stored['url'] ?? null) === $url
            && ($stored['key'] ?? null) === $keyTag
            && \is_string($stored['id'] ?? null) && $stored['id'] !== ''
            && \is_string($stored['secret'] ?? null) && $stored['secret'] !== '';
    }

    /** The translation an event is about, or null for events that aren't about a reviewed translation. */
    public static function translationId(WebhookEvent $event): ?string
    {
        if (!\in_array($event->type, self::EVENT_TYPES, true)) {
            return null;
        }
        $id = $event->data['translation_id'] ?? null;

        return \is_string($id) && preg_match('/^[A-Za-z0-9_-]{1,64}$/', $id) === 1 ? $id : null;
    }
}
