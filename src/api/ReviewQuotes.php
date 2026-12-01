<?php

/**
 * @package     Supertext Translation for Craft CMS
 * @copyright   (C) Supertext AG
 * @license     MIT
 */

namespace supertext\crafttranslation\api;

/**
 * The price quotes of a reviewed translation into several sites, shown as one (services\Reviews).
 *
 * Has no Craft dependencies (tests/unit/ReviewQuotesTest.php).
 */
final class ReviewQuotes
{
    /** Without a briefing: a linguist checks the AI translation. */
    public const VERIFICATION = 'verification';
    /** With a briefing: a linguist works to it. */
    public const OPTIMISATION = 'optimisation';

    /**
     * The quotes of several sites as one: the currency, the total, the words, the service and the latest
     * delivery (ISO 8601), plus each site's price and delivery.
     *
     * @param list<array{siteId: int, site: string, currency: string, price: float, wordCount: int, seconds: int, serviceLabel: string, briefingApplied: bool}> $targets
     * @return array{currency: string, total: float, wordCount: int, service: string, serviceLabel: string, due: string, sites: list<array{siteId: int, site: string, price: float, due: string}>}
     */
    public static function combine(array $targets, int $now): array
    {
        $total = 0.0;
        $words = 0;
        $latest = 0;
        $sites = [];
        foreach ($targets as $target) {
            $total += $target['price'];
            $words += $target['wordCount'];
            $latest = max($latest, $target['seconds']);
            $sites[] = [
                'siteId' => $target['siteId'],
                'site' => $target['site'],
                'price' => round($target['price'], 2),
                'due' => gmdate('Y-m-d\TH:i:s\Z', $now + max(0, $target['seconds'])),
            ];
        }
        $first = $targets[0] ?? null;

        return [
            'currency' => $first['currency'] ?? '',
            'total' => round($total, 2),
            'wordCount' => $words,
            'service' => ($first['briefingApplied'] ?? false) ? self::OPTIMISATION : self::VERIFICATION,
            'serviceLabel' => $first['serviceLabel'] ?? '',
            'due' => gmdate('Y-m-d\TH:i:s\Z', $now + max(0, $latest)),
            'sites' => $sites,
        ];
    }
}
