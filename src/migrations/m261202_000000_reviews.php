<?php

/**
 * @package     Supertext Translation for Craft CMS
 * @copyright   (C) Supertext AG
 * @license     MIT
 */

namespace supertext\crafttranslation\migrations;

use craft\db\Migration;
use craft\db\Table;
use supertext\crafttranslation\records\ReviewRecord;

/** Reviewed translations (1.5). */
class m261202_000000_reviews extends Migration
{
    public function safeUp(): bool
    {
        self::createReviewsTable($this);

        return true;
    }

    public static function createReviewsTable(Migration $migration): void
    {
        if ($migration->db->tableExists(ReviewRecord::TABLE)) {
            return;
        }
        $migration->createTable(ReviewRecord::TABLE, [
            'id' => $migration->primaryKey(),
            'elementId' => $migration->integer(),
            'sourceSiteId' => $migration->integer()->notNull(),
            'targetSiteId' => $migration->integer()->notNull(),
            'userId' => $migration->integer(),
            'translationId' => $migration->string(64),
            'batch' => $migration->string(36),
            'title' => $migration->string()->notNull()->defaultValue(''),
            'service' => $migration->string(20)->notNull(),
            'serviceLabel' => $migration->string()->notNull()->defaultValue(''),
            'briefing' => $migration->text(),
            'price' => $migration->decimal(12, 2),
            'currency' => $migration->string(10)->notNull()->defaultValue(''),
            'wordCount' => $migration->integer()->notNull()->defaultValue(0),
            'dueDate' => $migration->string(40),
            'status' => $migration->string(20)->notNull(),
            'document' => $migration->mediumText()->notNull(),
            'dateChecked' => $migration->dateTime(),
            'dateWritten' => $migration->dateTime(),
            'imported' => $migration->integer(),
            'error' => $migration->text(),
            'dateCreated' => $migration->dateTime()->notNull(),
            'dateUpdated' => $migration->dateTime()->notNull(),
            'uid' => $migration->uid(),
        ]);
        $migration->createIndex(null, ReviewRecord::TABLE, ['elementId', 'targetSiteId']);
        $migration->createIndex(null, ReviewRecord::TABLE, ['status']);
        $migration->createIndex(null, ReviewRecord::TABLE, ['translationId']);
        $migration->addForeignKey(null, ReviewRecord::TABLE, ['elementId'], Table::ELEMENTS, ['id'], 'SET NULL');
        $migration->addForeignKey(null, ReviewRecord::TABLE, ['sourceSiteId'], Table::SITES, ['id'], 'CASCADE');
        $migration->addForeignKey(null, ReviewRecord::TABLE, ['targetSiteId'], Table::SITES, ['id'], 'CASCADE');
        $migration->addForeignKey(null, ReviewRecord::TABLE, ['userId'], Table::USERS, ['id'], 'SET NULL');
    }

    public function safeDown(): bool
    {
        $this->dropTableIfExists(ReviewRecord::TABLE);

        return true;
    }
}
