<?php

/**
 * @package     Supertext Translation for Craft CMS
 * @copyright   (C) Supertext AG
 * @license     MIT
 */

namespace supertext\crafttranslation\migrations;

use craft\db\Migration;
use supertext\crafttranslation\records\ReviewRecord;

/**
 * Combined review orders (1.5): the column `batch` and an index on `translationId`, for installations that
 * created supertext_reviews before them (m261202_000000_reviews creates both now).
 */
class m261203_000000_review_batches extends Migration
{
    public function safeUp(): bool
    {
        if (!$this->db->tableExists(ReviewRecord::TABLE)) {
            m261202_000000_reviews::createReviewsTable($this);

            return true;
        }
        if ($this->db->getTableSchema(ReviewRecord::TABLE, true)?->getColumn('batch') === null) {
            $this->addColumn(ReviewRecord::TABLE, 'batch', $this->string(36)->after('translationId'));
            $this->createIndex(null, ReviewRecord::TABLE, ['translationId']);
        }

        return true;
    }

    public function safeDown(): bool
    {
        if ($this->db->getTableSchema(ReviewRecord::TABLE, true)?->getColumn('batch') !== null) {
            $this->dropColumn(ReviewRecord::TABLE, 'batch');
        }

        return true;
    }
}
