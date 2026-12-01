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

/**
 * Checks one reviewed translation at Supertext and writes it into its site once delivered (services\Reviews).
 * Queued by Supertext's webhook; there is no periodic check (the History tab's *Update status* does it by hand).
 */
class CheckReviewsJob extends BaseJob
{
    public ?int $reviewId = null;

    public function execute($queue): void
    {
        // A job queued by an earlier version (periodic check, no review id) does nothing.
        $record = $this->reviewId !== null ? ReviewRecord::findOne($this->reviewId) : null;
        if ($record instanceof ReviewRecord && Plugin::getInstance()->getReviews()->available()) {
            Plugin::getInstance()->getReviews()->check($record);
        }
    }

    protected function defaultDescription(): ?string
    {
        return Craft::t('supertext-translation', 'Checking reviewed translations at Supertext');
    }
}
