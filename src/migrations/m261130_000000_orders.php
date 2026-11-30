<?php

/**
 * @package     Supertext Translation for Craft CMS
 * @copyright   (C) Supertext AG
 * @license     MIT
 */

namespace supertext\crafttranslation\migrations;

use craft\db\Migration;
use craft\db\Table;
use supertext\crafttranslation\records\OrderRecord;

/** Professional translation orders (1.5). */
class m261130_000000_orders extends Migration
{
    public function safeUp(): bool
    {
        self::createOrdersTable($this);

        return true;
    }

    public static function createOrdersTable(Migration $migration): void
    {
        if ($migration->db->tableExists(OrderRecord::TABLE)) {
            return;
        }
        $migration->createTable(OrderRecord::TABLE, [
            'id' => $migration->primaryKey(),
            'elementId' => $migration->integer(),
            'sourceSiteId' => $migration->integer()->notNull(),
            'targetSiteId' => $migration->integer()->notNull(),
            'userId' => $migration->integer(),
            'supertextOrderId' => $migration->integer(),
            'title' => $migration->string()->notNull()->defaultValue(''),
            'typeId' => $migration->integer()->notNull(),
            'typeName' => $migration->string()->notNull()->defaultValue(''),
            'deliveryId' => $migration->integer()->notNull(),
            'deliveryName' => $migration->string()->notNull()->defaultValue(''),
            'price' => $migration->decimal(12, 2),
            'currency' => $migration->string(10)->notNull()->defaultValue(''),
            'wordCount' => $migration->integer()->notNull()->defaultValue(0),
            'dueDate' => $migration->string(40),
            'status' => $migration->string(40)->notNull(),
            'document' => $migration->mediumText()->notNull(),
            'dateWritten' => $migration->dateTime(),
            'imported' => $migration->integer(),
            'error' => $migration->text(),
            'dateCreated' => $migration->dateTime()->notNull(),
            'dateUpdated' => $migration->dateTime()->notNull(),
            'uid' => $migration->uid(),
        ]);
        $migration->createIndex(null, OrderRecord::TABLE, ['elementId', 'targetSiteId']);
        $migration->createIndex(null, OrderRecord::TABLE, ['supertextOrderId']);
        $migration->addForeignKey(null, OrderRecord::TABLE, ['elementId'], Table::ELEMENTS, ['id'], 'SET NULL');
        $migration->addForeignKey(null, OrderRecord::TABLE, ['sourceSiteId'], Table::SITES, ['id'], 'CASCADE');
        $migration->addForeignKey(null, OrderRecord::TABLE, ['targetSiteId'], Table::SITES, ['id'], 'CASCADE');
        $migration->addForeignKey(null, OrderRecord::TABLE, ['userId'], Table::USERS, ['id'], 'SET NULL');
    }

    public function safeDown(): bool
    {
        $this->dropTableIfExists(OrderRecord::TABLE);

        return true;
    }
}
