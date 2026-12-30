<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }
        // These tables are not operational yet. Fail closed until posting services ship.
        foreach (['savings_payout_postings' => 'spp', 'payout_disbursements' => 'pd'] as $table => $prefix) {
            foreach (['INSERT', 'UPDATE', 'DELETE'] as $event) {
                $name = $prefix.'_prelaunch_'.strtolower($event);
                DB::unprepared("CREATE TRIGGER `$name` BEFORE $event ON `$table` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Payout financial operations are not released'");
            }
        }
    }
    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }
        foreach (['spp', 'pd'] as $prefix) {
            foreach (['insert', 'update', 'delete'] as $event) {
                DB::unprepared("DROP TRIGGER IF EXISTS `{$prefix}_prelaunch_{$event}`");
            }
        }
    }
};
