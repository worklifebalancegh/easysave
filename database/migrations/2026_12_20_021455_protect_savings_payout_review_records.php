
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::unprepared("
            CREATE TRIGGER sprv_before_update
            BEFORE UPDATE ON savings_payout_reviews
            FOR EACH ROW
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Payout reviews cannot be updated'
        ");

        DB::unprepared("
            CREATE TRIGGER sprv_before_delete
            BEFORE DELETE ON savings_payout_reviews
            FOR EACH ROW
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Payout reviews cannot be deleted'
        ");
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::unprepared(
            'DROP TRIGGER IF EXISTS sprv_before_update'
        );

        DB::unprepared(
            'DROP TRIGGER IF EXISTS sprv_before_delete'
        );
    }
};
