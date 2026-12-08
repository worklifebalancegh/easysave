<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PaymentDestination;
use App\Models\WalletStatementBatch;
use App\Models\WalletTransaction;
use App\Models\WalletTransactionReview;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
//use App\Models\WalletStatementBatch;
use Illuminate\Support\Facades\Storage;

class WalletTransactionController extends Controller
{
    //
    // public function index()
    // {
    //     return view('admin.wallet-transactions.index', [
    //         'transactions' => WalletTransaction::query()
    //             ->with('destination')
    //             ->latest()
    //             ->paginate(25),
    //     ]);
    // }

    public function index()
    {
        return view('admin.wallet-transactions.index', [
            'transactions' => WalletTransaction::query()
                ->with(['destination', 'recorder', 'verifier', 'batch'])
                ->latest()
                ->paginate(25),

            'batches' => WalletStatementBatch::query()
                ->with('destination')
                ->latest('created_at')
                ->limit(100)
                ->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'wallet_statement_batch_id' => [
                'required',
                'exists:wallet_statement_batches,id',
            ],
            'provider_transaction_id' => [
                'required', 'string', 'max:120',
            ],
            'transaction_reference' => [
                'nullable', 'string', 'max:120',
            ],
            'amount' => [
                'required',
                'numeric',
                'decimal:0,2',
                'gt:0',
                'lte:9999999999999.99',
            ],
            'sender_phone' => [
                'nullable', 'string', 'max:20',
            ],
            'transacted_at' => [
                'required', 'date', 'before_or_equal:now',
            ],
        ]);

        DB::transaction(function () use ($data, $request) {
            $batch = WalletStatementBatch::query()
                ->findOrFail($data['wallet_statement_batch_id']);

            $transactionDate = \Carbon\Carbon::parse(
                $data['transacted_at']
            )->toDateString();

            abort_unless(
                $transactionDate >= $batch->period_start->toDateString()
                && $transactionDate <= $batch->period_end->toDateString(),
                422,
                'Transaction date is outside the statement period.'
            );

            $transaction = new WalletTransaction();

            $transaction->forceFill([
                'payment_destination_id' =>
                    $batch->payment_destination_id,
                'wallet_statement_batch_id' => $batch->id,
                'provider_transaction_id' =>
                    trim($data['provider_transaction_id']),
                'transaction_reference' =>
                    $data['transaction_reference'] ?? null,
                'transaction_type' => 'credit',
                'amount' => $data['amount'],
                'currency' => 'GHS',
                'sender_phone' => $data['sender_phone'] ?? null,
                'transacted_at' => $data['transacted_at'],
                'status' => 'unverified',
                'recorded_by' => $request->user()->id,
            ])->save();
        });

        return back()->with(
            'success',
            'Wallet transaction recorded for independent verification.'
        );
    }

    // public function verify(
    //     Request $request,
    //     WalletTransaction $transaction
    // ) {
    //     $data = $request->validate([
    //         'verification_note' => [
    //             'required', 'string', 'min:10', 'max:2000',
    //         ],
    //     ]);
    //
    //     DB::transaction(function () use ($transaction, $request, $data) {
    //         $transaction = WalletTransaction::query()
    //             ->lockForUpdate()
    //             ->findOrFail($transaction->id);
    //
    //         abort_unless($transaction->status === 'unverified', 409);
    //
    //         abort_if(
    //             $transaction->recorded_by === $request->user()->id,
    //             403,
    //             'A different officer must verify this transaction.'
    //         );
    //
    //         // This action must only be used after checking the
    //         // original provider statement and its evidence.
    //         $transaction->forceFill([
    //             'status' => 'verified',
    //             'verified_by' => $request->user()->id,
    //             'verified_at' => now(),
    //         ])->save();
    //
    //         $review = new WalletTransactionReview();
    //
    //         $review->forceFill([
    //             'wallet_transaction_id' => $transaction->id,
    //             'reviewed_by' => $request->user()->id,
    //             'decision' => 'verified',
    //             'verification_note' => $data['verification_note'],
    //         ])->save();
    //     });
    //
    //     return back()->with(
    //         'success',
    //         'Wallet transaction marked as verified.'
    //     );
    // }


    public function verify(
        Request $request,
        WalletTransaction $transaction
    ) {
        $data = $request->validate([
            'verification_note' => [
                'required', 'string', 'min:20', 'max:2000',
            ],
            'source_locator' => [
                'required', 'string', 'max:200',
            ],
        ]);

        DB::transaction(function () use (
            $transaction, $request, $data
        ) {
            $transaction = WalletTransaction::query()
                ->lockForUpdate()
                ->findOrFail($transaction->id);

            abort_unless(
                $transaction->status === 'unverified',
                409
            );

            abort_if(
                $transaction->recorded_by === $request->user()->id,
                403
            );

            $batch = WalletStatementBatch::query()
                ->findOrFail($transaction->wallet_statement_batch_id);

            $disk = Storage::disk('local');

            abort_unless(
                $batch->file_path &&
                $disk->exists($batch->file_path),
                422,
                'Source statement is missing.'
            );

            $actualHash = hash_file(
                'sha256',
                $disk->path($batch->file_path)
            );

            abort_unless(
                $batch->file_sha256 &&
                hash_equals($batch->file_sha256, $actualHash),
                422,
                'Statement integrity check failed.'
            );

            abort_unless(
                $transaction->transaction_type === 'credit'
                && $transaction->currency === 'GHS'
                && (float) $transaction->amount > 0,
                422
            );

            // An authorized reviewer must inspect the source record
            // and compare its transaction ID, amount, date,
            // receiving account and sender before submitting.

            $transaction->forceFill([
                'status' => 'verified',
                'verified_by' => $request->user()->id,
                'verified_at' => now(),
            ])->save();

            $review = new WalletTransactionReview();

            $review->forceFill([
                'wallet_transaction_id' => $transaction->id,
                'reviewed_by' => $request->user()->id,
                'decision' => 'verified',
                'verification_note' => $data['verification_note'],
                'wallet_statement_batch_id' => $batch->id,
                'statement_file_sha256' => $actualHash,
                'provider_transaction_id' =>
                    $transaction->provider_transaction_id,
                'source_locator' => $data['source_locator'],
            ])->save();
        });

        return back()->with(
            'success',
            'Wallet credit independently verified.'
        );
    }


}
