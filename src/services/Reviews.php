<?php

/**
 * @package     Supertext Translation for Craft CMS
 * @copyright   (C) Supertext AG
 * @license     MIT
 */

namespace supertext\crafttranslation\services;

use Craft;
use craft\elements\User;
use craft\db\Query;
use craft\helpers\Db;
use craft\helpers\Json;
use craft\helpers\Queue;
use craft\helpers\StringHelper;
use supertext\crafttranslation\api\FileExchange;
use supertext\crafttranslation\api\OrderCallback;
use supertext\crafttranslation\api\ReviewQuotes;
use supertext\crafttranslation\api\ReviewWebhook;
use supertext\crafttranslation\api\SupertextClient;
use supertext\crafttranslation\api\SupertextException;
use supertext\crafttranslation\helpers\Messages;
use supertext\crafttranslation\jobs\CheckReviewsJob;
use supertext\crafttranslation\Plugin;
use supertext\crafttranslation\records\ReviewRecord;
use supertext\crafttranslation\sdk\Files\ImportedSegment;
use supertext\crafttranslation\sdk\Files\TranslationFileError;
use supertext\crafttranslation\sdk\V2\Webhooks;
use yii\base\Component;

/**
 * Reviewed translation: the AI translation checked by a Supertext linguist (Supertext's "fused"
 * service on the platform API, so only with *Classic API* off), ordered from the Supertext box:
 *
 * 1. quote():  the element's texts as an HTML translation file per target site (the same file as
 *              *Export for translation*), with a price quote per file from `translate/fused/file/quote`,
 *              added up. The files wait in Craft's cache under a token (1 hour, for the user who asked).
 *              With a briefing the service is Optimisation, without it Verification.
 * 2. place():  one order per target site (`translate/fused/file`), kept in the table supertext_reviews;
 *              registers Supertext's webhook for reviewed translations (ensureWebhook()).
 * 3. check():  asks Supertext for the status; when the review is delivered, downloads the file (HTML
 *              comes back as HTML) and writes it into the site through the import of *Import
 *              translation* (revision, nested entries, links, *Save translations as drafts*): once per
 *              review. Supertext's webhook queues it (CheckReviewsJob) as soon as a review is done; the
 *              History tab's *Update status* does it on demand (sites Supertext can't reach). No polling.
 */
class Reviews extends Component
{
    public const STATUS_ORDERING = 'ordering';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';

    public const SERVICE_VERIFICATION = ReviewQuotes::VERIFICATION;
    public const SERVICE_OPTIMISATION = ReviewQuotes::OPTIMISATION;

    private const QUOTE_TTL = 3600;

    /** Briefing used to price Optimisation before the reviewer's briefing is written (the text doesn't change the price). */
    public const QUOTE_BRIEFING = 'Optimisation';

    /** Public: Supertext's webhook for reviewed translations (see actionWebhook()). */
    public const WEBHOOK_ACTION = 'supertext-translation/reviews/webhook';

    /** Row in supertext_state: the registered webhook (id, address, key tag, encrypted secret). */
    private const WEBHOOK_STATE = 'review-webhook';

    /** Expert reviews are offered: an API key with *Classic API* off (the platform API). */
    public function available(): bool
    {
        $settings = Plugin::getInstance()->getSettings();

        return $settings->getApiKey() !== '' && !$settings->classicApi;
    }

