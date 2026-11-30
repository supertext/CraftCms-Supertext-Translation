<?php

/**
 * @package     Supertext Translation for Craft CMS
 * @copyright   (C) Supertext AG
 * @license     MIT
 */

namespace supertext\crafttranslation\api;

/**
 * The parts of a professional translation order that need no Craft: the signed `ReferenceData`
 * that identifies (and authenticates) the order when Supertext calls back, reading the callback's
 * body, and putting the translated file back together.
 *
 * ReferenceData is `craft-order:<order uid>:<HMAC-SHA256 of "craft-order:<uid>" with the site's
 * security key>`. The callback URL is public; only a body that carries a valid signature for one of
 * the site's orders is acted on, so nobody can trigger a write-back without knowing the key.
 *
 * Has no Craft dependencies (tests/unit/OrderCallbackTest.php).
 */
final class OrderCallback
{
    public const PREFIX = 'craft-order';

    public static function reference(string $uid, string $secret): string
    {
        return self::PREFIX . ':' . $uid . ':' . self::sign($uid, $secret);
    }

    /** The order uid of a valid ReferenceData, else null. */
    public static function verify(string $reference, string $secret): ?string
    {
        if ($secret === '' || !preg_match('/^' . self::PREFIX . ':([0-9a-f-]{36}):([0-9a-f]{64})$/', $reference, $m)) {
            return null;
        }

        return hash_equals(self::sign($m[1], $secret), $m[2]) ? $m[1] : null;
    }

    /**
     * ReferenceData, order ids and status of a callback body (one order object, or a list of them).
     *
     * @return array{reference: string, orderIds: list<int>, status: string}
     */
    public static function read(mixed $body): array
    {
        $orders = \is_array($body) && (isset($body['ReferenceData']) || isset($body['Id'])) ? [$body] : (\is_array($body) ? $body : []);
        $reference = '';
        $ids = [];
        $status = '';
        foreach ($orders as $order) {
            if (!\is_array($order)) {
                continue;
            }
            if ($reference === '' && \is_string($order['ReferenceData'] ?? null)) {
                $reference = $order['ReferenceData'];
            }
            if (isset($order['Id']) && (int) $order['Id'] > 0) {
                $ids[] = (int) $order['Id'];
            }
            if ($status === '' && \is_string($order['Status'] ?? null)) {
                $status = $order['Status'];
            }
        }

        return ['reference' => $reference, 'orderIds' => array_values(array_unique($ids)), 'status' => $status];
    }

    /**
     * The translated file as an importable translation file: as returned, or, when Supertext's file
     * lost the head with the file's metadata, the body of the returned file in the head of the file
     * that was uploaded.
     */
    public static function restoreHead(string $original, string $translated): string
    {
        if (str_contains($translated, 'name="supertext:reference"') || !preg_match('/<body\b[^>]*>(.*)<\/body>/is', $translated, $body)) {
            return $translated;
        }
        $start = stripos($original, '<body');
        $end = strripos($original, '</body>');
        if ($start === false || $end === false) {
            return $translated;
        }
        $open = strpos($original, '>', $start);
        if ($open === false || $open > $end) {
            return $translated;
        }

        return substr($original, 0, $open + 1) . $body[1] . substr($original, $end);
    }

    private static function sign(string $uid, string $secret): string
    {
        return hash_hmac('sha256', self::PREFIX . ':' . $uid, $secret);
    }
}
