<?php

/**
 * @package     Supertext Translation for Craft CMS
 * @copyright   (C) Supertext AG
 * @license     MIT
 */

namespace supertext\crafttranslation\records;

use craft\db\ActiveRecord;

/**
 * A link in a translation to one of the website's own entries or categories (services\LinkIndex):
 * the translated content (`elementId` in `siteId`, translated from `sourceSiteId`), the linked
 * element (`linkType` entry|category, `linkId`) and where the link points: `translated` (the
 * linked page in the same site), `waiting` (still the source site's page, because the linked page
 * isn't in that site yet) or `kept` (left on the source site's page on purpose).
 *
 * @property int $id
 * @property int $elementId
 * @property int $siteId
 * @property int $sourceSiteId
 * @property string $linkType
 * @property int $linkId
 * @property string $status
 * @property string $dateCreated
 * @property string $dateUpdated
 */
class LinkRecord extends ActiveRecord
{
    public const TABLE = '{{%supertext_links}}';

    public static function tableName(): string
    {
        return self::TABLE;
    }
}
