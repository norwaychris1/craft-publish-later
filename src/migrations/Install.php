<?php

namespace urgesta\publishlater\migrations;

use craft\db\Migration;
use urgesta\publishlater\services\Schedules;

class Install extends Migration
{
    public function safeUp(): bool
    {
        if (!$this->db->tableExists(Schedules::TABLE)) {
            $this->createTable(Schedules::TABLE, [
                'id' => $this->primaryKey(),
                'draftId' => $this->integer()->notNull(),
                'canonicalId' => $this->integer()->notNull(),
                'siteId' => $this->integer()->notNull(),
                'userId' => $this->integer()->notNull(),
                'runAt' => $this->dateTime()->notNull(),
                'status' => $this->string(16)->notNull()->defaultValue('pending'),
                'message' => $this->string(400)->null(),
                'dateCreated' => $this->dateTime()->notNull(),
                'dateUpdated' => $this->dateTime()->notNull(),
                'uid' => $this->uid(),
            ]);
            $this->createIndex(null, Schedules::TABLE, ['status', 'runAt']);
            $this->createIndex(null, Schedules::TABLE, ['draftId']);
            $this->createIndex(null, Schedules::TABLE, ['canonicalId']);
        }
        return true;
    }

    public function safeDown(): bool
    {
        $this->dropTableIfExists(Schedules::TABLE);
        return true;
    }
}
