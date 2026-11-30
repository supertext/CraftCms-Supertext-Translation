<?php

/**
 * @package     Supertext Translation for Craft CMS
 * @copyright   (C) Supertext AG
 * @license     MIT
 */

namespace supertext\crafttranslation\api;

/**
 * Supertext's order API for professional (human) translation, the same calls as the WordPress
 * plugins: HTTP Basic with the Supertext account's email and its Order API Key. Reference:
 * https://github.com/supertext/supertext-order-api-documentation
 *
 *   GET  api/v1/translation/accountcheck     the credential check (JSON true / false; HTTP 200 either way)
 *   GET  api/v1/util/ordertype/{serviceId}   the translation types (BASIC, PREMIUM, CREATIVE …)
 *   POST api/v1/files/files                  upload the document (multipart; DocumentTypeId 1 = original)
 *   POST api/v1/translation/quote            price and delivery options for uploaded documents
 *   POST api/v1.1/translation/order          place the order (one per target language)
 *   GET  api/v1/order/{id}                   the order with its status and files
 *   GET  storage/file/{id}/{name}            download a file (the translation is the "Final" one)
 *   PUT  api/v1/order/status/{id}/9          mark an order Collected (needed when polling, not with the callback)
 *
 * The API answers in the language of `Accept-Language` (type names, delivery options, errors).
 * Errors come out as SupertextException with a reason Messages::of() translates.
 *
 * Has no Craft dependencies (tests/unit/OrderClientTest.php).
 */
final class OrderClient
{
    public const LIVE = 'https://www.supertext.com/';
    public const STAGING = 'https://staging.supertext.com/';
    public const TESTING = 'https://testing.supertext.com/';

    /** Where customers find their Order API Key. */
    public const ACCOUNT_SETTINGS_URL = 'https://www.supertext.com/services/customer/accountsettings';

    /** The ServiceId whose types are offered unless the settings name another one. */
    public const DEFAULT_SERVICE_ID = 46;

    /** DocumentTypeId of an uploaded file: the original to translate. */
    public const DOCUMENT_ORIGINAL = 1;

    /** The translation types of ServiceId 46, used while the API can't be reached. */
    public const FALLBACK_TYPES = [
        ['id' => 166, 'orderTypeId' => 54, 'name' => 'Translation BASIC', 'description' => 'For general texts with a limited reach'],
        ['id' => 167, 'orderTypeId' => 55, 'name' => 'Translation PREMIUM', 'description' => 'For demanding content where every word counts'],
        ['id' => 168, 'orderTypeId' => 56, 'name' => 'Translation CREATIVE', 'description' => 'For creative content, newsletters, campaigns, etc.'],
    ];

    /** @var callable(string, string, array<string, string>, ?string, ?float): array{status: int, body: string, headers: array<string, string>} */
    private $transport;

    /**
     * @param callable(string $method, string $url, array<string, string> $headers, ?string $body, ?float $timeout): array{status: int, body: string, headers: array<string, string>} $transport
     * @param string $acceptLanguage e.g. `de-CH,de;q=0.9` ('' = none)
     */
    public function __construct(
        private readonly string $email,
        private readonly string $apiKey,
        private readonly string $baseUrl,
        callable $transport,
        private readonly string $acceptLanguage = '',
        private readonly string $userAgent = SupertextClient::USER_AGENT,
    ) {
        $this->transport = $transport;
    }

    public static function baseUrlFor(string $environment, string $custom = ''): string
    {
        $custom = trim($custom);
        if ($custom !== '') {
            return rtrim($custom, '/') . '/';
        }

        return match ($environment) {
            'staging' => self::STAGING,
            'testing' => self::TESTING,
            default => self::LIVE,
        };
    }

    /** `de-CH` → `de-CH,de;q=0.9`; `en` → `en` (the control panel language of the user). */
    public static function acceptLanguage(string $language): string
    {
        $parts = preg_split('/[-_]/', trim($language)) ?: [];
        $lang = strtolower((string) ($parts[0] ?? ''));
        if (!preg_match('/^[a-z]{2,3}$/', $lang)) {
            return 'en';
        }
        $region = (string) ($parts[1] ?? '');

        return preg_match('/^[A-Za-z]{2}$/', $region) ? $lang . '-' . strtoupper($region) . ',' . $lang . ';q=0.9' : $lang;
    }

