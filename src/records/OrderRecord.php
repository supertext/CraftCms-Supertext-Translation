<?php

/**
 * @package     Supertext Translation for Craft CMS
 * @copyright   (C) Supertext AG
 * @license     MIT
 */

namespace supertext\crafttranslation\records;

use craft\db\ActiveRecord;

/**
 * A professional translation ordered from Supertext: one element from its source site into one target
 * site (services\Orders). `document` is the HTML translation file that was uploaded; the callback
 * writes the translated file back through the same import as *Import translation*.
 *
 * @property int $id
 * @property string $uid
 * @property int|null $elementId null once the element is deleted (the order stays in the list)
 * @property int $sourceSiteId
 * @property int $targetSiteId
 * @property int|null $userId
 * @property int|null $supertextOrderId
 * @property string $title
 * @property int $typeId OrderTypeConfigurationId
 * @property string $typeName
 * @property int $deliveryId
 * @property string $deliveryName
 * @property string|null $price
 * @property string $currency
 * @property int $wordCount
 * @property string|null $dueDate
 * @property string $status ordered, then Supertext's own status; written, failed
 * @property string $document
 * @property string|null $dateWritten
 * @property int|null $imported
 * @property string|null $error
 * @property string $dateCreated
 */
class OrderRecord extends ActiveRecord
{
    public const TABLE = '{{%supertext_orders}}';

    public static function tableName(): string
    {
        return self::TABLE;
    }
}