    /**
     * Prices the review of the element's texts into each target site.
     *
     * @param list<int> $targetSiteIds
     * @return array{token: string|null, currency?: string, total?: float, wordCount?: int, service?: string, serviceLabel?: string, due?: string, sites: list<array{siteId: int, site: string, price: float, due: string}>, skipped: list<array{siteId: int, site: string, message: string}>}
     */
    public function quote(int $elementId, int $sourceSiteId, array $targetSiteIds, string $briefing, User $user, bool $skipUnavailable = false): array
    {
        // $skipUnavailable (the index action, many items): a site the item isn't in is left out silently; a site
        // that can't be ordered (not allowed, review on its way, nothing to translate, no language) is listed in
        // `skipped` instead of failing the whole item.
        $skipped = [];
        $this->requireReviewPermission($user);
        $translator = Plugin::getInstance()->getTranslator();
        $settings = Plugin::getInstance()->getSettings();
        $source = $translator->elementInSite($elementId, $sourceSiteId);
        $sourceSite = Craft::$app->getSites()->getSiteById($sourceSiteId);
        if (!$source || !$sourceSite || !Craft::$app->getElements()->canView($source, $user)) {
            throw new SupertextException(Craft::t('supertext-translation', 'This content was not found.'));
        }
        $sourceCode = $settings->sourceCode($sourceSite->handle, $sourceSite->language);
        $briefing = SupertextClient::briefing($briefing);

        $client = $translator->client();
        $now = time();
        $targets = [];
        foreach (array_values(array_unique(array_map('intval', $targetSiteIds))) as $siteId) {
            $site = Craft::$app->getSites()->getSiteById($siteId);
            $target = $site ? $translator->elementInSite($elementId, $siteId) : null;
            if (!$site || !$target || $siteId === $sourceSiteId) {
                if ($skipUnavailable) {
                    continue;
                }
                throw new SupertextException(Craft::t('supertext-translation', 'This content is not available in this site.'));
            }
            try {
                if (!Craft::$app->getElements()->canSave($target, $user)) {
                    throw new SupertextException(Craft::t('supertext-translation', 'You are not allowed to edit this content in this site.'));
                }
                if ($this->openReview($elementId, $siteId) !== null) {
                    throw new SupertextException(Craft::t('supertext-translation', '{site}: an expert review is already on its way.', ['site' => $site->getName()]));
                }
                $targetCode = $settings->targetCode($site->handle, $site->language);
                $politeness = $settings->politeness($site->handle);
                try {
                    $file = $translator->exportFile($elementId, $sourceSiteId, [$siteId], FileExchange::FORMAT_HTML, $user);
                } catch (TranslationFileError) {
                    $file = null; // invalid_job: nothing to translate
                }
                if ($file === null) {
                    throw new SupertextException(Craft::t('supertext-translation', 'Nothing to translate.'));
                }
                $quote = $client->quoteReview($file['content'], $file['filename'], $sourceCode, $targetCode, $politeness, $briefing);
                // One entry: the workspace's billing currency (lower-case code).
                $prices = $quote->prices;
                $targets[] = [
                    'siteId' => $siteId,
                    'site' => $site->getName(),
                    'targetCode' => $targetCode,
                    'politeness' => $politeness,
                    'document' => $file['content'],
                    'filename' => $file['filename'],
                    'currency' => strtoupper((string) array_key_first($prices)),
                    'price' => (float) (reset($prices) ?: 0.0),
                    'wordCount' => $quote->wordCount,
                    'seconds' => $quote->estimatedDurationSeconds,
                    'serviceLabel' => $quote->serviceLabel,
                    'briefingApplied' => $quote->briefingApplied,
                ];
            } catch (SupertextException $e) {
                if (!$skipUnavailable) {
                    throw $e;
                }
                $skipped[] = ['siteId' => $siteId, 'site' => $site->getName(), 'message' => $e->getMessage()];
            }
        }
        if ($targets === []) {
            if ($skipUnavailable) {
                return ['token' => null, 'sites' => [], 'skipped' => $skipped];
            }
            throw new SupertextException(Craft::t('supertext-translation', 'Choose at least one site.'));
        }

        $token = StringHelper::randomString(32);
        Craft::$app->getCache()->set('supertext-review-quote:' . $token, [
            'userId' => (int) $user->id,
            'elementId' => $elementId,
            'sourceSiteId' => $sourceSiteId,
            'sourceCode' => $sourceCode,
            'title' => Translator::label($source),
            'briefing' => $briefing,
            'targets' => $targets,
        ], self::QUOTE_TTL);

        $quotes = array_map(static fn (array $t): array => [
            'siteId' => $t['siteId'],
            'site' => $t['site'],
            'currency' => $t['currency'],
            'price' => $t['price'],
            'wordCount' => $t['wordCount'],
            'seconds' => $t['seconds'],
            'serviceLabel' => $t['serviceLabel'],
            'briefingApplied' => $t['briefingApplied'],
        ], $targets);

        return ['token' => $token, 'skipped' => $skipped] + ReviewQuotes::combine($quotes, $now);
    }

    /** At most this many elements in one combined order (the index action). */
    public const MAX_BATCH_ITEMS = 50;

