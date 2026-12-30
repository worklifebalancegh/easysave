<?php

namespace App\Enums;

enum SavingsPayoutStatus: string
{
    case Requested = 'requested';
    case UnderReview = 'under_review';
    case Reviewed = 'reviewed';
    case Authorized = 'authorized';
    case Approved = 'approved';
    case Processing = 'processing';
    case Settled = 'settled';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';
    case Failed = 'failed';
    case Exception = 'exception';

    public function label(): string
    {
        return match ($this) {
            self::Requested => 'Requested',
            self::UnderReview => 'Under Review',
            self::Reviewed => 'Reviewed — Awaiting Approval',
            self::Authorized => 'Authorized',
            self::Approved => 'Approved — Funds Reserved',
            self::Processing => 'Processing',
            self::Settled => 'Settled — Test',
            self::Rejected => 'Rejected',
            self::Cancelled => 'Cancelled',
            self::Failed => 'Failed — Funds Restored',
            self::Exception => 'Exception',
        };
    }

    public function canTransitionTo(self $status): bool
    {
        return match ($this) {

            self::Requested => in_array($status, [
                self::UnderReview,
                self::Cancelled,
            ], true),

            self::UnderReview => in_array($status, [
                self::Reviewed,
                self::Rejected,
                self::Exception,
            ], true),

            self::Reviewed => in_array($status, [
                self::Authorized,
                self::Rejected,
                self::Exception,
            ], true),

            self::Authorized => in_array($status, [
                self::Exception,
                self::Approved,
            ], true),

            self::Approved => in_array($status,[self::Processing,self::Failed],true),
            self::Processing => in_array($status,[self::Settled,self::Failed],true),

            self::Exception => in_array($status, [
                self::UnderReview,
                self::Rejected,
            ], true),

            default => false,
        };
    }

    public function releasesRequestSlot(): bool
    {
        return in_array($this, [
            self::Rejected,
            self::Cancelled,
            self::Failed,
        ], true);
    }

    public function canCustomerCancel(): bool
    {
        return $this === self::Requested;
    }

    public function customerMessage(): string
    {
        return match ($this) {

            self::Requested =>
                'Your payout request has been received.',

            self::UnderReview =>
                'Your payout request is being reviewed.',

            self::Reviewed =>
                'Your payout request is awaiting final authorization.',

            self::Authorized =>
                'Your payout request has been authorized.',

            self::Approved =>
                'Your savings have been reserved for payout. No transfer has been made yet.',

            self::Processing =>
                'Your payout is being processed. Settlement has not yet been confirmed.',

            self::Settled =>
                'This test payout has been settled in the ledger. No real money was transferred.',

            self::Rejected =>
                'Your payout request has been declined.',

            self::Cancelled =>
                'Your payout request has been cancelled.',

            self::Failed =>
                'Your test payout could not be completed. Reserved savings were restored; you may request a new payout if eligible.',

            self::Exception =>
                'Your payout requires additional verification.',
        };
    }
}
