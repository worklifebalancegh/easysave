<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') { return; }
        DB::unprepared('DROP TRIGGER IF EXISTS spr_before_update');
        DB::unprepared(<<<'SQL'
CREATE TRIGGER spr_before_update
BEFORE UPDATE ON savings_payout_requests
FOR EACH ROW
BEGIN
    /*
    |--------------------------------------------------------------------------
    | Immutable identity, linkage, snapshot, and financial amount checks
    |--------------------------------------------------------------------------
    */
    IF NOT (OLD.reference <=> NEW.reference)
        OR NOT (OLD.request_token <=> NEW.request_token)
        OR NOT (OLD.user_id <=> NEW.user_id)
        OR NOT (OLD.savings_challenge_id <=> NEW.savings_challenge_id)
        OR NOT (OLD.customer_payout_account_id <=> NEW.customer_payout_account_id)
        OR NOT (OLD.savings_challenge_maturity_id <=> NEW.savings_challenge_maturity_id)
        OR NOT (OLD.type <=> NEW.type)
        OR NOT (OLD.currency <=> NEW.currency)
        OR NOT (OLD.gross_amount <=> NEW.gross_amount)
        OR NOT (OLD.deduction_amount <=> NEW.deduction_amount)
        OR NOT (OLD.net_amount <=> NEW.net_amount)
        OR NOT (OLD.payout_account_snapshot <=> NEW.payout_account_snapshot)
        OR NOT (OLD.eligibility_snapshot <=> NEW.eligibility_snapshot)
        OR NOT (OLD.authorized_at <=> NEW.authorized_at)
        OR NOT (OLD.requested_at <=> NEW.requested_at)
    THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT =
            'Payout request identity and amounts are immutable';
    END IF;

    /*
    |--------------------------------------------------------------------------
    | Allowed status transitions
    |--------------------------------------------------------------------------
    */
    IF NOT (
        (OLD.status = 'requested'
            AND NEW.status IN (
                'under_review',
                'cancelled'
            ))

        OR

        (OLD.status = 'under_review'
            AND NEW.status IN (
                'reviewed',
                'rejected',
                'exception'
            ))

        OR

        (OLD.status = 'reviewed'
            AND NEW.status IN (
                'authorized',
                'rejected',
                'exception'
            ))

        OR

        (OLD.status = 'authorized' AND NEW.status = 'exception')

        OR

        (OLD.status = 'exception'
            AND NEW.status IN (
                'under_review',
                'rejected'
            ))
    )
    THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT =
            'Invalid payout review transition';
    END IF;

    /*
    |--------------------------------------------------------------------------
    | Active slot gating
    |--------------------------------------------------------------------------
    */
    IF (OLD.status = 'authorized' AND NEW.status = 'exception')
        OR (OLD.status = 'exception' AND NEW.status IN ('under_review','rejected'))
    THEN
        IF EXISTS (SELECT 1 FROM savings_payout_postings WHERE savings_payout_request_id = OLD.id)
            OR EXISTS (SELECT 1 FROM payout_disbursements WHERE savings_payout_request_id = OLD.id)
        THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Financial activity blocks administrative transition';
        END IF;
    END IF;

    IF NEW.status IN ('cancelled', 'rejected')
    THEN
        IF NEW.active_slot IS NOT NULL
        THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Terminal request must release active slot';
        END IF;
    ELSE
        IF NOT (NEW.active_slot <=> 1)
        THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Blocking payout must retain active slot';
        END IF;
    END IF;

    /*
    |--------------------------------------------------------------------------
    | Review assignment & round immutability
    |--------------------------------------------------------------------------
    */
    IF NEW.status = 'under_review'
    THEN
        IF NEW.assigned_to IS NULL
            OR NEW.assigned_at IS NULL
            OR NEW.assigned_to = NEW.user_id
            OR NEW.review_round <> OLD.review_round + 1
            OR NEW.reviewed_by IS NOT NULL
            OR NEW.reviewed_at IS NOT NULL
        THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Invalid payout review assignment';
        END IF;
    ELSE
        IF NOT (OLD.assigned_to <=> NEW.assigned_to)
            OR NOT (OLD.assigned_at <=> NEW.assigned_at)
            OR OLD.review_round <> NEW.review_round
        THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Review assignment cannot be changed';
        END IF;
    END IF;

    /*
    |--------------------------------------------------------------------------
    | Review evidence & maker-checker checks
    |--------------------------------------------------------------------------
    */
    IF NEW.status = 'reviewed'
    THEN
        IF NEW.reviewed_by IS NULL
            OR NEW.reviewed_at IS NULL
            OR NOT (NEW.reviewed_by <=> NEW.assigned_to)
        THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Assigned officer must complete review';
        END IF;
    ELSEIF NEW.status <> 'under_review'
    THEN
        IF NOT (OLD.reviewed_by <=> NEW.reviewed_by)
            OR NOT (OLD.reviewed_at <=> NEW.reviewed_at)
        THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Existing review evidence cannot be changed';
        END IF;
    END IF;

    /*
    |--------------------------------------------------------------------------
    | Authorization evidence & independence
    |--------------------------------------------------------------------------
    */
    IF NEW.status = 'authorized'
    THEN
        IF NEW.authorized_by IS NULL
            OR NEW.admin_authorized_at IS NULL
            OR NEW.reviewed_by IS NULL
            OR NEW.authorized_by = NEW.reviewed_by
            OR NEW.authorized_by = NEW.assigned_to
            OR NEW.authorized_by = NEW.user_id
        THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Independent payout authorization required';
        END IF;
    ELSEIF OLD.status = 'exception' AND NEW.status = 'under_review'
    THEN
        IF NEW.authorized_by IS NOT NULL OR NEW.admin_authorized_at IS NOT NULL THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Reopened payout must clear authorization';
        END IF;
    ELSE
        IF NOT (OLD.authorized_by <=> NEW.authorized_by)
            OR NOT (
                OLD.admin_authorized_at
                <=> NEW.admin_authorized_at
            )
        THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Invalid authorization field modification';
        END IF;
    END IF;

    /*
    |--------------------------------------------------------------------------
    | Rejection evidence & independence
    |--------------------------------------------------------------------------
    */
    IF NEW.status = 'rejected'
    THEN
        IF NEW.rejected_by IS NULL
            OR NEW.rejected_at IS NULL
            OR NEW.rejection_reason IS NULL
            OR NEW.rejected_by = NEW.user_id
            OR NEW.rejected_by = NEW.assigned_to
            OR NEW.rejected_by = NEW.reviewed_by
        THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Independent rejection evidence required';
        END IF;
    ELSE
        IF NOT (OLD.rejected_by <=> NEW.rejected_by)
            OR NOT (OLD.rejected_at <=> NEW.rejected_at)
            OR NOT (
                OLD.rejection_reason
                <=> NEW.rejection_reason
            )
        THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Invalid rejection field modification';
        END IF;
    END IF;

    /*
    |--------------------------------------------------------------------------
    | Cancellation timestamp gating
    |--------------------------------------------------------------------------
    */
    IF NEW.status = 'cancelled'
    THEN
        IF NEW.cancelled_at IS NULL
        THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Cancellation timestamp required';
        END IF;
    ELSE
        IF NOT (OLD.cancelled_at <=> NEW.cancelled_at)
        THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Invalid cancellation timestamp';
        END IF;
    END IF;

    /*
    |--------------------------------------------------------------------------
    | Exception & settlement guards
    |--------------------------------------------------------------------------
    */
    IF NEW.status = 'exception'
        AND NEW.exception_code IS NULL
    THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT =
            'Exception category required';
    END IF;

    IF NEW.settled_at IS NOT NULL
    THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT =
            'Settlement is not yet supported';
    END IF;
END
SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') { return; }
        DB::unprepared('DROP TRIGGER IF EXISTS spr_before_update');
        DB::unprepared(<<<'SQL'
CREATE TRIGGER spr_before_update
BEFORE UPDATE ON savings_payout_requests
FOR EACH ROW
BEGIN
    /*
    |--------------------------------------------------------------------------
    | Immutable identity, linkage, snapshot, and financial amount checks
    |--------------------------------------------------------------------------
    */
    IF NOT (OLD.reference <=> NEW.reference)
        OR NOT (OLD.request_token <=> NEW.request_token)
        OR NOT (OLD.user_id <=> NEW.user_id)
        OR NOT (OLD.savings_challenge_id <=> NEW.savings_challenge_id)
        OR NOT (OLD.customer_payout_account_id <=> NEW.customer_payout_account_id)
        OR NOT (OLD.savings_challenge_maturity_id <=> NEW.savings_challenge_maturity_id)
        OR NOT (OLD.type <=> NEW.type)
        OR NOT (OLD.currency <=> NEW.currency)
        OR NOT (OLD.gross_amount <=> NEW.gross_amount)
        OR NOT (OLD.deduction_amount <=> NEW.deduction_amount)
        OR NOT (OLD.net_amount <=> NEW.net_amount)
        OR NOT (OLD.payout_account_snapshot <=> NEW.payout_account_snapshot)
        OR NOT (OLD.eligibility_snapshot <=> NEW.eligibility_snapshot)
        OR NOT (OLD.authorized_at <=> NEW.authorized_at)
        OR NOT (OLD.requested_at <=> NEW.requested_at)
    THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT =
            'Payout request identity and amounts are immutable';
    END IF;

    /*
    |--------------------------------------------------------------------------
    | Allowed status transitions
    |--------------------------------------------------------------------------
    */
    IF NOT (
        (OLD.status = 'requested'
            AND NEW.status IN (
                'under_review',
                'cancelled'
            ))

        OR

        (OLD.status = 'under_review'
            AND NEW.status IN (
                'reviewed',
                'rejected',
                'exception'
            ))

        OR

        (OLD.status = 'reviewed'
            AND NEW.status IN (
                'authorized',
                'rejected',
                'exception'
            ))

        OR

        (OLD.status = 'exception'
            AND NEW.status IN (
                'under_review',
                'rejected'
            ))
    )
    THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT =
            'Invalid payout review transition';
    END IF;

    /*
    |--------------------------------------------------------------------------
    | Active slot gating
    |--------------------------------------------------------------------------
    */
    IF NEW.status IN ('cancelled', 'rejected')
    THEN
        IF NEW.active_slot IS NOT NULL
        THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Terminal request must release active slot';
        END IF;
    ELSE
        IF NOT (NEW.active_slot <=> 1)
        THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Blocking payout must retain active slot';
        END IF;
    END IF;

    /*
    |--------------------------------------------------------------------------
    | Review assignment & round immutability
    |--------------------------------------------------------------------------
    */
    IF NEW.status = 'under_review'
    THEN
        IF NEW.assigned_to IS NULL
            OR NEW.assigned_at IS NULL
            OR NEW.assigned_to = NEW.user_id
            OR NEW.review_round <> OLD.review_round + 1
            OR NEW.reviewed_by IS NOT NULL
            OR NEW.reviewed_at IS NOT NULL
        THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Invalid payout review assignment';
        END IF;
    ELSE
        IF NOT (OLD.assigned_to <=> NEW.assigned_to)
            OR NOT (OLD.assigned_at <=> NEW.assigned_at)
            OR OLD.review_round <> NEW.review_round
        THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Review assignment cannot be changed';
        END IF;
    END IF;

    /*
    |--------------------------------------------------------------------------
    | Review evidence & maker-checker checks
    |--------------------------------------------------------------------------
    */
    IF NEW.status = 'reviewed'
    THEN
        IF NEW.reviewed_by IS NULL
            OR NEW.reviewed_at IS NULL
            OR NOT (NEW.reviewed_by <=> NEW.assigned_to)
        THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Assigned officer must complete review';
        END IF;
    ELSEIF NEW.status <> 'under_review'
    THEN
        IF NOT (OLD.reviewed_by <=> NEW.reviewed_by)
            OR NOT (OLD.reviewed_at <=> NEW.reviewed_at)
        THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Existing review evidence cannot be changed';
        END IF;
    END IF;

    /*
    |--------------------------------------------------------------------------
    | Authorization evidence & independence
    |--------------------------------------------------------------------------
    */
    IF NEW.status = 'authorized'
    THEN
        IF NEW.authorized_by IS NULL
            OR NEW.admin_authorized_at IS NULL
            OR NEW.reviewed_by IS NULL
            OR NEW.authorized_by = NEW.reviewed_by
            OR NEW.authorized_by = NEW.assigned_to
            OR NEW.authorized_by = NEW.user_id
        THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Independent payout authorization required';
        END IF;
    ELSE
        IF NOT (OLD.authorized_by <=> NEW.authorized_by)
            OR NOT (
                OLD.admin_authorized_at
                <=> NEW.admin_authorized_at
            )
        THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Invalid authorization field modification';
        END IF;
    END IF;

    /*
    |--------------------------------------------------------------------------
    | Rejection evidence & independence
    |--------------------------------------------------------------------------
    */
    IF NEW.status = 'rejected'
    THEN
        IF NEW.rejected_by IS NULL
            OR NEW.rejected_at IS NULL
            OR NEW.rejection_reason IS NULL
            OR NEW.rejected_by = NEW.user_id
            OR NEW.rejected_by = NEW.assigned_to
            OR NEW.rejected_by = NEW.reviewed_by
        THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Independent rejection evidence required';
        END IF;
    ELSE
        IF NOT (OLD.rejected_by <=> NEW.rejected_by)
            OR NOT (OLD.rejected_at <=> NEW.rejected_at)
            OR NOT (
                OLD.rejection_reason
                <=> NEW.rejection_reason
            )
        THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Invalid rejection field modification';
        END IF;
    END IF;

    /*
    |--------------------------------------------------------------------------
    | Cancellation timestamp gating
    |--------------------------------------------------------------------------
    */
    IF NEW.status = 'cancelled'
    THEN
        IF NEW.cancelled_at IS NULL
        THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Cancellation timestamp required';
        END IF;
    ELSE
        IF NOT (OLD.cancelled_at <=> NEW.cancelled_at)
        THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT =
                'Invalid cancellation timestamp';
        END IF;
    END IF;

    /*
    |--------------------------------------------------------------------------
    | Exception & settlement guards
    |--------------------------------------------------------------------------
    */
    IF NEW.status = 'exception'
        AND NEW.exception_code IS NULL
    THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT =
            'Exception category required';
    END IF;

    IF NEW.settled_at IS NOT NULL
    THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT =
            'Settlement is not yet supported';
    END IF;
END
SQL);
    }
};
