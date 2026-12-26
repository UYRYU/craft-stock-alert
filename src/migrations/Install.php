<?php
/**
 * Stock Alert for Commerce — install/uninstall migration.
 *
 * Role: Creates the plugin's three tables (threshold overrides, alert
 * state, notification history) and drops them on uninstall. Deliberately
 * simple: no foreign keys into Commerce/Craft tables, so uninstalling or a
 * Commerce data change can never break the migration (V1_SPEC support
 * design — own tables only, kept minimal).
 *
 * Table-count note: V1_SPEC says "2 tables (overrides / state+history)".
 * State and history are kept as separate tables here (3 total) because
 * they have opposite lifecycles — state is one mutable row per variant,
 * history is an append-only log — and merging them would force either
 * duplicate state rows or lossy history. See README.md.
 */
declare(strict_types=1);

namespace dotslab\stockalert\migrations;

use craft\db\Migration;

class Install extends Migration
{
    public function safeUp(): bool
    {
        if (!$this->db->tableExists('{{%stockalert_thresholds}}')) {
            $this->createTable('{{%stockalert_thresholds}}', [
                'id' => $this->primaryKey(),
                'variantId' => $this->integer()->notNull(),
                'sku' => $this->string(255)->null(),
                'threshold' => $this->integer()->notNull(),
                'dateCreated' => $this->dateTime()->notNull(),
                'dateUpdated' => $this->dateTime()->notNull(),
                'uid' => $this->uid(),
            ]);
            $this->createIndex(null, '{{%stockalert_thresholds}}', ['variantId'], true);
        }

        if (!$this->db->tableExists('{{%stockalert_states}}')) {
            $this->createTable('{{%stockalert_states}}', [
                'id' => $this->primaryKey(),
                'variantId' => $this->integer()->notNull(),
                'sku' => $this->string(255)->null(),
                'lastStock' => $this->integer()->notNull()->defaultValue(0),
                'state' => $this->string(16)->notNull()->defaultValue('above'),
                'firstDetectedAt' => $this->dateTime()->null(),
                'dateCreated' => $this->dateTime()->notNull(),
                'dateUpdated' => $this->dateTime()->notNull(),
                'uid' => $this->uid(),
            ]);
            $this->createIndex(null, '{{%stockalert_states}}', ['variantId'], true);
        }

        if (!$this->db->tableExists('{{%stockalert_history}}')) {
            $this->createTable('{{%stockalert_history}}', [
                'id' => $this->primaryKey(),
                'variantId' => $this->integer()->notNull(),
                'sku' => $this->string(255)->null(),
                'kind' => $this->string(16)->notNull(),
                'stock' => $this->integer()->notNull(),
                'threshold' => $this->integer()->notNull(),
                'notifiedAt' => $this->dateTime()->notNull(),
                'recipients' => $this->text()->null(),
                'dateCreated' => $this->dateTime()->notNull(),
                'dateUpdated' => $this->dateTime()->notNull(),
                'uid' => $this->uid(),
            ]);
            $this->createIndex(null, '{{%stockalert_history}}', ['notifiedAt'], false);
            $this->createIndex(null, '{{%stockalert_history}}', ['variantId'], false);
        }

        return true;
    }

    public function safeDown(): bool
    {
        $this->dropTableIfExists('{{%stockalert_history}}');
        $this->dropTableIfExists('{{%stockalert_states}}');
        $this->dropTableIfExists('{{%stockalert_thresholds}}');
        return true;
    }
}