    /** Order status ids. */
    public const STATUS_DELIVERED = 8;
    public const STATUS_COLLECTED = 9;

    /**
     * The credential check (costs nothing): true when Supertext accepts the account email and the
     * Order API Key. The order types and the quote don't check them; only this and the order do.
     */
    public function checkAccount(): bool
    {
        return $this->json('GET', 'api/v1/translation/accountcheck', null, 15.0) === true;
    }

    /** After a polled order was written back: marks it Collected, as Supertext expects. */
    public function markCollected(int $orderId): void
    {
        $this->request('PUT', 'api/v1/order/status/' . $orderId . '/' . self::STATUS_COLLECTED, null);
    }

    public function isConfigured(): bool
    {
        return $this->email !== '' && $this->apiKey !== '';
    }

    /**
     * The translation types of a ServiceId, in the API's order.
     *
     * @return list<array{id: int, orderTypeId: int, name: string, description: string}>
     */
    public function orderTypes(int $serviceId): array
    {
        return self::parseOrderTypes($this->json('GET', 'api/v1/util/ordertype/' . $serviceId, null, 15.0));
    }

    /**
     * @param mixed $raw the decoded `util/ordertype` answer
     * @return list<array{id: int, orderTypeId: int, name: string, description: string}>
     */
    public static function parseOrderTypes(mixed $raw): array
    {
        $types = [];
        foreach (\is_array($raw) ? $raw : [] as $entry) {
            $id = \is_array($entry) ? (int) ($entry['OrderTypeConfigurationId'] ?? 0) : 0;
            if ($id <= 0) {
                continue;
            }
            $name = trim((string) ($entry['Name'] ?? ''));
            $short = trim((string) ($entry['ShortDescription'] ?? ''));
            $types[] = [
                'id' => $id,
                'orderTypeId' => (int) ($entry['OrderTypeId'] ?? 0),
                'name' => $name !== '' ? $name : (string) $id,
                'description' => $short !== '' ? $short : trim((string) ($entry['Description'] ?? '')),
            ];
        }

        return $types;
    }

    /** Uploads a document and returns its DocumentId. */
    public function uploadFile(string $content, string $filename, string $contentType = 'text/html', int $documentTypeId = self::DOCUMENT_ORIGINAL): int
    {
        $boundary = 'supertext-' . bin2hex(random_bytes(12));
        $body = '';
        foreach (['ElementId' => '0', 'ElementTypeId' => '2', 'DocumentTypeId' => (string) $documentTypeId] as $name => $value) {
            $body .= "--$boundary\r\nContent-Disposition: form-data; name=\"$name\"\r\n\r\n$value\r\n";
        }
        $safeName = preg_replace('/[^A-Za-z0-9._-]+/', '-', $filename) ?: 'content.html';
        $body .= "--$boundary\r\nContent-Disposition: form-data; name=\"file\"; filename=\"$safeName\"\r\nContent-Type: $contentType\r\n\r\n$content\r\n--$boundary--\r\n";

        $data = $this->json('POST', 'api/v1/files/files', $body, null, 'multipart/form-data; boundary=' . $boundary);

        // A list of document objects (one per uploaded file); the highest Id is the one just added.
        $id = 0;
        if (\is_array($data) && isset($data['Id'])) {
            $id = (int) $data['Id'];
        } elseif (\is_array($data)) {
            foreach ($data as $item) {
                if (\is_array($item) && isset($item['Id'])) {
                    $id = max($id, (int) $item['Id']);
                }
            }
        }
        if ($id <= 0) {
            throw SupertextException::because('no_document_id', 'Supertext did not return a document id for the uploaded file.');
        }

        return $id;
    }

    /**
     * A price quote for uploaded documents.
     *
     * @param list<int> $documentIds
     * @param list<string> $targetLanguages
     * @return array{currency: string, symbol: string, wordCount: int, accountValid: ?bool, deliveries: list<array{id: int, name: string, price: float, date: string, isDefault: bool}>}
     */
    public function quote(int $typeId, int $orderTypeId, string $sourceLanguage, array $targetLanguages, array $documentIds, string $currency = ''): array
    {
        $body = [
            'OrderTypeConfigurationId' => $typeId,
            'OrderTypeId' => $orderTypeId,
            'SourceLang' => $sourceLanguage,
            'TargetLanguages' => $targetLanguages,
            'Files' => array_map(static fn(int $id) => ['Id' => $id], $documentIds),
        ];
        if ($currency !== '') {
            $body['Currency'] = $currency;
        }

        return self::parseQuote($this->json('POST', 'api/v1/translation/quote', self::encode($body)));
    }

