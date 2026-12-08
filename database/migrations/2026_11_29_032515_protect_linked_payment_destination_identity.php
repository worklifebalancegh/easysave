<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_pd_linked_identity_guard
BEFORE UPDATE ON payment_destinations
FOR EACH ROW
BEGIN
    DECLARE linked_accounts INT DEFAULT 0;

    IF NOT (OLD.id <=> NEW.id)
       OR NOT (OLD.phone_number <=> NEW.phone_number)
       OR NOT (OLD.provider <=> NEW.provider)
       OR NOT (OLD.account_name <=> NEW.account_name)
       OR NOT (OLD.currency <=> NEW.currency)
       OR NOT (OLD.ledger_account_id <=> NEW.ledger_account_id)
       OR NOT (OLD.created_by <=> NEW.created_by)
       OR NOT (OLD.verified_by <=> NEW.verified_by)
       OR NOT (OLD.verified_at <=> NEW.verified_at)
       OR NOT (
           OLD.verification_status
           <=> NEW.verification_status
       )
       OR NOT (
           OLD.ownership_evidence_path
           <=> NEW.ownership_evidence_path
       )
       OR NOT (
           OLD.ownership_evidence_sha256
           <=> NEW.ownership_evidence_sha256
       )
    THEN

        SELECT COUNT(*)
        INTO linked_accounts
        FROM external_financial_accounts
        WHERE payment_destination_id = OLD.id;

        IF linked_accounts > 0 THEN

            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT =
                    'Linked payment destination identity is immutable';

        END IF;

    END IF;
END
SQL);
    }

    public function down(): void
    {
        DB::unprepared(
            'DROP TRIGGER IF EXISTS trg_pd_linked_identity_guard'
        );
    }
};
