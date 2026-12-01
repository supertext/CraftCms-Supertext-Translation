<?php

/**
 * @package     Supertext Translation for Craft CMS
 * @copyright   (C) Supertext AG
 * @license     MIT
 */

namespace supertext\crafttranslation\api;

use supertext\crafttranslation\sdk\V1\ApiKeyCheck;
use supertext\crafttranslation\sdk\V1\Client;
use supertext\crafttranslation\sdk\V1\HtmlDocument;
use supertext\crafttranslation\sdk\V1\Protocol;
use supertext\crafttranslation\sdk\V1\Segment;
use supertext\crafttranslation\sdk\V1\SupertextException as SdkException;
use supertext\crafttranslation\sdk\V2\Client as ClientV2;
use supertext\crafttranslation\sdk\V2\FusedOrder;
use supertext\crafttranslation\sdk\V2\FusedQuote;
use supertext\crafttranslation\sdk\V2\FusedStatus;
use supertext\crafttranslation\sdk\V2\Protocol as ProtocolV2;
use supertext\crafttranslation\sdk\V2\SupertextException as SdkExceptionV2;
use supertext\crafttranslation\sdk\V2\Webhook;

/**
 * Supertext's APIs through the Supertext PHP SDK bundled in lib/supertext-sdk: the *Classic API*
 * (AI file translation API v1, https://api.supertext.com/v1/, namespace sdk\V1, the default) or,
 * with *Classic API* off, Supertext's platform API (API v2, https://api-platform.supertext.com/v1/,
 * workspace keys sent as `Bearer`, namespace sdk\V2: texts go as text requests).
 *
 * The SDK does the protocol (upload one HTML document, poll its status, download the
 * translation, delete the file), the auth header, HTTP 429 retries and the data-st-id
 * document. Language codes are sent as given: resolve them with Languages first. This
 * class keeps the plugin's interface: HTTP goes through a transport callable (Craft's
 * Guzzle client, or a fake in tests), and SDK errors come out as this plugin's SupertextException with a reason the control panel translates.
 *
 * Has no Craft dependencies.
 */
final class SupertextClient
{
    public const LIVE = Protocol::LIVE_BASE_URL;
    /** The platform API (API v2). */
    public const LIVE_V2 = ProtocolV2::LIVE_BASE_URL;
    public const STAGING = 'https://api.staging.supertext.com/v1/';
    public const TESTING = 'https://api.testing.supertext.com/v1/';
    public const STAGING_V2 = 'https://api-platform.staging.supertext.com/v1/';
    public const TESTING_V2 = 'https://api-platform.testing.supertext.com/v1/';

    /**
     * Supertext's review service (translation proxy of Supertext Localization Review). It speaks the
     * same API and forwards to the live Supertext API, keeping every translation so reviewers can
     * correct them on the website. Used for sites with *Translation review* on, with the Classic API
     * only (it speaks API v1).
     */
    public const REVIEW_URL = 'https://localizationreview-production.up.railway.app/v1/';

    /** Supertext's limit for the briefing of a reviewed translation. */
    public const MAX_BRIEFING_CHARACTERS = 2000;

    /** Name in the User-Agent (with the plugin's version), same as in the version reports. */
    public const USER_AGENT = 'CraftCms-Supertext-Translation';

    /** Stay well below the API's 1,000,000 character limit per document. */
    public const MAX_DOCUMENT_CHARACTERS = Protocol::DEFAULT_MAX_CHARACTERS;

