<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        /*
         * GENERAL LEDGER ENTRIES
         *
         * No financial journal line may be updated or deleted.
         */

        DB::unprepared(<<<'SQL'
        CREATE TRIGGER trg_ledger_entries_no_update
        BEFORE UPDATE ON ledger_entries
        FOR EACH ROW
        BEGIN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT =
                    'General ledger entries are immutable';
        END
        SQL);

                DB::unprepared(<<<'SQL'
        CREATE TRIGGER trg_ledger_entries_no_delete
        BEFORE DELETE ON ledger_entries
        FOR EACH ROW
        BEGIN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT =
                    'General ledger entries cannot be deleted';
        END
        SQL);

                /*
                 * CUSTOMER SAVINGS SUBLEDGER
                 *
                 * Prevent modification or deletion of customer
                 * liability attribution records.
                 */

                DB::unprepared(<<<'SQL'
        CREATE TRIGGER trg_customer_ledger_no_update
        BEFORE UPDATE ON customer_ledger_entries
        FOR EACH ROW
        BEGIN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT =
                    'Customer ledger entries are immutable';
        END
        SQL);

                DB::unprepared(<<<'SQL'
        CREATE TRIGGER trg_customer_ledger_no_delete
        BEFORE DELETE ON customer_ledger_entries
        FOR EACH ROW
        BEGIN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT =
                    'Customer ledger entries cannot be deleted';
        END
        SQL);

          /*
           * GENERAL LEDGER TRANSACTIONS
           *
           * A posted journal cannot be edited or deleted.
           *
           * Existing EasySaveGH journals are posted
           * immediately, so this also protects event keys,
           * payment links, posting dates, descriptions
           * and transaction classifications.
           */


         DB::unprepared(<<<'SQL'
         CREATE TRIGGER trg_ledger_transactions_no_update
         BEFORE UPDATE ON ledger_transactions
         FOR EACH ROW
         BEGIN
             SIGNAL SQLSTATE '45000'
                 SET MESSAGE_TEXT =
                     'Financial journal records cannot be modified';
         END
         SQL);

         DB::unprepared(<<<'SQL'
         CREATE TRIGGER trg_ledger_transactions_no_delete
         BEFORE DELETE ON ledger_transactions
         FOR EACH ROW
         BEGIN
             SIGNAL SQLSTATE '45000'
                 SET MESSAGE_TEXT =
                     'Financial journal records cannot be deleted';
         END
         SQL);


    }

    public function down(): void
    {
        DB::unprepared(
            'DROP TRIGGER IF EXISTS trg_ledger_transactions_no_delete'
        );

        DB::unprepared(
            'DROP TRIGGER IF EXISTS trg_ledger_transactions_no_update'
        );

        DB::unprepared(
            'DROP TRIGGER IF EXISTS trg_customer_ledger_no_delete'
        );

        DB::unprepared(
            'DROP TRIGGER IF EXISTS trg_customer_ledger_no_update'
        );

        DB::unprepared(
            'DROP TRIGGER IF EXISTS trg_ledger_entries_no_delete'
        );

        DB::unprepared(
            'DROP TRIGGER IF EXISTS trg_ledger_entries_no_update'
        );
    }
};
