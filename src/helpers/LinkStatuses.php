<?php

/**
 * @package     Supertext Translation for Craft CMS
 * @copyright   (C) Supertext AG
 * @license     MIT
 */

declare(strict_types=1);

namespace supertext\crafttranslation\helpers;

/**
 * Where each link of a translation points, from what helpers\Links saw (no Craft classes).
 * A link that occurs several times waits if any occurrence waits; a waiting link the editor chose
 * to keep on the source site's page stays `kept`.
 */
final class LinkStatuses
{
    public const TRANSLATED = 'translated';
    public const WAITING = 'waiting';
    public const KEPT = 'kept';

    /**
     * @param list<array{0: string, 1: int, 2: bool}> $seen type, id, points to the target site
     * @param list<string> $kept keys (`entry:12`) kept on the source site's page
     * @return array<string, string> key => status
     */
    public static function of(array $seen, array $kept): array
    {
        $statuses = [];
        foreach ($seen as [$type, $id, $pointed]) {
            $key = self::key($type, $id);
            $status = $pointed ? self::TRANSLATED : (\in_array($key, $kept, true) ? self::KEPT : self::WAITING);
            if (!isset($statuses[$key]) || $statuses[$key] === self::TRANSLATED) {
                $statuses[$key] = $status;
            }
        }

        return $statuses;
    }

    public static function key(string $type, int $id): string
    {
        return $type . ':' . $id;
    }

    /** @return array{0: string, 1: int} */
    public static function split(string $key): array
    {
        [$type, $id] = explode(':', $key, 2);

        return [$type, (int) $id];
    }
}
