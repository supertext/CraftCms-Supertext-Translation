<?php

/**
 * @package     Supertext Translation for Craft CMS
 * @copyright   (C) Supertext AG
 * @license     MIT
 */

namespace supertext\crafttranslation\services;

use Craft;
use craft\elements\User;
use craft\helpers\Db;
use craft\helpers\StringHelper;
use supertext\crafttranslation\api\FileExchange;
use supertext\crafttranslation\api\OrderCallback;
use supertext\crafttranslation\api\OrderClient;
use supertext\crafttranslation\api\SupertextClient;
use supertext\crafttranslation\api\SupertextException;
use supertext\crafttranslation\helpers\Messages;
use supertext\crafttranslation\Plugin;
use supertext\crafttranslation\records\OrderRecord;
use supertext\crafttranslation\sdk\Files\TranslationFileError;
use yii\base\Component;

/**
 * Professional (human) translation, ordered from the Supertext box (same order API and flow as the
 * WordPress plugins):
 *
 * 1. quote():  the element's texts as an HTML translation file per target site (the same file as
 *              *Export for translation*), uploaded to Supertext, then a price quote per file, added up.
 *              The uploads wait in Craft's cache under a token (2 hours, for the user who asked).
 * 2. place():  one order per target site with the chosen delivery; ReferenceData is signed with the
 *              site's security key (api/OrderCallback) and CallbackUrl is the public action
 *              `orders/callback`. Each order is kept in the table supertext_orders.
 * 3. Supertext calls back when the translation is done: callback() checks the signature, stores the
 *    status and writes the translated ("Final") file back through the import of *Import translation*
 *    (revision, nested entries, links, *Save translations as drafts*): once per order. refresh() does
 *    the same on demand (History tab of the settings page), for sites Supertext can't reach.
 */
class Orders extends Component
{
    public const STATUS_ORDERING = 'ordering';
    public const STATUS_ORDERED = 'ordered';
    public const STATUS_FAILED = 'failed';

    public const CALLBACK_ACTION = 'supertext-translation/orders/callback';

    private const QUOTE_TTL = 7200;
    private const TYPES_TTL = 43200;
    private const TYPES_TTL_FAILED = 300;

    /** @var callable|null tests: HTTP for the order API */
    public $transport = null;

    public function client(): OrderClient
    {
        $settings = Plugin::getInstance()->getSettings();

        return new OrderClient(
            $settings->getOrderEmail(),
            $settings->getOrderApiKey(),
            $settings->getOrderBaseUrl(),
            $this->transport ?? Translator::guzzleTransport(),
            OrderClient::acceptLanguage(Craft::$app->language),
            SupertextClient::USER_AGENT . '/' . Plugin::getInstance()->getVersion(),
        );
    }

    /**
     * The translation types of the configured ServiceId (in the user's language, cached 12 hours; while
     * the API can't be reached, the three standard types, cached 5 minutes).
     *
     * @return list<array{id: int, orderTypeId: int, name: string, description: string}>
     */
    public function types(): array
    {
        $settings = Plugin::getInstance()->getSettings();
        $key = 'supertext-order-types:' . md5($settings->getOrderBaseUrl() . '|' . $settings->serviceId . '|' . Craft::$app->language . '|' . $settings->getOrderEmail());
        $cache = Craft::$app->getCache();
        $cached = $cache->get($key);
        if (\is_array($cached) && $cached !== []) {
            /** @var list<array{id: int, orderTypeId: int, name: string, description: string}> */
            return $cached;
        }

        try {
            $types = $this->client()->orderTypes($settings->serviceId);
        } catch (SupertextException $e) {
            Craft::warning('Supertext translation types not loaded: ' . $e->getMessage(), __METHOD__);
            $types = [];
        }
        if ($types === []) {
            $cache->set($key, OrderClient::FALLBACK_TYPES, self::TYPES_TTL_FAILED);

            return OrderClient::FALLBACK_TYPES;
        }
        $cache->set($key, $types, self::TYPES_TTL);

        return $types;
    }