    /** SDK error code → [plugin reason, English message]. Messages::of() translates the reason. */
    private const REASONS = [
        SdkException::MISSING_API_KEY => ['no_api_key', 'No Supertext API key is configured.'],
        SdkException::AUTHENTICATION_FAILURE => ['auth_failed', 'Authentication failed. Please check the Supertext API key.'],
        SdkException::INVALID_LANGUAGE_PAIR => ['invalid_language_pair', 'Supertext does not support this language pair (%s → %s).'],
        SdkException::NOT_FOUND => ['not_found', 'The requested Supertext resource was not found.'],
        SdkException::PAYLOAD_TOO_LARGE => ['too_large', 'The content is too large for Supertext to translate in one go.'],
        SdkException::TOO_MANY_REQUESTS => ['rate_limited', 'Too many requests to Supertext. Please try again shortly.'],
        SdkException::SERVICE_UNAVAILABLE => ['unavailable', 'The Supertext service is currently unavailable.'],
        SdkException::UNEXPECTED_STATUS => ['http_error', 'Supertext answered with HTTP %s.'],
        SdkException::TRANSPORT_ERROR => ['unreachable', 'Could not reach Supertext: %s'],
        SdkException::NO_FILE_ID => ['no_file_id', 'Supertext did not return a file id.'],
        SdkException::TRANSLATION_ERROR => ['translation_failed', 'Supertext could not translate the document.'],
        SdkException::QUOTA_EXCEEDED => ['limit_exceeded', 'Your Supertext translation limit is exceeded. Please upgrade your subscription.'],
        SdkException::FILE_DELETED => ['deleted', 'The document was deleted at Supertext before it could be downloaded.'],
        SdkException::TIMEOUT => ['timeout', 'Timed out waiting for the Supertext translation.'],
        SdkException::INCOMPLETE_RESPONSE => ['empty', 'The translated document was empty.'],
        SdkException::UNSUPPORTED_LANGUAGE => ['unsupported_language', 'The language %s has no Supertext language yet. Ask your administrator to choose it under Settings → Plugins → Supertext Translation → Languages (Supertext language).'],
        SdkException::UNSUPPORTED_FEATURE => ['unsupported_feature', 'Supertext offers no formal or informal tone for this language. Set its form of address to Default in the plugin settings (Languages).'],
    ];

    /** API v2 error code → [plugin reason, English message]; the shared ones as for API v1. */
    private const REASONS_V2 = [
        SdkExceptionV2::MISSING_API_KEY => ['no_api_key', 'No Supertext API key is configured.'],
        SdkExceptionV2::AUTHENTICATION_FAILURE => ['auth_failed', 'Authentication failed. Please check the Supertext API key.'],
        SdkExceptionV2::INSUFFICIENT_CREDIT => ['insufficient_credit', 'Your Supertext credit is used up. Please top up your Supertext account.'],
        SdkExceptionV2::INVALID_REQUEST => ['invalid_request', 'Supertext refused the request. Check the Supertext language and the form of address in the plugin settings (Languages).'],
        SdkExceptionV2::UNSUPPORTED_LANGUAGE => ['unsupported_language', 'The language %s has no Supertext language yet. Ask your administrator to choose it under Settings → Plugins → Supertext Translation → Languages (Supertext language).'],
        SdkExceptionV2::NOT_FOUND => ['not_found', 'The requested Supertext resource was not found.'],
        SdkExceptionV2::PAYLOAD_TOO_LARGE => ['too_large', 'The content is too large for Supertext to translate in one go.'],
        SdkExceptionV2::TOO_MANY_REQUESTS => ['rate_limited', 'Too many requests to Supertext. Please try again shortly.'],
        SdkExceptionV2::SERVICE_UNAVAILABLE => ['unavailable', 'The Supertext service is currently unavailable.'],
        SdkExceptionV2::UNEXPECTED_STATUS => ['http_error', 'Supertext answered with HTTP %s.'],
        SdkExceptionV2::CONFLICT => ['http_error', 'Supertext answered with HTTP %s.'],
        SdkExceptionV2::TRANSPORT_ERROR => ['unreachable', 'Could not reach Supertext: %s'],
        SdkExceptionV2::TRANSLATION_ERROR => ['translation_failed', 'Supertext could not translate the document.'],
        SdkExceptionV2::FILE_DELETED => ['deleted', 'The document was deleted at Supertext before it could be downloaded.'],
        SdkExceptionV2::TIMEOUT => ['timeout', 'Timed out waiting for the Supertext translation.'],
        SdkExceptionV2::INCOMPLETE_RESPONSE => ['empty', 'The translated document was empty.'],
    ];

    private readonly Client|ClientV2 $sdk;
    private readonly bool $classic;
    private readonly string $apiKey;

    /** @var (\Closure(): self)|null builds the client for the review service (null: none) */
    private readonly ?\Closure $makeReviewClient;
    private ?self $reviewClient = null;

