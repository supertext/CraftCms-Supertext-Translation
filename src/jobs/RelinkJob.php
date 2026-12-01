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

/** Points a translation's waiting links to the pages that are in its site now (services\LinkIndex). */
class RelinkJob extends BaseJob
{
    public int $elementId;
    public int $sourceSiteId;
    public int $siteId;

    public function execute($queue): void
    {
        Plugin::getInstance()->getTranslator()->relink($this->elementId, $this->sourceSiteId, $this->siteId);
    }

    protected function defaultDescription(): ?string
    {
        return Craft::t('supertext-translation', 'Updating the links of item {id}', ['id' => $this->elementId]);
    }
}