    /**
     * Uploads the element's texts for each target site and asks for a price.
     *
     * @param list<int> $targetSiteIds
     * @return array{token: string, currency: string, symbol: string, wordCount: int, deliveries: list<array{id: int, name: string, price: float, date: string, isDefault: bool}>}
     */
    public function quote(int $elementId, int $sourceSiteId, array $targetSiteIds, int $typeId, User $user): array
    {
        $this->requireOrderPermission($user);
        $type = $this->type($typeId);
        $translator = Plugin::getInstance()->getTranslator();
        $settings = Plugin::getInstance()->getSettings();
        $source = $translator->elementInSite($elementId, $sourceSiteId);
        $sourceSite = Craft::$app->getSites()->getSiteById($sourceSiteId);
        if (!$source || !$sourceSite || !Craft::$app->getElements()->canView($source, $user)) {
            throw new SupertextException(Craft::t('supertext-translation', 'This content was not found.'));
        }
        $sourceCode = $settings->sourceCode($sourceSite->handle, $sourceSite->language);

        $client = $this->client();
        $targets = [];
        $quotes = [];
        foreach (array_values(array_unique(array_map('intval', $targetSiteIds))) as $siteId) {
            $site = Craft::$app->getSites()->getSiteById($siteId);
            $target = $site ? $translator->elementInSite($elementId, $siteId) : null;
            if (!$site || !$target || $siteId === $sourceSiteId) {
                throw new SupertextException(Craft::t('supertext-translation', 'This content is not available in this site.'));
            }
            if (!Craft::$app->getElements()->canSave($target, $user)) {
                throw new SupertextException(Craft::t('supertext-translation', 'You are not allowed to edit this content in this site.'));
            }
            if ($this->openOrder($elementId, $siteId) !== null) {
                throw new SupertextException(Craft::t('supertext-translation', '{site}: a professional translation is already on its way.', ['site' => $site->getName()]));
            }
            $targetCode = $settings->targetCode($site->handle, $site->language);
            try {
                $file = $translator->exportFile($elementId, $sourceSiteId, [$siteId], FileExchange::FORMAT_HTML, $user);
            } catch (TranslationFileError) {
                $file = null; // invalid_job: nothing to translate
            }
            if ($file === null) {
                throw new SupertextException(Craft::t('supertext-translation', 'Nothing to translate.'));
            }
            $documentId = $client->uploadFile($file['content'], $file['filename']);
            $quote = $client->quote($type['id'], $type['orderTypeId'], $sourceCode, [$targetCode], [$documentId]);
            $quotes[] = $quote;
            $targets[] = [
                'siteId' => $siteId,
                'targetCode' => $targetCode,
                'documentId' => $documentId,
                'document' => $file['content'],
                'quote' => $quote,
            ];
        }
        if ($targets === []) {
            throw new SupertextException(Craft::t('supertext-translation', 'Choose at least one site.'));
        }

        $combined = OrderClient::combineQuotes($quotes);
        // The quote works without valid credentials; Supertext says whether they would be accepted for the order.
        if ($combined['accountValid'] === false) {
            throw SupertextException::because('order_account_invalid', 'Supertext doesn\'t accept the account email and Order API Key for orders.');
        }
        $token = StringHelper::randomString(32);
        Craft::$app->getCache()->set('supertext-order-quote:' . $token, [
            'userId' => (int) $user->id,
            'elementId' => $elementId,
            'sourceSiteId' => $sourceSiteId,
            'sourceCode' => $sourceCode,
            'title' => Translator::label($source),
            'type' => $type,
            'currency' => $combined['currency'],
            'targets' => $targets,
        ], self::QUOTE_TTL);

        return ['token' => $token] + $combined;
    }

