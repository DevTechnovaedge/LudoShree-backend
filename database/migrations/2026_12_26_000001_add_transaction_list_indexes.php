<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Payment and withdrawal lists filter by type and status, then sort by id.
 * Without this index MySQL scans the whole transactions table for every page.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('transactions')) {
            return;
        }

        $this->addIndex('transactions', 'idx_transactions_type_status_id', ['transfer_type', 'status', 'id']);
        $this->addIndex('transactions', 'idx_transactions_txn_id', ['txn_id']);
        $this->addIndex('transactions', 'idx_transactions_user_id', ['user_id']);
    }

    public function down(): void
    {
        if (! Schema::hasTable('transactions')) {
            return;
        }

        $this->dropIndex('transactions', 'idx_transactions_type_status_id');
        $this->dropIndex('transactions', 'idx_transactions_txn_id');
        $this->dropIndex('transactions', 'idx_transactions_user_id');
    }

    private function addIndex(string $table, string $name, array $columns): void
    {
        foreach ($columns as $column) {
            if (! Schema::hasColumn($table, $column)) {
                return;
            }
        }

        if ($this->indexExists($table, $name)) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint) use ($name, $columns) {
            $blueprint->index($columns, $name);
        });
    }

    private function dropIndex(string $table, string $name): void
    {
        if (! $this->indexExists($table, $name)) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint) use ($name) {
            $blueprint->dropIndex($name);
        });
    }

    private function indexExists(string $table, string $name): bool
    {
        $rows = DB::select('SHOW INDEX FROM `'.$table.'` WHERE Key_name = ?', [$name]);

        return count($rows) > 0;
    }
};
