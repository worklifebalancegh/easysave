<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_fin_exception_activity_no_update
BEFORE UPDATE ON financial_exception_activities
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT =
            'Financial exception audit activity is immutable';
END
SQL);

        DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_fin_exception_activity_no_delete
BEFORE DELETE ON financial_exception_activities
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT =
            'Financial exception audit activity cannot be deleted';
END
SQL);
    }

    public function down(): void
    {
        DB::unprepared(
            'DROP TRIGGER IF EXISTS trg_fin_exception_activity_no_delete'
        );

        DB::unprepared(
            'DROP TRIGGER IF EXISTS trg_fin_exception_activity_no_update'
        );
    }
};