    /**
     * Places the quoted orders with the chosen delivery option.
     *
     * @return list<array{siteId: int, site: string, status: string, orderId?: int, message?: string}>
     */
    public function place(string $token, int $deliveryId, User $user): array
    {
        $this->requireOrderPermission($user);
        $cache = Craft::$app->getCache();
        $quote = preg_match('/^[A-Za-z0-9]{32}$/', $token) ? $cache->get('supertext-order-quote:' . $token) : false;
        if (!\is_array($quote) || (int) $quote['userId'] !== (int) $user->id) {
            throw new SupertextException(Craft::t('supertext-translation', 'The price is no longer valid. Get a new price.'));
        }
        // One order per quote: a second click must not order again.
        $cache->delete('supertext-order-quote:' . $token);

        $client = $this->client();
        $plugin = Plugin::getInstance();
        $results = [];
        foreach ($quote['targets'] as $target) {
            $site = Craft::$app->getSites()->getSiteById((int) $target['siteId']);
            $result = ['siteId' => (int) $target['siteId'], 'site' => $site?->getName() ?? (string) $target['siteId']];
            $delivery = null;
            foreach ($target['quote']['deliveries'] as $option) {
                if ($option['id'] === $deliveryId) {
                    $delivery = $option;
                }
            }
            if ($delivery === null) {
                $results[] = $result + ['status' => 'error', 'message' => Craft::t('supertext-translation', 'This delivery option is not available. Get a new price.')];
                continue;
            }
            if ($this->openOrder((int) $quote['elementId'], (int) $target['siteId']) !== null) {
                $results[] = $result + ['status' => 'error', 'message' => Craft::t('supertext-translation', '{site}: a professional translation is already on its way.', ['site' => $result['site']])];
                continue;
            }

            $record = new OrderRecord();
            $record->uid = StringHelper::UUID();
            $record->elementId = (int) $quote['elementId'];
            $record->sourceSiteId = (int) $quote['sourceSiteId'];
            $record->targetSiteId = (int) $target['siteId'];
            $record->userId = (int) $user->id;
            $record->title = mb_substr((string) $quote['title'], 0, 255);
            $record->typeId = (int) $quote['type']['id'];
            $record->typeName = mb_substr((string) $quote['type']['name'], 0, 255);
            $record->deliveryId = $deliveryId;
            $record->deliveryName = mb_substr($delivery['name'], 0, 255);
            $record->price = number_format($delivery['price'], 2, '.', '');
            $record->currency = (string) $quote['currency'];
            $record->wordCount = (int) $target['quote']['wordCount'];
            $record->dueDate = $delivery['date'] !== '' ? mb_substr($delivery['date'], 0, 40) : null;
            $record->status = self::STATUS_ORDERING;
            $record->document = (string) $target['document'];
            $record->save(false);

            try {
                $ids = $client->createOrder([
                    'DeliveryId' => $deliveryId,
                    'OrderName' => $record->title !== '' ? $record->title : 'Craft #' . $record->elementId,
                    'OrderTypeConfigurationId' => $record->typeId,
                    'ContentType' => 'text/html',
                    'Referrer' => 'Supertext for Craft CMS',
                    'SystemName' => 'Craft CMS',
                    'SystemVersion' => Craft::$app->getVersion(),
                    'ComponentName' => FileExchange::PLUGIN,
                    'ComponentVersion' => $plugin->getVersion(),
                    'SourceLang' => (string) $quote['sourceCode'],
                    'TargetLanguages' => [(string) $target['targetCode']],
                    'ReferenceData' => OrderCallback::reference($record->uid, self::secret()),
                    'CallbackUrl' => $this->callbackUrl(),
                    'Files' => [['Id' => (int) $target['documentId'], 'Comment' => 'Craft CMS content']],
                ]);
                $record->supertextOrderId = $ids[0];
                $record->status = self::STATUS_ORDERED;
                $record->save(false);
                $results[] = $result + ['status' => 'ordered', 'orderId' => $ids[0]];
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

        return $results;
    }

    /**
     * Supertext's call when an order changed (usually: done). Returns the HTTP status to answer with.
     *
     * @return array{status: int, body: array<string, mixed>}
     */
    public function callback(mixed $body): array
    {
        $data = OrderCallback::read($body);
        $uid = OrderCallback::verify($data['reference'], self::secret());
        $record = $uid !== null ? OrderRecord::findOne(['uid' => $uid]) : null;
        if (!$record) {
            return ['status' => 403, 'body' => ['ok' => false, 'message' => 'Invalid or missing ReferenceData.']];
        }
        if ($record->supertextOrderId !== null && $data['orderIds'] !== [] && !\in_array((int) $record->supertextOrderId, $data['orderIds'], true)) {
            return ['status' => 409, 'body' => ['ok' => false, 'message' => 'The order id does not match.']];
        }

        if ($data['status'] !== '') {
            $record->status = mb_substr($data['status'], 0, 40);
        }
        $record->save(false);
        $order = \is_array($body) && array_is_list($body) ? ($body[0] ?? []) : $body;
        $files = OrderClient::finalFiles($order);
        $written = $files !== [] ? $this->writeBack($record, $files) : false;

        return ['status' => 200, 'body' => ['ok' => true, 'orderId' => $record->supertextOrderId, 'written' => $written]];
    }

    /** Asks Supertext for the order's status and writes a finished translation back (once). */
    public function refresh(OrderRecord $record): void
    {
        if ($record->supertextOrderId === null) {
            return;
        }
        $order = $this->client()->getOrder((int) $record->supertextOrderId);
        if (\is_string($order['Status'] ?? null) && $order['Status'] !== '') {
            $record->status = mb_substr($order['Status'], 0, 40);
            $record->save(false);
        }
        $files = OrderClient::finalFiles($order);
        if ($files !== [] && $this->writeBack($record, $files)) {
            // Polled instead of called back: Supertext expects the order to be marked Collected.
            try {
                $this->client()->markCollected((int) $record->supertextOrderId);
            } catch (SupertextException $e) {
                Craft::warning('Supertext order ' . $record->supertextOrderId . ' not marked collected: ' . $e->getMessage(), __METHOD__);
            }
        }
    }

    /**
     * The order credentials check (Supertext's accountcheck, costs nothing).
     *
     * @return array{ok: bool, message: string}
     */
    public function testConnection(): array
    {
        $settings = Plugin::getInstance()->getSettings();
        if (!$settings->ordersConfigured()) {
            return ['ok' => false, 'message' => Messages::noOrderCredentials()];
        }
        try {
            $ok = $this->client()->checkAccount();
        } catch (SupertextException $e) {
            return ['ok' => false, 'message' => Messages::of($e)];
        }

        return $ok
            ? ['ok' => true, 'message' => Craft::t('supertext-translation', 'Supertext accepts the account email and the Order API Key.')]
            : ['ok' => false, 'message' => Messages::of(SupertextException::because('order_account_invalid', ''))];
    }

    /**
     * Downloads the translated files and writes them into the target site, through the import of
     * *Import translation* (overwriting the site's texts: the translation was ordered for it). Once per order.
     *
     * @param list<array{id: int, name: string}> $files
     */
    public function writeBack(OrderRecord $record, array $files): bool
    {
        if ($record->dateWritten !== null) {
            return false;
        }
        $client = $this->client();
        $imported = 0;
        $errors = [];
        foreach ($files as $file) {
            try {
                $content = OrderCallback::restoreHead($record->document, $client->downloadFile($file['id'], $file['name']));
                // Only this order's element and sites: a returned file is written nowhere else.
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
                    }
                }
            } catch (\Throwable $e) {
                if (!$e instanceof SupertextException) {
                    Craft::error($e, __METHOD__);
                }
                $errors[] = $e instanceof TranslationFileError ? Messages::fileError($e->errorCode) : Messages::of($e);
            }
        }

        $record->imported = $imported;
        $record->error = $errors !== [] ? mb_substr(implode(' ', array_unique($errors)), 0, 2000) : null;
        if ($imported > 0) {
            $record->dateWritten = Db::prepareDateForDb(new \DateTime());
        }
        $record->save(false);

        return $imported > 0;
    }