    /**
     * Prices a combined order (index action): per target site, one HTML file with the texts of all the given
     * elements that can be ordered there, so one order per site instead of one per element and site (Supertext
     * charges a minimum per order). An element that isn't in a site is left out of that site silently; one
     * that can't be ordered there (not allowed, review on its way, nothing to translate) is listed in `skipped`.
     *
     * @param list<int> $elementIds
     * @param list<int> $targetSiteIds
     * @return array{token: string|null, skipped: list<array{title: string, site: string, message: string}>, currency?: string, total?: float, wordCount?: int, service?: string, serviceLabel?: string, due?: string, sites: list<array{siteId: int, site: string, price: float, due: string, items: int}>}
     */
    public function quoteBatch(array $elementIds, int $sourceSiteId, array $targetSiteIds, string $briefing, User $user): array
    {
        $this->requireReviewPermission($user);
        $elementIds = array_values(array_unique(array_map('intval', $elementIds)));
        if (\count($elementIds) > self::MAX_BATCH_ITEMS) {
            throw new SupertextException(Craft::t('supertext-translation', 'Select at most {max} items for an expert review.', ['max' => self::MAX_BATCH_ITEMS]));
        }
        $translator = Plugin::getInstance()->getTranslator();
        $settings = Plugin::getInstance()->getSettings();
        $sourceSite = Craft::$app->getSites()->getSiteById($sourceSiteId);
        if (!$sourceSite) {
            throw new SupertextException(Craft::t('supertext-translation', 'This content was not found.'));
        }
        $sourceCode = $settings->sourceCode($sourceSite->handle, $sourceSite->language);
        $briefing = SupertextClient::briefing($briefing);

        // The source texts of each element, once.
        $sources = [];
        foreach ($elementIds as $elementId) {
            $source = $translator->elementInSite($elementId, $sourceSiteId);
            if ($source && Craft::$app->getElements()->canView($source, $user)) {
                $sources[$elementId] = ['title' => Translator::label($source), 'segments' => $translator->fileSegments($translator->collectUnits($source))];
            }
        }

        $client = $translator->client();
        $batch = StringHelper::UUID();
        $now = time();
        $targets = [];
        $skipped = [];
        foreach (array_values(array_unique(array_map('intval', $targetSiteIds))) as $siteId) {
            $site = Craft::$app->getSites()->getSiteById($siteId);
            if (!$site || $siteId === $sourceSiteId) {
                continue;
            }
            $items = [];
            $segments = [];
            foreach ($sources as $elementId => $source) {
                $target = $translator->elementInSite($elementId, $siteId);
                if (!$target) {
                    continue;
                }
                $message = null;
                if (!Craft::$app->getElements()->canSave($target, $user)) {
                    $message = Craft::t('supertext-translation', 'You are not allowed to edit this content in this site.');
                } elseif ($this->openReview($elementId, $siteId) !== null) {
                    $message = Craft::t('supertext-translation', '{site}: an expert review is already on its way.', ['site' => $site->getName()]);
                } elseif (array_filter($source['segments'], static fn (array $s): bool => trim($s['text']) !== '') === []) {
                    $message = Craft::t('supertext-translation', 'Nothing to translate.');
                }
                if ($message !== null) {
                    $skipped[] = ['title' => $source['title'], 'site' => $site->getName(), 'message' => $message];
                    continue;
                }
                $items[] = ['elementId' => $elementId, 'title' => $source['title']];
                array_push($segments, ...$source['segments']);
            }
            if ($items === []) {
                continue;
            }
            try {
                $targetCode = $settings->targetCode($site->handle, $site->language);
                $politeness = $settings->politeness($site->handle);
                $file = FileExchange::exportBatch($batch, $sourceSiteId, $sourceCode, ['siteId' => $siteId, 'handle' => $site->handle, 'language' => $targetCode], $segments);
                if ($file === null) {
                    continue;
                }
                $quote = $client->quoteReview($file['content'], $file['filename'], $sourceCode, $targetCode, $politeness, $briefing);
            } catch (SupertextException $e) {
                $skipped[] = ['title' => '', 'site' => $site->getName(), 'message' => Messages::of($e)];
                continue;
            }
            $prices = $quote->prices;
            $targets[] = [
                'siteId' => $siteId,
                'site' => $site->getName(),
                'targetCode' => $targetCode,
                'politeness' => $politeness,
                'document' => $file['content'],
                'filename' => $file['filename'],
                'currency' => strtoupper((string) array_key_first($prices)),
                'price' => (float) (reset($prices) ?: 0.0),
                'wordCount' => $quote->wordCount,
                'seconds' => $quote->estimatedDurationSeconds,
                'serviceLabel' => $quote->serviceLabel,
                'briefingApplied' => $quote->briefingApplied,
                'items' => $items,
            ];
        }
        if ($targets === []) {
            return ['token' => null, 'sites' => [], 'skipped' => $skipped];
        }

        $token = StringHelper::randomString(32);
        Craft::$app->getCache()->set('supertext-review-quote:' . $token, [
            'userId' => (int) $user->id,
            'batch' => $batch,
            'sourceSiteId' => $sourceSiteId,
            'sourceCode' => $sourceCode,
            'briefing' => $briefing,
            'targets' => $targets,
        ], self::QUOTE_TTL);

        $combined = ReviewQuotes::combine(array_map(static fn (array $t): array => [
            'siteId' => $t['siteId'],
            'site' => $t['site'],
            'currency' => $t['currency'],
            'price' => $t['price'],
            'wordCount' => $t['wordCount'],
            'seconds' => $t['seconds'],
            'serviceLabel' => $t['serviceLabel'],
            'briefingApplied' => $t['briefingApplied'],
        ], $targets), $now);
        foreach ($combined['sites'] as $i => $site) {
            $combined['sites'][$i]['items'] = \count($targets[$i]['items']);
        }

        return ['token' => $token, 'skipped' => $skipped] + $combined;
    }

