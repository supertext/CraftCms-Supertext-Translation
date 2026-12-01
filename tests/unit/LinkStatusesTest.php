<?php

namespace supertext\crafttranslation\tests\unit;

use PHPUnit\Framework\TestCase;
use supertext\crafttranslation\helpers\LinkStatuses;

/** Where the links of a translation point (helpers\LinkStatuses). */
final class LinkStatusesTest extends TestCase
{
    public function testAWaitingOccurrenceWinsAndKeptLinksStayKept(): void
    {
        $statuses = LinkStatuses::of([
            ['entry', 12, true],
            ['entry', 99, true],
            ['entry', 99, false],
            ['category', 30, false],
            ['entry', 40, false],
            ['entry', 12, true],
        ], ['entry:40']);

        self::assertSame([
            'entry:12' => LinkStatuses::TRANSLATED,
            'entry:99' => LinkStatuses::WAITING,
            'category:30' => LinkStatuses::WAITING,
            'entry:40' => LinkStatuses::KEPT,
        ], $statuses);
        self::assertSame(['category', 30], LinkStatuses::split('category:30'));
    }
}
