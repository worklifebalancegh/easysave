<?php
namespace Tests\Unit;
use App\Enums\SavingsPayoutStatus as Status;
use PHPUnit\Framework\TestCase;
class PayoutPreReservationHoldTest extends TestCase
{
    public function test_authorized_payout_can_be_held(): void
    {
        self::assertTrue(Status::Authorized->canTransitionTo(Status::Exception));
        self::assertFalse(Status::Exception->releasesRequestSlot());
    }
    public function test_hold_requires_fresh_review(): void
    {
        self::assertTrue(Status::Exception->canTransitionTo(Status::UnderReview));
        self::assertFalse(Status::Exception->canTransitionTo(Status::Authorized));
        self::assertFalse(Status::Exception->canTransitionTo(Status::Approved));
        self::assertTrue(Status::Approved->canTransitionTo(Status::Processing));
        self::assertTrue(Status::Processing->canTransitionTo(Status::Settled));
        self::assertFalse(Status::Approved->canTransitionTo(Status::Settled));
    }
}
