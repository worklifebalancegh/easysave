<?php

namespace App\Enums;

enum SavingsPayoutStatus: string
{
    case Requested = 'requested';
    case UnderReview = 'under_review';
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
            self::Requested => 'Awaiting Review',
            self::UnderReview => 'Under Review',
            self::Approved => 'Approved',
            self::Processing => 'Processing',
            self::Settled => 'Paid',
            self::Rejected => 'Rejected',
            self::Cancelled => 'Cancelled',
            self::Failed => 'Transfer Failed',
            self::Exception => 'Under Investigation',
        };
    }

    public function canCustomerCancel(): bool
    {
        return $this === self::Requested;
    }

    public function releasesRequestSlot(): bool
    {
        return in_array($this, [
            self::Rejected,
            self::Cancelled,
        ], true);
    }

    public function color(): string
    {
        return match ($this) {
            self::Requested,
            self::UnderReview => 'amber',

            self::Approved,
            self::Processing => 'blue',

            self::Settled => 'emerald',

            self::Rejected,
            self::Failed,
            self::Exception => 'red',

            self::Cancelled => 'slate',
        };
    }




    public function customerMessage(): string
    {
        return match ($this) {

            self::Requested =>
                'Your payout request has been received.',

            self::UnderReview =>
                'We are verifying your savings and payout information.',

            self::Reviewed =>
                'Your payout is awaiting final administrative approval.',

            self::Authorized =>
                'Your payout has been authorized and is awaiting financial processing.',

            self::Approved =>
                'Your payout has been approved for processing.',

            self::Processing =>
                'Your payout transfer is being processed.',

            self::Settled =>
                'Your payout has been successfully verified.',

            self::Exception =>
                'Your payout requires additional verification. Please contact support.',

            self::Rejected =>
                'Your payout request could not be approved. Please contact support.',

            self::Cancelled =>
                'Your payout request has been cancelled.',

            self::Failed =>
                'Your payout transfer requires further reconciliation.',
        };
    }




}