    /**
     * Places the quoted reviews (one order per site).
     *
     * @return list<array{siteId: int, site: string, status: string, message?: string}>
     */
    public function place(string $token, User $user, ?string $briefing = null): array
    {
        $this->requireReviewPermission($user);
        $cache = Craft::$app->getCache();
        $quote = preg_match('/^[A-Za-z0-9]{32}$/', $token) ? $cache->get('supertext-review-quote:' . $token) : false;
        if (!\is_array($quote) || (int) $quote['userId'] !== (int) $user->id) {
            throw new SupertextException(Craft::t('supertext-translation', 'The price is no longer valid. Get a new price.'));
        }
        // Optimisation may have been priced before the briefing was written: the order needs it.
        if ($quote['briefing'] !== null && SupertextClient::briefing($briefing) === null) {
            throw new SupertextException(Craft::t('supertext-translation', 'Write a briefing for your reviewer: an optimised review needs one.'));
        }
        // One order per quote: a second click must not order again.
        $cache->delete('supertext-review-quote:' . $token);
        // The briefing's text doesn't change the price, only whether there is one (Optimisation or
        // Verification), so the box doesn't ask for a new price while it is typed: the order takes the final
        // text. It can't turn a Verification quote into Optimisation or back.
        $briefing = $briefing !== null ? SupertextClient::briefing($briefing) : null;
        if ($quote['briefing'] !== null && $briefing !== null) {
            $quote['briefing'] = $briefing;
        }

        if (isset($quote['batch'])) {
            return $this->placeBatch($quote, $user);
        }

        $client = Plugin::getInstance()->getTranslator()->client();
        $results = [];
        $ordered = false;
        foreach ($quote['targets'] as $target) {
            $result = ['siteId' => (int) $target['siteId'], 'site' => (string) $target['site']];
            if ($this->openReview((int) $quote['elementId'], (int) $target['siteId']) !== null) {
                $results[] = $result + ['status' => 'error', 'message' => Craft::t('supertext-translation', '{site}: an expert review is already on its way.', ['site' => $result['site']])];
                continue;
            }

            $record = new ReviewRecord();
            $record->uid = StringHelper::UUID();
            $record->elementId = (int) $quote['elementId'];
            $record->sourceSiteId = (int) $quote['sourceSiteId'];
            $record->targetSiteId = (int) $target['siteId'];
            $record->userId = (int) $user->id;
            $record->title = mb_substr((string) $quote['title'], 0, 255);
            $record->service = $quote['briefing'] !== null ? self::SERVICE_OPTIMISATION : self::SERVICE_VERIFICATION;
            $record->serviceLabel = mb_substr((string) $target['serviceLabel'], 0, 255);
            $record->briefing = $quote['briefing'];
            $record->price = number_format((float) $target['price'], 2, '.', '');
            $record->currency = (string) $target['currency'];
            $record->wordCount = (int) $target['wordCount'];
            $record->status = self::STATUS_ORDERING;
            $record->document = (string) $target['document'];
            $record->save(false);

            try {
                $order = $client->orderReview(
                    (string) $target['document'],
                    (string) $target['filename'],
                    (string) $quote['sourceCode'],
                    (string) $target['targetCode'],
                    (string) $target['politeness'],
                    $quote['briefing'],
                );
                $record->translationId = mb_substr($order->translationId, 0, 64);
                $record->serviceLabel = mb_substr($order->serviceLabel, 0, 255);
                $record->status = self::STATUS_IN_PROGRESS;
                $record->dueDate = gmdate('Y-m-d\TH:i:s\Z', time() + max(0, (int) $target['seconds']));
                $record->save(false);
                $results[] = $result + ['status' => 'ordered'];
                $ordered = true;
            } catch (\Throwable $e) {
                if (!$e instanceof SupertextException) {
                    Craft::error($e, __METHOD__);
                }
                $record->status = self::STATUS_FAILED;
                $record->error = Messages::of($e);
                $record->save(false);
                $results[] = $result + ['status' => 'error', 'message' => Messages::of($e)];
            }
        }
        if ($ordered) {
            $this->ensureWebhook();
        }

        return $results;
    }