    /**
     * The open order (ordered, not written back yet, not failed) of an element into a site.
     */
    public function openOrder(int $elementId, int $siteId): ?OrderRecord
    {
        /** @var OrderRecord|null */
        return OrderRecord::find()
            ->where(['elementId' => $elementId, 'targetSiteId' => $siteId, 'dateWritten' => null])
            ->andWhere(['not in', 'status', [self::STATUS_FAILED, 'Cancelled', 'Canceled', 'Deleted']])
            ->orderBy(['id' => SORT_DESC])
            ->one();
    }

    /**
     * The orders of an element, newest first, for the Supertext box.
     *
     * @return list<array<string, mixed>>
     */
    public function forElement(int $elementId): array
    {
        $rows = [];
        /** @var OrderRecord $record */
        foreach (OrderRecord::find()->where(['elementId' => $elementId])->orderBy(['id' => SORT_DESC])->limit(20)->all() as $record) {
            $rows[] = self::row($record);
        }

        return $rows;
    }

    /** @return array{id: int, siteId: int, site: string, status: string, written: bool, ordered: string, due: ?string, type: string, delivery: string, price: ?string, currency: string, wordCount: int, orderId: ?int, error: ?string, imported: ?int, title: string, elementId: ?int} */
    public static function row(OrderRecord $record): array
    {
        return [
            'id' => (int) $record->id,
            'elementId' => $record->elementId !== null ? (int) $record->elementId : null,
            'title' => (string) $record->title,
            'siteId' => (int) $record->targetSiteId,
            'site' => Craft::$app->getSites()->getSiteById((int) $record->targetSiteId)?->getName() ?? '',
            'status' => (string) $record->status,
            'written' => $record->dateWritten !== null,
            'ordered' => (string) $record->dateCreated,
            'due' => $record->dueDate,
            'type' => (string) $record->typeName,
            'delivery' => (string) $record->deliveryName,
            'price' => $record->price,
            'currency' => (string) $record->currency,
            'wordCount' => (int) $record->wordCount,
            'orderId' => $record->supertextOrderId !== null ? (int) $record->supertextOrderId : null,
            'error' => $record->error,
            'imported' => $record->imported !== null ? (int) $record->imported : null,
        ];
    }

