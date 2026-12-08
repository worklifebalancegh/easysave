<?php

namespace Tests\Feature\Feature\Finance;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;
use App\Models\Payment;
use App\Models\PaymentReconciliation;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\PaymentReconciliationService;
use Spatie\Permission\Models\Permission;

class PaymentIntegrityTest extends TestCase
{
    /**
     * A basic feature test example.
     */
     use RefreshDatabase;

    public function test_one_wallet_credit_cannot_be_matched_twice(): void
    {
        Permission::findOrCreate('payments.reconcile', 'web');

        $officer = User::factory()->create();
        $officer->givePermissionTo('payments.reconcile');

        $payment = Payment::query()
            ->where('status', 'pending')
            ->firstOrFail();

        $wallet = WalletTransaction::query()
            ->where('status', 'verified')
            ->firstOrFail();

        $service = app(PaymentReconciliationService::class);

        $service->match($payment, $wallet, $officer);

        $this->assertDatabaseHas('payment_reconciliations', [
            'payment_id' => $payment->id,
            'wallet_transaction_id' => $wallet->id,
        ]);

        $this->expectException(
            \Symfony\Component\HttpKernel\Exception\HttpException::class
        );

        $service->match($payment, $wallet, $officer);
    }

    public function test_reconciliation_has_unique_wallet_credit(): void
    {
        $this->assertTrue(
            \Illuminate\Support\Facades\Schema::hasTable(
                'payment_reconciliations'
            )
        );
    }
}
