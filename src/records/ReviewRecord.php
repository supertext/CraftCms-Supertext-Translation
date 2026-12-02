<?php

/**
 * @package     Supertext Translation for Craft CMS
 * @copyright   (C) Supertext AG
 * @license     MIT
 */

namespace supertext\crafttranslation\records;

use craft\db\ActiveRecord;

/**
 * A reviewed translation ordered from Supertext (AI translation checked by a linguist, Supertext's
 * "fused" service on the platform API): one element from its source site into one target site
 * (services\Reviews). `document` is the HTML translation file that was sent; the reviewed file comes
 * back as HTML and is written through the same import as *Import translation*.
 *
 * @property int $id
 * @property string $uid
 * @property int|null $elementId null once the element is deleted (the review stays in the list)
 * @property int $sourceSiteId
 * @property int $targetSiteId
 * @property int|null $userId
 * @property string|null $translationId Supertext's id of the order (a UUID); shared by the rows of a combined order
 * @property string|null $batch UUID of a combined order (index action: several elements, one order per target site); null for one element
 * @property string $title
 * @property string $service verification or optimisation (with a briefing)
 * @property string $serviceLabel Supertext's name of the service, for display
 * @property string|null $briefing
 * @property string|null $price
 * @property string $currency upper-case ISO 4217 code
 * @property int $wordCount
 * @property string|null $dueDate ISO 8601, from Supertext's estimate when ordered
 * @property string $status ordering, in_progress, completed, failed
 * @property string $document
 * @property string|null $dateChecked
 * @property string|null $dateWritten
 * @property int|null $imported
 * @property string|null $error
 * @property string $dateCreated
 */
class ReviewRecord extends ActiveRecord
{
    public const TABLE = '{{%supertext_reviews}}';

    public static function tableName(): string
    {
        return self::TABLE;
    }
}