    /**
     * @param callable(string $method, string $url, array<string, string> $headers, ?string $body): array{status: int, body: string, headers: array<string, string>} $transport
     * @param callable(float $seconds): void|null $sleep tests: the SDK's clock then counts the slept time
     * @param string $reviewUrl     review service for sites with *Translation review* on ('' = none; Classic API only)
     * @param string $pluginVersion the plugin's version for the User-Agent ('' = name only)
     * @param bool   $classic       *Classic API*: true = API v1 at $baseUrl; false = the platform API (API v2) at $baseUrlV2
     * @param string $baseUrlV2     the platform API's base URL ('' = the live platform API)
     */
    public function __construct(
        string $apiKey,
        string $baseUrl,
        callable $transport,
        private readonly int $pollTimeout = 180,
        float $pollInterval = 2.0,
        ?callable $sleep = null,
        string $reviewUrl = '',
        string $pluginVersion = '',
        bool $classic = true,
        string $baseUrlV2 = '',
    ) {
        $this->classic = $classic;
        $this->apiKey = self::normalizeKey($apiKey);
        $baseUrl = $baseUrl !== '' ? $baseUrl : self::LIVE;
        $reviewUrl = trim($reviewUrl);
        // The review service speaks API v1: with the platform API, translations go directly to Supertext.
        $this->makeReviewClient = !$classic || $reviewUrl === '' || rtrim($reviewUrl, '/') === rtrim($baseUrl, '/')
            ? null
            : static fn (): self => new self($apiKey, $reviewUrl, $transport, $pollTimeout, $pollInterval, $sleep, '', $pluginVersion);

        $elapsed = 0.0;
        $sdkSleep = $sleep === null ? null : static function (float $seconds) use ($sleep, &$elapsed): void {
            $elapsed += $seconds;
            $sleep($seconds);
        };
        $clock = $sleep === null ? null : static function () use (&$elapsed): float {
            return $elapsed;
        };

        // The plugin's version too, so Supertext and the review service see which release calls.
        $userAgent = self::USER_AGENT . ($pluginVersion !== '' ? '/' . $pluginVersion : '');
        $this->sdk = $classic
            ? new Client(
                $this->apiKey,
                baseUrl: $baseUrl,
                pollInterval: $pollInterval,
                timeout: (float) $pollTimeout,
                requestTimeout: 60.0,
                userAgent: $userAgent,
                transport: new CallableTransport($transport),
                sleep: $sdkSleep,
                clock: $clock,
            )
            : new ClientV2(
                $this->apiKey,
                baseUrl: $baseUrlV2 !== '' ? $baseUrlV2 : self::LIVE_V2,
                pollInterval: $pollInterval,
                timeout: (float) $pollTimeout,
                requestTimeout: 60.0,
                userAgent: $userAgent,
                transport: new CallableTransport($transport),
                sleep: $sdkSleep,
                clock: $clock,
            );
    }

    /**
     * Supertext shows the key as "Supertext-Auth-Key <key>" (Classic API) or "Bearer <key>" (platform API
     * documentation); accept it with or without either prefix.
     */
    public static function normalizeKey(string $key): string
    {
        return (string) preg_replace('/^(?:Supertext-Auth-Key|Bearer)\s+/i', '', trim($key));
    }

    /** *Classic API* (API v1) or the platform API (API v2). */
    public function isClassic(): bool
    {
        return $this->classic;
    }

    /** The platform API's base URL for an environment (live, staging, testing). */
    public static function baseUrlV2For(string $environment): string
    {
        return match ($environment) {
            'staging' => self::STAGING_V2,
            'testing' => self::TESTING_V2,
            default   => self::LIVE_V2,
        };
    }

    public static function baseUrlFor(string $environment, string $customEndpoint = ''): string
    {
        if (trim($customEndpoint) !== '') {
            return trim($customEndpoint);
        }

        return match ($environment) {
            'staging' => self::STAGING,
            'testing' => self::TESTING,
            default   => self::LIVE,
        };
    }

    /**
     * The review service address: `SUPERTEXT_REVIEW_URL` on the server wins (also when empty), else
     * the setting. '' = review off for every site.
     */
    public static function reviewUrlFor(?string $environmentValue, string $setting): string
    {
        return trim($environmentValue ?? $setting);
    }

    /**
     * The client to use for a target site: the review service when its *Translation review* is on
     * (same key, timeouts, transport and User-Agent; created once), else this one. Without a review
     * URL, always this one. A document is collected by the client that submitted it.
     */
    public function forReview(bool $review): self
    {
        if (!$review || $this->makeReviewClient === null) {
            return $this;
        }

        return $this->reviewClient ??= ($this->makeReviewClient)();
    }