    /**
     * Places a combined order (quoteBatch()): one order per target site, one row per element and site that
     * share the order's translationId and the batch. The price and words are on the site's first row.
     *
     * @param array<string, mixed> $quote
     * @return list<array{siteId: int, site: string, status: string, items: int, message?: string}>
     */
    private function placeBatch(array $quote, User $user): array
    {
        $client = Plugin::getInstance()->getTranslator()->client();
        $results = [];
        $ordered = false;
        foreach ($quote['targets'] as $target) {
            $result = ['siteId' => (int) $target['siteId'], 'site' => (string) $target['site'], 'items' => \count($target['items'])];
            $records = [];
            foreach ($target['items'] as $i => $item) {
                $record = new ReviewRecord();
                $record->uid = StringHelper::UUID();
                $record->batch = (string) $quote['batch'];
                $record->elementId = (int) $item['elementId'];
                $record->sourceSiteId = (int) $quote['sourceSiteId'];
                $record->targetSiteId = (int) $target['siteId'];
                $record->userId = (int) $user->id;
                $record->title = mb_substr((string) $item['title'], 0, 255);
                $record->service = $quote['briefing'] !== null ? self::SERVICE_OPTIMISATION : self::SERVICE_VERIFICATION;
                $record->serviceLabel = mb_substr((string) $target['serviceLabel'], 0, 255);
                $record->briefing = $quote['briefing'];
                $record->price = $i === 0 ? number_format((float) $target['price'], 2, '.', '') : null;
                $record->currency = (string) $target['currency'];
                $record->wordCount = $i === 0 ? (int) $target['wordCount'] : 0;
                $record->status = self::STATUS_ORDERING;
                $record->document = (string) $target['document'];
                $record->save(false);
                $records[] = $record;
            }

            try {
                $order = $client->orderReview(
                    (string) $target['document'],
                    (string) $target['filename'],
                    (string) $quote['sourceCode'],
                    (string) $target['targetCode'],
                    (string) $target['politeness'],
                    $quote['briefing'],
                );
                foreach ($records as $record) {
                    $record->translationId = mb_substr($order->translationId, 0, 64);
                    $record->serviceLabel = mb_substr($order->serviceLabel, 0, 255);
                    $record->status = self::STATUS_IN_PROGRESS;
                    $record->dueDate = gmdate('Y-m-d\TH:i:s\Z', time() + max(0, (int) $target['seconds']));
                    $record->save(false);
                }
                $results[] = $result + ['status' => 'ordered'];
                $ordered = true;
            } catch (\Throwable $e) {
                if (!$e instanceof SupertextException) {
                    Craft::error($e, __METHOD__);
                }
                foreach ($records as $record) {
                    $record->status = self::STATUS_FAILED;
                    $record->error = Messages::of($e);
                    $record->save(false);
                }
                $results[] = $result + ['status' => 'error', 'message' => Messages::of($e)];
            }
        }
        if ($ordered) {
            $this->ensureWebhook();
        }

        return $results;
    }

    /** The webhook's public address (Craft's action URL on the primary site), or null without a site URL. */
    public function webhookUrl(): ?string
    {
        $siteUrl = Plugin::getInstance()->getReporting()->siteUrl();
        if ($siteUrl === null) {
            return null;
        }
        $config = Craft::$app->getConfig()->getGeneral();
        $path = $config->actionTrigger . '/' . self::WEBHOOK_ACTION;

        return $config->omitScriptNameInUrls
            ? $siteUrl . '/' . $path
            : $siteUrl . '/index.php?' . ($config->pathParam ?: 'p') . '=' . $path;
    }

    /**
     * Registers Supertext's webhook for reviewed translations once per site address and key (after the first
     * order), so a delivered review is written within seconds. Only for public https addresses; never fails
     * an order: without the webhook, the queue job's polling picks the review up.
     */
    public function ensureWebhook(): void
    {
        $url = $this->webhookUrl();
        $settings = Plugin::getInstance()->getSettings();
        if ($url === null || !ReviewWebhook::isPublicUrl($url) || !$this->available()) {
            return;
        }
        $tag = ReviewWebhook::keyTag($settings->getApiKey());
        $stored = self::webhookState();
        if (ReviewWebhook::isCurrent($stored, $url, $tag)) {
            return;
        }
        $client = Plugin::getInstance()->getTranslator()->client();
        try {
            if ($stored !== null && \is_string($stored['id'] ?? null) && ($stored['key'] ?? null) === $tag) {
                try {
                    $client->deleteWebhook($stored['id']); // the old address, same workspace
                } catch (\Throwable) {
                    // gone already
                }
            }
            $webhook = $client->registerReviewWebhook($url);
            if ($webhook->secret === null || $webhook->secret === '') {
                return;
            }
            self::saveWebhookState([
                'id' => $webhook->id,
                'url' => $url,
                'key' => $tag,
                'secret' => base64_encode(Craft::$app->getSecurity()->encryptByKey($webhook->secret)),
            ]);
        } catch (\Throwable $e) {
            Craft::warning('Supertext webhook for reviewed translations not registered: ' . $e->getMessage(), __METHOD__);
        }
    }

