<?php

namespace Tests\Unit;

use App\Enums\{PayoutDisbursementStatus as DS, SavingsPayoutStatus as PS};
use PHPUnit\Framework\TestCase;

final class PayoutDisbursementWorkflowTest extends TestCase
{
    public function test_only_test_disbursement_transitions_are_released(): void
    {
        self::assertTrue(PS::Approved->canTransitionTo(PS::Processing));
        self::assertFalse(PS::Authorized->canTransitionTo(PS::Processing));
        self::assertTrue(PS::Processing->canTransitionTo(PS::Settled));
        self::assertTrue(DS::Prepared->canTransitionTo(DS::InProgress));
        self::assertTrue(DS::InProgress->canTransitionTo(DS::TransferRecorded));
        self::assertTrue(DS::Prepared->canTransitionTo(DS::Uncertain));
        self::assertTrue(DS::TransferRecorded->canTransitionTo(DS::Uncertain));
        self::assertTrue(DS::TransferRecorded->canTransitionTo(DS::Settled));
        self::assertFalse(DS::Uncertain->canTransitionTo(DS::InProgress));
        self::assertFalse(DS::Uncertain->releasesActiveSlot());
        self::assertTrue(DS::Uncertain->canTransitionTo(DS::Failed));
        self::assertTrue(DS::Prepared->canTransitionTo(DS::Cancelled));
        self::assertTrue(PS::Failed->releasesRequestSlot());
        self::assertFalse(DS::TransferRecorded->canTransitionTo(DS::Failed));
        self::assertFalse(PS::Processing->releasesRequestSlot());
    }
}
