<?php

namespace Tests\Unit;

use App\Enums\SavingsPayoutStatus as Status;
use PHPUnit\Framework\TestCase;

class SavingsPayoutWorkflowTest extends TestCase
{
    public function test_requested_payout_can_enter_review(): void
    {
        $this->assertTrue(
            Status::Requested->canTransitionTo(
                Status::UnderReview
            )
        );
    }

    public function test_review_cannot_be_skipped(): void
    {
        $this->assertFalse(
            Status::Requested->canTransitionTo(
                Status::Authorized
            )
        );
    }

    public function test_review_can_be_recommended(): void
    {
        $this->assertTrue(
            Status::UnderReview->canTransitionTo(
                Status::Reviewed
            )
        );
    }

    public function test_reviewed_payout_can_be_authorized(): void
    {
        $this->assertTrue(
            Status::Reviewed->canTransitionTo(
                Status::Authorized
            )
        );
    }

    public function test_authorization_cannot_be_skipped(): void
    {
        $this->assertFalse(
            Status::Reviewed->canTransitionTo(
                Status::Approved
            )
        );
    }

    public function test_financial_approval_is_not_yet_enabled(): void
    {
        $this->assertFalse(
            Status::Authorized->canTransitionTo(
                Status::Approved
            )
        );
    }

    public function test_exception_can_be_reopened(): void
    {
        $this->assertTrue(
            Status::Exception->canTransitionTo(
                Status::UnderReview
            )
        );
    }

    public function test_exception_cannot_be_directly_authorized(): void
    {
        $this->assertFalse(
            Status::Exception->canTransitionTo(
                Status::Authorized
            )
        );
    }

    public function test_authorized_payout_retains_slot(): void
    {
        $this->assertFalse(
            Status::Authorized->releasesRequestSlot()
        );
    }

    public function test_exception_retains_slot(): void
    {
        $this->assertFalse(
            Status::Exception->releasesRequestSlot()
        );
    }

    public function test_rejected_request_releases_slot(): void
    {
        $this->assertTrue(
            Status::Rejected->releasesRequestSlot()
        );
    }

    public function test_customer_cannot_cancel_reviewed_request(): void
    {
        $this->assertFalse(
            Status::Reviewed->canCustomerCancel()
        );
    }

    public function test_settled_payout_cannot_be_reopened(): void
    {
        $this->assertFalse(
            Status::Settled->canTransitionTo(
                Status::UnderReview
            )
        );
    }
}
