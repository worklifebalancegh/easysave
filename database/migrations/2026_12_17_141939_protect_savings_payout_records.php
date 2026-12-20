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
            CREATE TRIGGER spr_before_insert
            BEFORE INSERT ON savings_payout_requests
            FOR EACH ROW
            BEGIN
                IF NEW.status <> 'requested'
                    OR NOT (NEW.active_slot <=> 1)
                    OR NEW.currency <> 'GHS'
                    OR NEW.gross_amount <= 0
                    OR NEW.deduction_amount <> 0
                    OR NEW.net_amount <> NEW.gross_amount
                    OR NEW.cancelled_at IS NOT NULL
                    OR NEW.settled_at IS NOT NULL
                THEN
                    SIGNAL SQLSTATE '45000'
                    SET MESSAGE_TEXT =
                        'Invalid initial payout request';
                END IF;
            END
        ");

        DB::unprepared("
            CREATE TRIGGER spr_before_update
            BEFORE UPDATE ON savings_payout_requests
            FOR EACH ROW
            BEGIN

                IF NOT (OLD.id <=> NEW.id)
                    OR NOT (OLD.reference <=> NEW.reference)
                    OR NOT (OLD.request_token <=> NEW.request_token)
                    OR NOT (OLD.user_id <=> NEW.user_id)
                    OR NOT (
                        OLD.savings_challenge_id
                        <=> NEW.savings_challenge_id
                    )
                    OR NOT (
                        OLD.customer_payout_account_id
                        <=> NEW.customer_payout_account_id
                    )
                    OR NOT (
                        OLD.savings_challenge_maturity_id
                        <=> NEW.savings_challenge_maturity_id
                    )
                    OR NOT (OLD.type <=> NEW.type)
                    OR NOT (OLD.currency <=> NEW.currency)
                    OR NOT (OLD.gross_amount <=> NEW.gross_amount)
                    OR NOT (
                        OLD.deduction_amount
                        <=> NEW.deduction_amount
                    )
                    OR NOT (OLD.net_amount <=> NEW.net_amount)
                    OR NOT (
                        OLD.payout_account_snapshot
                        <=> NEW.payout_account_snapshot
                    )
                    OR NOT (
                        OLD.eligibility_snapshot
                        <=> NEW.eligibility_snapshot
                    )
                    OR NOT (
                        OLD.authorized_at <=> NEW.authorized_at
                    )
                    OR NOT (
                        OLD.requested_at <=> NEW.requested_at
                    )
                    OR NOT (
                        OLD.created_at <=> NEW.created_at
                    )
                THEN
                    SIGNAL SQLSTATE '45000'
                    SET MESSAGE_TEXT =
                        'Payout financial identity is immutable';
                END IF;

                IF OLD.status <> 'requested'
                    OR NEW.status <> 'cancelled'
                    OR NEW.active_slot IS NOT NULL
                    OR NEW.cancelled_at IS NULL
                    OR NEW.settled_at IS NOT NULL
                THEN
                    SIGNAL SQLSTATE '45000'
                    SET MESSAGE_TEXT =
                        'Invalid payout status transition';
                END IF;

            END
        ");

        DB::unprepared("
            CREATE TRIGGER spr_before_delete
            BEFORE DELETE ON savings_payout_requests
            FOR EACH ROW
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Payout requests cannot be deleted'
        ");

        DB::unprepared("
            CREATE TRIGGER spe_before_update
            BEFORE UPDATE ON savings_payout_events
            FOR EACH ROW
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Payout events cannot be updated'
        ");

        DB::unprepared("
            CREATE TRIGGER spe_before_delete
            BEFORE DELETE ON savings_payout_events
            FOR EACH ROW
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Payout events cannot be deleted'
        ");
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        foreach ([
            'spr_before_insert',
            'spr_before_update',
            'spr_before_delete',
            'spe_before_update',
            'spe_before_delete',
        ] as $trigger) {

            DB::unprepared(
                "DROP TRIGGER IF EXISTS {$trigger}"
            );
        }
    }
};
