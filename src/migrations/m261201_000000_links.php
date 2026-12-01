<?php

/**
 * @package     Supertext Translation for Craft CMS
 * @copyright   (C) Supertext AG
 * @license     MIT
 */

namespace supertext\crafttranslation\migrations;

use craft\db\Migration;
use craft\db\Table;
use supertext\crafttranslation\records\LinkRecord;

/** Links in translations to the website's own pages, for the Links tab and waiting links (1.6). */
class m261201_000000_links extends Migration
{
    public function safeUp(): bool
    {
        self::createLinksTable($this);

        return true;
    }

    public static function createLinksTable(Migration $migration): void
    {
        if ($migration->db->tableExists(LinkRecord::TABLE)) {
            return;
        }
        $migration->createTable(LinkRecord::TABLE, [
            'id' => $migration->primaryKey(),
            'elementId' => $migration->integer()->notNull(),
            'siteId' => $migration->integer()->notNull(),
            'sourceSiteId' => $migration->integer()->notNull(),
            'linkType' => $migration->string(16)->notNull(),
            'linkId' => $migration->integer()->notNull(),
            'status' => $migration->string(16)->notNull(),
            'dateCreated' => $migration->dateTime()->notNull(),
            'dateUpdated' => $migration->dateTime()->notNull(),
            'uid' => $migration->uid(),
        ]);
        $migration->createIndex(null, LinkRecord::TABLE, ['elementId', 'siteId', 'linkType', 'linkId'], true);
        $migration->createIndex(null, LinkRecord::TABLE, ['linkId', 'siteId', 'status']);
        $migration->addForeignKey(null, LinkRecord::TABLE, ['elementId'], Table::ELEMENTS, ['id'], 'CASCADE');
        $migration->addForeignKey(null, LinkRecord::TABLE, ['linkId'], Table::ELEMENTS, ['id'], 'CASCADE');
        $migration->addForeignKey(null, LinkRecord::TABLE, ['siteId'], Table::SITES, ['id'], 'CASCADE');
        $migration->addForeignKey(null, LinkRecord::TABLE, ['sourceSiteId'], Table::SITES, ['id'], 'CASCADE');
    }

    public function safeDown(): bool
    {
        $this->dropTableIfExists(LinkRecord::TABLE);

        return true;
    }
}