    /**
     * Supertext's webhook call: verifies the signature with the stored secret and queues a check of the review
     * it names (the check fetches status and file from Supertext; nothing from the call itself is written).
     *
     * @param array<string, string|list<string>> $headers
     * @return int HTTP status for the answer
     */
    public function handleWebhook(array $headers, string $rawBody): int
    {
        $stored = self::webhookState();
        $secret = \is_string($stored['secret'] ?? null) ? base64_decode($stored['secret'], true) : false;
        $secret = $secret !== false ? Craft::$app->getSecurity()->decryptByKey($secret) : false;
        if (!\is_string($secret) || $secret === '') {
            return 404;
        }
        try {
            $event = Webhooks::verify($secret, $headers, $rawBody);
        } catch (\Throwable) {
            return 401;
        }
        $translationId = ReviewWebhook::translationId($event);
        if ($translationId === null) {
            return 200; // webhook.test or an event this site doesn't need
        }
        /** @var ReviewRecord|null $record */
        $record = ReviewRecord::find()->where(['translationId' => $translationId, 'dateWritten' => null])->one();
        if ($record !== null && $record->status === self::STATUS_IN_PROGRESS) {
            Queue::push(new CheckReviewsJob(['reviewId' => (int) $record->id]));
        }

        return 200;
    }

    /** @return array<string, mixed>|null */
    private static function webhookState(): ?array
    {
        $value = (new Query())->select(['value'])->from(Reporting::STATE_TABLE)->where(['name' => self::WEBHOOK_STATE])->scalar();
        $state = \is_string($value) ? Json::decodeIfJson($value) : null;

        return \is_array($state) ? $state : null;
    }

    /** @param array<string, mixed> $state */
    private static function saveWebhookState(array $state): void
    {
        Db::upsert(Reporting::STATE_TABLE, ['name' => self::WEBHOOK_STATE, 'value' => Json::encode($state)]);
    }

    /** Asks Supertext where the review has got to and writes a delivered one into the site (once). */
    public function check(ReviewRecord $record): void
    {
        if ($record->translationId === null || $record->dateWritten !== null || $record->status === self::STATUS_FAILED) {
            return;
        }
        $client = Plugin::getInstance()->getTranslator()->client();
        $status = $client->reviewStatus((string) $record->translationId);
        $record->dateChecked = Db::prepareDateForDb(new \DateTime());
        // A combined order: every element's row shares the order (and its status).
        $records = $record->batch !== null ? self::orderRows($record) : [$record];
        foreach ($records as $row) {
            $row->dateChecked = $record->dateChecked;
        }
        if ($status->status === self::STATUS_FAILED) {
            foreach ($records as $row) {
                $row->status = self::STATUS_FAILED;
                $row->error = $status->error !== null && $status->error !== ''
                    ? mb_substr($status->error, 0, 2000)
                    : Craft::t('supertext-translation', 'Supertext could not complete the review.');
                $row->save(false);
            }

            return;
        }
        if ($status->status === self::STATUS_COMPLETED) {
            $content = $client->downloadReview((string) $record->translationId);
            if ($content !== null) {
                foreach ($records as $row) {
                    $row->status = self::STATUS_COMPLETED;
                    $row->save(false);
                }
                $record->batch !== null ? $this->writeBackBatch($records, $content) : $this->writeBack($record, $content);

                return;
            }
        }
        foreach ($records as $row) {
            $row->save(false);
        }
    }

    /**
     * Writes a delivered review into the site again (for example after a fix in the import): downloads it
     * again and writes every item of its order, overwriting the texts there. Nothing changes until it's delivered.
     */
    public function rewrite(ReviewRecord $record): void
    {
        if ($record->translationId === null || $record->status === self::STATUS_FAILED) {
            return;
        }
        /** @var list<ReviewRecord> $rows */
        $rows = ReviewRecord::find()->where(['translationId' => $record->translationId])->andWhere($record->batch !== null ? ['batch' => $record->batch] : ['id' => $record->id])->all();
        foreach ($rows as $row) {
            if ((int) $row->id === (int) $record->id) {
                $row = $record;
            }
            $row->dateWritten = null;
            $row->save(false);
        }
        $this->check($record);
        $record->refresh();
    }

