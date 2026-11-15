<?php

use yii\db\Migration;

/**
 * Class m261113_120000_order_v2_schema_and_status_history
 *
 * Implements database schema updates for Salvi v2 order card redesign and 1C integration:
 * - Adds carrier, ttn, budget_name, budget_balance to order table
 * - Adds quantity_shipped, date_shipped, date_expected, canceled, canceled_at to order_product table
 * - Creates order_status_history table with unique constraint (order_id, status)
 * - Migrates existing order statuses (10->60 for old cancelled, 1->10 for old on-approve, 0->20 for old open)
 */
class m261113_120000_order_v2_schema_and_status_history extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $tableOptions = null;
        if ($this->db->driverName === 'mysql') {
            $tableOptions = 'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE=InnoDB';
        }

        // 1. Update {{%order}} table
        $orderTable = $this->db->getTableSchema('{{%order}}');
        if ($orderTable) {
            if (!isset($orderTable->columns['carrier'])) {
                $this->addColumn('{{%order}}', 'carrier', $this->string(255)->defaultValue(null)->after('total_sum'));
            }
            if (!isset($orderTable->columns['ttn'])) {
                $this->addColumn('{{%order}}', 'ttn', $this->string(255)->defaultValue(null)->after('carrier'));
            }
            if (!isset($orderTable->columns['budget_name'])) {
                $this->addColumn('{{%order}}', 'budget_name', $this->string(255)->defaultValue(null)->after('budget_id'));
            }
            if (!isset($orderTable->columns['budget_balance'])) {
                $this->addColumn('{{%order}}', 'budget_balance', $this->decimal(16, 2)->defaultValue(null)->after('budget_name'));
            }

            // Индекс на status в таблице order для ускорения фильтраций по статусам
            $tableIndexes = $this->db->getSchema()->getTableIndexes('{{%order}}');
            $hasStatusIndex = false;
            foreach ($tableIndexes as $index) {
                if ($index->columnNames === ['status']) {
                    $hasStatusIndex = true;
                    break;
                }
            }
            if (!$hasStatusIndex) {
                $this->createIndex('idx_order_status', '{{%order}}', 'status');
            }

            // Migrate old statuses to v2 to avoid collision with STATUS_CANCEL = 10 vs STATUS_V2_ON_APPROVE = 10
            // Old cancelled (10) -> New cancelled (60)
            $this->update('{{%order}}', ['status' => 60], ['status' => 10]);
            // Old on-approve (1) -> New on-approve (10)
            $this->update('{{%order}}', ['status' => 10], ['status' => 1]);
            // Old open (0) -> New accepted (20)
            $this->update('{{%order}}', ['status' => 20], ['status' => 0]);
        }

        // 2. Update {{%order_product}} table
        $orderProductTable = $this->db->getTableSchema('{{%order_product}}');
        if ($orderProductTable) {
            if (!isset($orderProductTable->columns['quantity_shipped'])) {
                $this->addColumn('{{%order_product}}', 'quantity_shipped', $this->decimal(16, 3)->notNull()->defaultValue(0.000)->after('quantity'));
            }
            if (!isset($orderProductTable->columns['date_shipped'])) {
                $this->addColumn('{{%order_product}}', 'date_shipped', $this->string(32)->defaultValue(null)->after('quantity_shipped'));
            }
            if (!isset($orderProductTable->columns['date_expected'])) {
                $this->addColumn('{{%order_product}}', 'date_expected', $this->string(32)->defaultValue(null)->after('date_shipped'));
            }
            if (!isset($orderProductTable->columns['canceled'])) {
                $this->addColumn('{{%order_product}}', 'canceled', $this->tinyInteger(1)->notNull()->defaultValue(0)->after('date_expected'));
            }
            if (!isset($orderProductTable->columns['canceled_at'])) {
                $this->addColumn('{{%order_product}}', 'canceled_at', $this->integer(11)->defaultValue(null)->after('canceled'));
            }

            // Составной индекс (order_id, canceled) для быстрого чтения неотмененных товаров вкладки «Товари»
            $opIndexes = $this->db->getSchema()->getTableIndexes('{{%order_product}}');
            $hasOpIndex = false;
            foreach ($opIndexes as $index) {
                if ($index->columnNames === ['order_id', 'canceled']) {
                    $hasOpIndex = true;
                    break;
                }
            }
            if (!$hasOpIndex) {
                $this->createIndex('idx_order_product_order_canceled', '{{%order_product}}', ['order_id', 'canceled']);
            }
        }

        // 3. Create {{%order_status_history}} table
        $historyTable = $this->db->getTableSchema('{{%order_status_history}}');
        if (!$historyTable) {
            $this->createTable('{{%order_status_history}}', [
                'id' => $this->primaryKey(),
                'order_id' => $this->integer(11)->notNull(),
                'status' => $this->integer(11)->notNull(),
                'carrier' => $this->string(255)->defaultValue(null),
                'ttn' => $this->string(255)->defaultValue(null),
                'created_at' => $this->integer(11)->notNull(),
            ], $tableOptions);

            // Уникальный индекс (order_id, status) гарантирует однократную фиксацию каждого статуса и
            // одновременно служит индексом для выборок по order_id (так как order_id — левый префикс)
            $this->createIndex('idx_unique_order_status', '{{%order_status_history}}', ['order_id', 'status'], true);
            $this->createIndex('idx_order_status_history_created_at', '{{%order_status_history}}', 'created_at');

            // Foreign key to order(id)
            $this->addForeignKey(
                'fk_order_status_history_order',
                '{{%order_status_history}}',
                'order_id',
                '{{%order}}',
                'id',
                'CASCADE',
                'CASCADE'
            );

            // Высокопроизводительное заполнение истории для существующих заказов:
            // Прямой INSERT ... SELECT на уровне СУБД (миллисекунды без нагрузки на память PHP)
            $orderTableName = $this->db->quoteTableName('{{%order}}');
            $historyTableName = $this->db->quoteTableName('{{%order_status_history}}');
            $this->db->createCommand("
                INSERT IGNORE INTO {$historyTableName} (`order_id`, `status`, `carrier`, `ttn`, `created_at`)
                SELECT `id`, `status`, NULL, NULL, IFNULL(NULLIF(`created_at`, 0), UNIX_TIMESTAMP())
                FROM {$orderTableName}
                WHERE `status` IS NOT NULL
            ")->execute();
        }
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        $historyTable = $this->db->getTableSchema('{{%order_status_history}}');
        if ($historyTable) {
            $this->dropForeignKey('fk_order_status_history_order', '{{%order_status_history}}');
            $this->dropTable('{{%order_status_history}}');
        }

        $orderProductTable = $this->db->getTableSchema('{{%order_product}}');
        if ($orderProductTable) {
            $opIndexes = $this->db->getSchema()->getTableIndexes('{{%order_product}}');
            foreach ($opIndexes as $index) {
                if ($index->columnNames === ['order_id', 'canceled']) {
                    $this->dropIndex('idx_order_product_order_canceled', '{{%order_product}}');
                    break;
                }
            }
            if (isset($orderProductTable->columns['canceled_at'])) {
                $this->dropColumn('{{%order_product}}', 'canceled_at');
            }
            if (isset($orderProductTable->columns['canceled'])) {
                $this->dropColumn('{{%order_product}}', 'canceled');
            }
            if (isset($orderProductTable->columns['date_expected'])) {
                $this->dropColumn('{{%order_product}}', 'date_expected');
            }
            if (isset($orderProductTable->columns['date_shipped'])) {
                $this->dropColumn('{{%order_product}}', 'date_shipped');
            }
            if (isset($orderProductTable->columns['quantity_shipped'])) {
                $this->dropColumn('{{%order_product}}', 'quantity_shipped');
            }
        }

        $orderTable = $this->db->getTableSchema('{{%order}}');
        if ($orderTable) {
            $tableIndexes = $this->db->getSchema()->getTableIndexes('{{%order}}');
            foreach ($tableIndexes as $index) {
                if ($index->columnNames === ['status']) {
                    $this->dropIndex('idx_order_status', '{{%order}}');
                    break;
                }
            }
            if (isset($orderTable->columns['budget_balance'])) {
                $this->dropColumn('{{%order}}', 'budget_balance');
            }
            if (isset($orderTable->columns['budget_name'])) {
                $this->dropColumn('{{%order}}', 'budget_name');
            }
            if (isset($orderTable->columns['ttn'])) {
                $this->dropColumn('{{%order}}', 'ttn');
            }
            if (isset($orderTable->columns['carrier'])) {
                $this->dropColumn('{{%order}}', 'carrier');
            }
        }
    }
}