    /**
     * @param mixed $raw the decoded `translation/quote` answer
     * `accountValid`: false when Supertext didn't accept the credentials (or the account can't order); null if not said.
     *
     * @return array{currency: string, symbol: string, wordCount: int, accountValid: ?bool, deliveries: list<array{id: int, name: string, price: float, date: string, isDefault: bool}>}
     */
    public static function parseQuote(mixed $raw): array
    {
        $raw = \is_array($raw) ? $raw : [];
        $option = isset($raw['Options'][0]) && \is_array($raw['Options'][0]) ? $raw['Options'][0] : [];
        $deliveries = [];
        foreach ((array) ($option['DeliveryOptions'] ?? []) as $do) {
            $id = \is_array($do) ? (int) ($do['DeliveryId'] ?? 0) : 0;
            if ($id <= 0) {
                continue;
            }
            $deliveries[] = [
                'id' => $id,
                'name' => trim((string) ($do['Name'] ?? '')),
                'price' => (float) ($do['Price'] ?? 0),
                'date' => (string) ($do['DeliveryDate'] ?? ''),
                'isDefault' => (bool) ($do['IsDefaultDeliveryOption'] ?? false),
            ];
        }

        $currency = (string) ($raw['Currency'] ?? '');

        return [
            'currency' => $currency,
            'symbol' => (string) ($raw['CurrencySymbol'] ?? '') ?: $currency,
            'wordCount' => (int) ($raw['WordCount'] ?? 0),
            'accountValid' => \is_bool($raw['AccountValid'] ?? null) ? $raw['AccountValid'] : null,
            'deliveries' => $deliveries,
        ];
    }

    /**
     * Adds up the quotes of several documents (one per target site): prices per delivery option,
     * the latest delivery date, and only the options every quote offers.
     *
     * @param list<array{currency: string, symbol: string, wordCount: int, accountValid: ?bool, deliveries: list<array{id: int, name: string, price: float, date: string, isDefault: bool}>}> $quotes
     * @return array{currency: string, symbol: string, wordCount: int, accountValid: ?bool, deliveries: list<array{id: int, name: string, price: float, date: string, isDefault: bool}>}
     */
    public static function combineQuotes(array $quotes): array
    {
        $total = ['currency' => '', 'symbol' => '', 'wordCount' => 0, 'accountValid' => null, 'deliveries' => []];
        $byId = [];
        $seen = [];
        foreach ($quotes as $quote) {
            $total['currency'] = $total['currency'] ?: $quote['currency'];
            $total['symbol'] = $total['symbol'] ?: $quote['symbol'];
            $total['wordCount'] += $quote['wordCount'];
            if ($quote['accountValid'] !== null) {
                $total['accountValid'] = ($total['accountValid'] ?? true) && $quote['accountValid'];
            }
            foreach ($quote['deliveries'] as $delivery) {
                $id = $delivery['id'];
                if (!isset($byId[$id])) {
                    $byId[$id] = $delivery;
                    $byId[$id]['price'] = 0.0;
                    $seen[$id] = 0;
                }
                $byId[$id]['price'] += $delivery['price'];
                $byId[$id]['isDefault'] = $byId[$id]['isDefault'] || $delivery['isDefault'];
                if ($delivery['date'] > $byId[$id]['date']) {
                    $byId[$id]['date'] = $delivery['date'];
                }
                $seen[$id]++;
            }
        }
        ksort($byId);
        foreach ($byId as $id => $delivery) {
            if ($seen[$id] === \count($quotes)) {
                $delivery['price'] = round($delivery['price'], 2);
                $total['deliveries'][] = $delivery;
            }
        }

        return $total;
    }