    /**
     * What an import left out of the site, for the History tab; null when every text was written.
     *
     * @param array<string, int> $counts
     */
    public static function leftOut(array $counts): ?string
    {
        $count = (int) ($counts[ImportedSegment::INVALID_MARKUP] ?? 0) + (int) ($counts[ImportedSegment::MISSING] ?? 0) + (int) ($counts[ImportedSegment::UNTRANSLATED] ?? 0);

        return $count > 0
            ? Craft::t('supertext-translation', '{count, plural, =1{One text was} other{# texts were}} not written: missing in the delivered file, or with links or formatting that don’t match the current text.', ['count' => $count])
            : null;
    }

    /**
     * The rows of a combined order that aren't written yet (all elements of one target site).
     *
     * @return list<ReviewRecord>
     */
    private static function orderRows(ReviewRecord $record): array
    {
        /** @var list<ReviewRecord> $rows */
        $rows = ReviewRecord::find()->where(['translationId' => $record->translationId, 'batch' => $record->batch, 'dateWritten' => null])->orderBy(['id' => SORT_ASC])->all();

        return $rows !== [] ? $rows : [$record];
    }

    /**
     * Writes a delivered combined file into each element of the order (its own texts only), once per row.
     *
     * @param list<ReviewRecord> $records
     */
    public function writeBackBatch(array $records, string $content): void
    {
        $first = $records[0];
        $errors = [];
        $results = [];
        try {
            $content = OrderCallback::restoreHead($first->document, $content);
            $items = array_map(static fn (ReviewRecord $r): array => ['elementId' => (int) $r->elementId, 'sourceSiteId' => (int) $r->sourceSiteId, 'targetSiteId' => (int) $r->targetSiteId], array_values(array_filter($records, static fn (ReviewRecord $r): bool => $r->elementId !== null)));
            foreach (Plugin::getInstance()->getTranslator()->importBatch($content, FileExchange::batchReference((string) $first->batch, (int) $first->sourceSiteId, (int) $first->targetSiteId), $items) as $result) {
                $results[(int) $result['entryId']] = $result;
            }
        } catch (\Throwable $e) {
            if (!$e instanceof SupertextException && !$e instanceof TranslationFileError) {
                Craft::error($e, __METHOD__);
            }
            $errors[] = $e instanceof TranslationFileError ? Messages::fileError($e->errorCode) : Messages::of($e);
        }
        foreach ($records as $record) {
            $result = $results[(int) $record->elementId] ?? null;
            $record->imported = (int) ($result['imported'] ?? 0);
            $rowErrors = $errors;
            if ($result !== null && $result['error'] !== null) {
                $rowErrors[] = (string) ($result['message'] ?? $result['error']);
            } elseif ($result !== null && ($note = self::leftOut($result['counts'])) !== null) {
                $rowErrors[] = $note;
            } elseif ($result === null && $errors === []) {
                $rowErrors[] = Craft::t('supertext-translation', 'This content was not found.');
            }
            $record->error = $rowErrors !== [] ? mb_substr(implode(' ', array_unique($rowErrors)), 0, 2000) : null;
            if ($record->imported > 0) {
                $record->dateWritten = Db::prepareDateForDb(new \DateTime());
            }
            $record->save(false);
        }
    }


    /**
     * Writes the reviewed file into the target site, through the import of *Import translation*
     * (overwriting the site's texts: the review was ordered for it). Once per review.
     */
    public function writeBack(ReviewRecord $record, string $content): bool
    {
        if ($record->dateWritten !== null) {
            return false;
        }
        $imported = 0;
        $errors = [];
        try {
            // The file comes back as it was sent; keep its <head> (reference and source texts) in case it doesn't.
            $content = OrderCallback::restoreHead($record->document, $content);
            // Only this review's element and sites: a returned file is written nowhere else.
            foreach (FileExchange::read($content) as $job) {
                $reference = FileExchange::parseReference($job->reference);
                if ($reference === null || $reference['entryId'] !== (int) $record->elementId || $reference['sourceSiteId'] !== (int) $record->sourceSiteId || $reference['targetSiteId'] !== (int) $record->targetSiteId) {
                    throw new SupertextException(Craft::t('supertext-translation', 'The translated file doesn\'t belong to this order.'));
                }
            }
            foreach (Plugin::getInstance()->getTranslator()->importFile($content, true, true) as $result) {
                if ($result['error'] !== null) {
                    $errors[] = (string) ($result['message'] ?? $result['error']);
                } elseif ((int) $result['entryId'] === (int) $record->elementId && (int) $result['siteId'] === (int) $record->targetSiteId) {
                    $imported += (int) $result['imported'];
                    if (($note = self::leftOut($result['counts'])) !== null) {
                        $errors[] = $note;
                    }
                }
            }
        } catch (\Throwable $e) {
            if (!$e instanceof SupertextException && !$e instanceof TranslationFileError) {
                Craft::error($e, __METHOD__);
            }
            $errors[] = $e instanceof TranslationFileError ? Messages::fileError($e->errorCode) : Messages::of($e);
        }

        $record->imported = $imported;
        $record->error = $errors !== [] ? mb_substr(implode(' ', array_unique($errors)), 0, 2000) : null;
        if ($imported > 0) {
            $record->dateWritten = Db::prepareDateForDb(new \DateTime());
        }
        $record->save(false);

        return $imported > 0;
    }