    public function hasApiKey(): bool
    {
        return $this->apiKey !== '';
    }

    /**
     * Translates a complete HTML document and returns the translated HTML.
     *
     * @param string $targetLanguage a Supertext target code (Languages::target()), e.g. "de-CH" or "es"
     * @param string $sourceLanguage a Supertext source code (Languages::source()), e.g. "en". Empty: auto-detect.
     * @param string $politeness     "default", "more" (formal) or "less" (informal)
     */
    public function translateDocument(string $html, string $targetLanguage, string $sourceLanguage = '', string $politeness = 'default'): string
    {
        if (\function_exists('set_time_limit')) {
            @set_time_limit($this->pollTimeout + 60);
        }

        return $this->call(fn (): string => $this->sdk->translateHtml($html, $targetLanguage, $sourceLanguage !== '' ? $sourceLanguage : null, $politeness));
    }

    /**
     * Translates keyed segments. Classic API: packed into as few documents as the size limit allows;
     * a segment missing from Supertext's answer is left out of the result. Platform API: text requests
     * of up to 10,000 characters (HTML segments with tag handling html), a longer segment as an HTML
     * file; blank segments are left out of the result, as with the Classic API.
     *
     * @param array<int, array{text: string, html: bool}> $segments
     * @return array<int, string> segment key => translation
     */
    public function translateSegments(array $segments, string $targetLanguage, string $sourceLanguage = '', string $politeness = 'default', int $maxCharacters = self::MAX_DOCUMENT_CHARACTERS): array
    {
        $toSend = [];
        foreach ($segments as $key => $segment) {
            $item = $segment['html'] ? Segment::html($segment['text']) : Segment::text($segment['text']);
            if (!$item->isBlank()) {
                $toSend[$key] = $item;
            }
        }

        if ($this->sdk instanceof ClientV2) {
            if ($toSend === []) {
                return [];
            }
            $sdk = $this->sdk;
            /** @var array<int, string> $translated */
            $translated = $this->call(fn (): array => $sdk->translateTexts(
                $toSend,
                $targetLanguage,
                $sourceLanguage !== '' ? $sourceLanguage : null,
                $politeness,
                maxCharacters: min($maxCharacters, ProtocolV2::DEFAULT_MAX_TEXT_CHARACTERS),
            ));

            return $translated;
        }

        $result = [];
        foreach (Client::batches($toSend, $maxCharacters) as $batch) {
            $keys = array_keys($batch);
            $list = array_values($batch);
            $html = $this->translateDocument(HtmlDocument::build($list), $targetLanguage, $sourceLanguage, $politeness);
            foreach (HtmlDocument::parse($html, $list) as $index => $text) {
                if ($text !== null) {
                    $result[$keys[$index]] = $text;
                }
            }
        }

        return $result;
    }

    /**
     * Reviewed translation (Supertext's "fused" service, platform API only): what reviewing the HTML
     * translation file into one language costs and how long it takes. Without a briefing the service
     * is Verification (a linguist checks the AI translation), with one it is Optimisation (the linguist
     * works to the briefing).
     */
    public function quoteReview(string $html, string $filename, string $sourceLanguage, string $targetLanguage, string $politeness = 'default', ?string $briefing = null): FusedQuote
    {
        $sdk = $this->platform();

        return $this->call(fn (): FusedQuote => $sdk->quoteFusedFile($html, $filename, $sourceLanguage, $targetLanguage, $politeness, self::briefing($briefing)));
    }

    /** Orders a reviewed translation of the HTML translation file (paid). */
    public function orderReview(string $html, string $filename, string $sourceLanguage, string $targetLanguage, string $politeness = 'default', ?string $briefing = null): FusedOrder
    {
        $sdk = $this->platform();

        return $this->call(fn (): FusedOrder => $sdk->orderFusedFile($html, $filename, $sourceLanguage, $targetLanguage, $politeness, self::briefing($briefing)));
    }

    /** Where a reviewed translation has got to: in_progress, completed or failed (with the reason). */
    public function reviewStatus(string $translationId): FusedStatus
    {
        $sdk = $this->platform();

        return $this->call(fn (): FusedStatus => $sdk->getFusedFileStatus($translationId));
    }