    /** All orders, or one element's, newest first (the History tab). @return list<OrderRecord> */
    public function all(int $limit = 200, ?int $elementId = null): array
    {
        $query = OrderRecord::find()->orderBy(['id' => SORT_DESC])->limit($limit);
        if ($elementId !== null) {
            $query->where(['elementId' => $elementId]);
        }

        /** @var list<OrderRecord> */
        return $query->all();
    }

    /** The public callback URL (Craft's action URL on the primary site). */
    public function callbackUrl(): string
    {
        $reporting = Plugin::getInstance()->getReporting();
        $siteUrl = $reporting->siteUrl() ?? '';
        $config = Craft::$app->getConfig()->getGeneral();
        $path = $config->actionTrigger . '/' . self::CALLBACK_ACTION;

        return $config->omitScriptNameInUrls
            ? $siteUrl . '/' . $path
            : $siteUrl . '/index.php?' . ($config->pathParam ?: 'p') . '=' . $path;
    }

    /** A Supertext order's page in the account. */
    public static function orderUrl(int $orderId): string
    {
        $settings = Plugin::getInstance()->getSettings();
        $language = strtolower(substr(Craft::$app->language, 0, 2));

        return $settings->getOrderBaseUrl() . (\in_array($language, ['de', 'fr', 'it', 'en'], true) ? $language : 'en') . '/orders/' . $orderId;
    }

    /** The key ReferenceData is signed with: the site's security key. */
    private static function secret(): string
    {
        return (string) Craft::$app->getConfig()->getGeneral()->securityKey;
    }

    private function requireOrderPermission(User $user): void
    {
        if (!$user->can(Plugin::PERMISSION_ORDER)) {
            throw new SupertextException(Craft::t('supertext-translation', 'You are not allowed to order professional translations.'));
        }
        if (!Plugin::getInstance()->getSettings()->ordersConfigured()) {
            throw new SupertextException(Messages::noOrderCredentials());
        }
        if (!Plugin::getInstance()->getSettings()->classicApi) {
            throw new SupertextException(Craft::t('supertext-translation', 'Professional translations can be ordered only with the Classic API. With the platform API, order a reviewed translation instead.'));
        }
    }

    /** @return array{id: int, orderTypeId: int, name: string, description: string} */
    private function type(int $typeId): array
    {
        foreach ($this->types() as $type) {
            if ($type['id'] === $typeId) {
                return $type;
            }
        }

        throw new SupertextException(Craft::t('supertext-translation', 'Choose a translation type.'));
    }
}