    /** The open review (ordered, not delivered or failed yet) of an element into a site. */
    public function openReview(int $elementId, int $siteId): ?ReviewRecord
    {
        /** @var ReviewRecord|null */
        return ReviewRecord::find()
            ->where(['elementId' => $elementId, 'targetSiteId' => $siteId, 'dateWritten' => null])
            ->andWhere(['status' => [self::STATUS_ORDERING, self::STATUS_IN_PROGRESS]])
            ->orderBy(['id' => SORT_DESC])
            ->one();
    }

    /**
     * The reviews of an element, newest first, for the Supertext box.
     *
     * @return list<array<string, mixed>>
     */
    public function forElement(int $elementId): array
    {
        $rows = [];
        /** @var ReviewRecord $record */
        foreach (ReviewRecord::find()->where(['elementId' => $elementId])->orderBy(['id' => SORT_DESC])->limit(20)->all() as $record) {
            $rows[] = self::row($record);
        }

        return $rows;
    }

    /** All reviews, or one element's, newest first (the History tab). @return list<ReviewRecord> */
    public function all(int $limit = 200, ?int $elementId = null): array
    {
        $query = ReviewRecord::find()->orderBy(['id' => SORT_DESC])->limit($limit);
        if ($elementId !== null) {
            $query->where(['elementId' => $elementId]);
        }

        /** @var list<ReviewRecord> */
        return $query->all();
    }

    /** @return array{id: int, elementId: ?int, title: string, siteId: int, site: string, status: string, open: bool, written: bool, ordered: string, due: ?string, service: string, serviceLabel: string, briefing: ?string, price: ?string, currency: string, wordCount: int, translationId: ?string, error: ?string, imported: ?int, checked: ?string, batch: ?string, batchItems: int} */
    public static function row(ReviewRecord $record): array
    {
        $written = $record->dateWritten !== null;

        return [
            'id' => (int) $record->id,
            'elementId' => $record->elementId !== null ? (int) $record->elementId : null,
            'title' => (string) $record->title,
            'siteId' => (int) $record->targetSiteId,
            'site' => Craft::$app->getSites()->getSiteById((int) $record->targetSiteId)?->getName() ?? '',
            'status' => (string) $record->status,
            'open' => !$written && \in_array($record->status, [self::STATUS_ORDERING, self::STATUS_IN_PROGRESS], true),
            'written' => $written,
            'ordered' => (string) $record->dateCreated,
            'due' => $record->dueDate,
            'service' => (string) $record->service,
            'serviceLabel' => (string) $record->serviceLabel,
            'briefing' => $record->briefing,
            'price' => $record->price,
            'currency' => (string) $record->currency,
            'wordCount' => (int) $record->wordCount,
            'translationId' => $record->translationId,
            'error' => $record->error,
            'imported' => $record->imported !== null ? (int) $record->imported : null,
            'checked' => $record->dateChecked,
            'batch' => $record->batch,
            'batchItems' => $record->batch !== null ? (int) ReviewRecord::find()->where(['batch' => $record->batch, 'targetSiteId' => $record->targetSiteId])->count() : 1,
        ];
    }

    private function requireReviewPermission(User $user): void
    {
        if (!$user->can(Plugin::PERMISSION_ORDER)) {
            throw new SupertextException(Craft::t('supertext-translation', 'You are not allowed to order professional translations.'));
        }
        if (!$this->available()) {
            throw SupertextException::because('review_needs_platform_api', 'Expert review uses Supertext’s platform API: turn off Classic API in the plugin settings and enter a workspace key.');
        }
    }
}
