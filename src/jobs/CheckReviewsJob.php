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
use supertext\crafttranslation\records\ReviewRecord;
use supertext\crafttranslation\services\Reviews;

/**
 * Checks the open reviewed translations at Supertext and writes the delivered ones into their sites
 * (services\Reviews). Queues itself again while a review is open.
 */
class CheckReviewsJob extends BaseJob
{
    /** Set by Supertext's webhook: check only this review, once (the periodic check keeps running). */
    public ?int $reviewId = null;

    public function execute($queue): void
    {
        if ($this->reviewId !== null) {
            $record = ReviewRecord::findOne($this->reviewId);
            if ($record instanceof ReviewRecord && Plugin::getInstance()->getReviews()->available()) {
                Plugin::getInstance()->getReviews()->check($record);
            }

            return;
        }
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