    /** The reviewed file (HTML, as it was sent), or null while the review is still running. */
    public function downloadReview(string $translationId): ?string
    {
        $sdk = $this->platform();

        return $this->call(fn (): ?string => $sdk->downloadFusedFile($translationId)?->content);
    }

    /** Registers the webhook for reviewed translations (platform API); its secret is in the result only this once. */
    public function registerReviewWebhook(string $url): Webhook
    {
        $sdk = $this->platform();

        return $this->call(fn (): Webhook => $sdk->createWebhook($url, ReviewWebhook::EVENT_TYPES, ReviewWebhook::DESCRIPTION));
    }

    public function deleteWebhook(string $webhookId): void
    {
        $sdk = $this->platform();
        $this->call(function () use ($sdk, $webhookId): bool {
            $sdk->deleteWebhook($webhookId);

            return true;
        });
    }

    /** The briefing as Supertext takes it: null when blank (Verification), at most 2,000 characters. */
    public static function briefing(?string $briefing): ?string
    {
        $briefing = trim((string) $briefing);

        return $briefing === '' ? null : mb_substr($briefing, 0, self::MAX_BRIEFING_CHARACTERS);
    }

    private function platform(): ClientV2
    {
        if (!$this->sdk instanceof ClientV2) {
            throw SupertextException::because('review_needs_platform_api', 'Reviewed translations use Supertext’s platform API: turn off Classic API in the plugin settings and enter a workspace key.');
        }

        return $this->sdk;
    }

    /** Cost-free check that the key is accepted (`GET features`, or `GET account` on the platform API). */
    public function validateApiKey(): void
    {
        $this->call(fn () => $this->sdk->validateApiKey());
    }

    /** The automatic key check as a result (ok, invalid, missing, unreachable, error). Never throws. */
    public function checkApiKey(): ApiKeyCheck
    {
        return $this->sdk->checkApiKey();
    }

    /** Seconds to wait before retry $attempt (0-based): Retry-After if sent, else 1, 2, 4, 8 plus jitter. */
    public static function retryDelay(int $attempt, string $retryAfter = ''): float
    {
        return Protocol::retryDelayMs($attempt, $retryAfter !== '' ? $retryAfter : null) / 1000;
    }

    /**
     * @template T
     * @param \Closure(): T $fn
     * @return T
     */
    private function call(\Closure $fn): mixed
    {
        try {
            return $fn();
        } catch (SdkException $e) {
            throw self::fromSdk($e);
        } catch (SdkExceptionV2 $e) {
            throw self::fromSdkV2($e);
        }
    }

    /** A platform API (API v2) error as this plugin's exception, with the reason Messages::of() translates. */
    public static function fromSdkV2(SdkExceptionV2 $e): SupertextException
    {
        [$reason, $message] = self::REASONS_V2[$e->errorCode] ?? ['', $e->getMessage()];
        $detail = (string) $e->detail;
        $args = match ($e->errorCode) {
            SdkExceptionV2::UNEXPECTED_STATUS, SdkExceptionV2::CONFLICT => [(int) $e->status],
            SdkExceptionV2::TRANSPORT_ERROR => [$detail],
            SdkExceptionV2::UNSUPPORTED_LANGUAGE => ['?'],
            default => [],
        };
        if ($e->errorCode === SdkExceptionV2::TRANSPORT_ERROR) {
            $detail = ''; // already in the message
        }

        return SupertextException::because($reason, $message, $args, (int) $e->status, $detail, $e);
    }

    /** An SDK error as this plugin's exception, with the reason Messages::of() translates. */
    public static function fromSdk(SdkException $e): SupertextException
    {
        [$reason, $message] = self::REASONS[$e->errorCode] ?? ['', $e->getMessage()];
        $detail = (string) $e->detail;
        $args = match ($e->errorCode) {
            SdkException::UNEXPECTED_STATUS => [(int) $e->status],
            SdkException::INVALID_LANGUAGE_PAIR => [(string) $e->sourceLang ?: '?', (string) $e->targetLang ?: '?'],
            SdkException::TRANSPORT_ERROR => [$detail],
            SdkException::UNSUPPORTED_LANGUAGE => [(string) ($e->targetLang ?? $e->sourceLang ?? '?')],
            default => [],
        };
        if ($e->errorCode === SdkException::TRANSPORT_ERROR) {
            $detail = ''; // already in the message
        }

        return SupertextException::because($reason, $message, $args, (int) $e->status, $detail, $e);
    }
}