    /**
     * Places an order; returns the Supertext order id(s) (one per target language).
     *
     * @param array<string, mixed> $order
     * @return list<int>
     */
    public function createOrder(array $order): array
    {
        $data = $this->json('POST', 'api/v1.1/translation/order', self::encode($order));
        $ids = [];
        if (\is_array($data) && isset($data['Id'])) {
            $ids[] = (int) $data['Id'];
        } elseif (\is_array($data)) {
            foreach ($data as $entry) {
                if (\is_array($entry) && isset($entry['Id'])) {
                    $ids[] = (int) $entry['Id'];
                }
            }
        }
        $ids = array_values(array_unique(array_filter($ids, static fn(int $id) => $id > 0)));
        if ($ids === []) {
            throw SupertextException::because('no_order_id', 'Supertext did not confirm the order.');
        }

        return $ids;
    }

    /** @return array<string, mixed> the order with `Status` and `Files` */
    public function getOrder(int $orderId): array
    {
        $data = $this->json('GET', 'api/v1/order/' . $orderId);

        return \is_array($data) ? $data : [];
    }

    public function downloadFile(int $fileId, string $name): string
    {
        return $this->request('GET', 'storage/file/' . $fileId . '/' . rawurlencode($name), null)['body'];
    }

    /**
     * The translated ("Final") files of an order or a callback body.
     *
     * @return list<array{id: int, name: string}>
     */
    public static function finalFiles(mixed $order): array
    {
        $files = [];
        foreach (\is_array($order) && \is_array($order['Files'] ?? null) ? $order['Files'] : [] as $file) {
            if (\is_array($file) && isset($file['Id']) && ($file['DocumentType'] ?? '') === 'Final') {
                $files[] = ['id' => (int) $file['Id'], 'name' => (string) ($file['Name'] ?? ($file['Id'] . '.html'))];
            }
        }

        return $files;
    }

    /** @param array<string, mixed> $data */
    private static function encode(array $data): string
    {
        return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    private function json(string $method, string $path, ?string $body = null, ?float $timeout = null, string $contentType = 'application/json; charset=UTF-8'): mixed
    {
        $response = $this->request($method, $path, $body, $timeout, $contentType);
        try {
            return json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw SupertextException::because('http_error', 'Supertext answered with HTTP %s.', [(string) $response['status']], $response['status']);
        }
    }

    /** @return array{status: int, body: string, headers: array<string, string>} */
    private function request(string $method, string $path, ?string $body, ?float $timeout = null, string $contentType = 'application/json; charset=UTF-8'): array
    {
        if (!$this->isConfigured()) {
            throw SupertextException::because('no_order_credentials', 'Enter the account email and the Order API Key for professional translations in the plugin settings.');
        }
        $headers = [
            'Authorization' => 'Basic ' . base64_encode($this->email . ':' . $this->apiKey),
            'Accept' => 'application/json',
            'User-Agent' => $this->userAgent,
        ];
        if ($body !== null) {
            $headers['Content-Type'] = $contentType;
        }
        if ($this->acceptLanguage !== '') {
            $headers['Accept-Language'] = $this->acceptLanguage;
        }

        try {
            $response = ($this->transport)($method, $this->baseUrl . ltrim($path, '/'), $headers, $body, $timeout ?? 60.0);
        } catch (\Throwable $e) {
            throw SupertextException::because('unreachable', 'Could not reach Supertext: %s', [$e->getMessage()], 0, '', $e);
        }

        $status = (int) $response['status'];
        if ($status >= 200 && $status < 300) {
            return $response;
        }
        // The order API's error texts are meant for customers (and come in their language); keep them short.
        $detail = trim(strip_tags($response['body']));
        $decoded = json_decode($response['body'], true);
        if (\is_array($decoded)) {
            $detail = trim((string) ($decoded['Message'] ?? $decoded['message'] ?? $decoded['Error'] ?? $decoded['error'] ?? ''));
        }
        $detail = mb_substr(preg_replace('/\s+/', ' ', $detail) ?? '', 0, 200);
        if ($status === 401) {
            throw SupertextException::because('order_auth_failed', 'Supertext rejected the account email or the Order API Key.', [], $status, $detail);
        }
        if ($status === 403) {
            // Signed in, but not allowed (e.g. ordering isn't enabled for the account): Supertext's reason says why.
            throw SupertextException::because('order_forbidden', 'Supertext refused the order request (HTTP 403).', [], $status, $detail);
        }

        throw SupertextException::because('http_error', 'Supertext answered with HTTP %s.', [(string) $status], $status, $detail);
    }
}
