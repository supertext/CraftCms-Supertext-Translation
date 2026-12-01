<?php

/**
 * @package     Supertext Translation for Craft CMS
 * @copyright   (C) Supertext AG
 * @license     MIT
 */

namespace supertext\crafttranslation\jobs;

use Craft;
use craft\queue\BaseJob;
use supertext\crafttranslation\Plugin;
use supertext\crafttranslation\services\Reviews;

/**
 * Checks the open reviewed translations at Supertext and writes the delivered ones into their sites
 * (services\Reviews). Queues itself again while a review is open.
 */
class CheckReviewsJob extends BaseJob
{
    public function execute($queue): void
    {
        Reviews::checkStarted();
        $reviews = Plugin::getInstance()->getReviews();
        if (!$reviews->available()) {
            return; // Classic API on again or no key: the History tab can still update a review by hand.
        }
        if ($reviews->checkOpen() > 0) {
            Reviews::scheduleCheck();
        }
    }

    protected function defaultDescription(): ?string
    {
        return Craft::t('supertext-translation', 'Checking reviewed translations at Supertext');
    }
}
