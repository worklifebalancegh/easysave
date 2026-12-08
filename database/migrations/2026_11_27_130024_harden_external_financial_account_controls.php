<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_efa_insert_guard
BEFORE INSERT ON external_financial_accounts
FOR EACH ROW
BEGIN
    IF NEW.status <> 'pending'
       OR NEW.verified_by IS NOT NULL
       OR NEW.verified_at IS NOT NULL
    THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'External account must begin as pending';
    END IF;
END
SQL);

        DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_efa_update_guard
BEFORE UPDATE ON external_financial_accounts
FOR EACH ROW
BEGIN
    IF NOT (OLD.id <=> NEW.id)
       OR NOT (OLD.ledger_account_id <=> NEW.ledger_account_id)
       OR NOT (
           OLD.payment_destination_id
           <=> NEW.payment_destination_id
       )
       OR NOT (OLD.account_code <=> NEW.account_code)
       OR NOT (OLD.account_name <=> NEW.account_name)
       OR NOT (OLD.account_type <=> NEW.account_type)
       OR NOT (OLD.provider <=> NEW.provider)
       OR NOT (
           OLD.account_identifier_hash
           <=> NEW.account_identifier_hash
       )
       OR NOT (
           OLD.account_identifier_masked
           <=> NEW.account_identifier_masked
       )
       OR NOT (OLD.currency <=> NEW.currency)
       OR NOT (OLD.created_by <=> NEW.created_by)
       OR NOT (OLD.created_at <=> NEW.created_at)
    THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'External financial account identity is immutable';
    END IF;

    IF OLD.status = 'pending'
       AND NEW.status = 'active'
    THEN
        IF NEW.verified_by IS NULL
           OR NEW.verified_at IS NULL
           OR NEW.verified_by = NEW.created_by
        THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT =
                    'Independent account verification required';
        END IF;
    ELSE
        IF NOT (OLD.verified_by <=> NEW.verified_by)
           OR NOT (OLD.verified_at <=> NEW.verified_at)
        THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT =
                    'Account verification evidence is immutable';
        END IF;
    END IF;

    IF OLD.status <> NEW.status
       AND NOT (
           (OLD.status = 'pending' AND NEW.status = 'active')
           OR
           (OLD.status = 'pending' AND NEW.status = 'closed')
           OR
           (OLD.status = 'active' AND NEW.status = 'suspended')
           OR
           (OLD.status = 'suspended' AND NEW.status = 'active')
           OR
           (OLD.status = 'suspended' AND NEW.status = 'closed')
       )
    THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Invalid external account status transition';
    END IF;
END
SQL);

        DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_efa_no_delete
BEFORE DELETE ON external_financial_accounts
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT =
            'External financial accounts cannot be deleted';
END
SQL);

        DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_efar_no_update
BEFORE UPDATE ON external_financial_account_reviews
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT =
            'External account reviews are immutable';
END
SQL);

        DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_efar_no_delete
BEFORE DELETE ON external_financial_account_reviews
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT =
            'External account reviews cannot be deleted';
END
SQL);
    }

    public function down(): void
    {
        foreach ([
            'trg_efa_insert_guard',
            'trg_efa_update_guard',
            'trg_efa_no_delete',
            'trg_efar_no_update',
            'trg_efar_no_delete',
        ] as $trigger) {
            DB::unprepared(
                'DROP TRIGGER IF EXISTS ' . $trigger
            );
        }
    }
};
