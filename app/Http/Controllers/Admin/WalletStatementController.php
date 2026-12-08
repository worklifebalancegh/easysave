<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PaymentDestination;
use App\Models\WalletStatementBatch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\File;

class WalletStatementController extends Controller
{
    //
    public function index()
    {
        return view('admin.wallet-statements.index', [
            'batches' => WalletStatementBatch::query()
                ->with(['destination', 'creator'])
                ->withCount('transactions')
                ->latest('created_at')
                ->paginate(20),

            'destinations' => PaymentDestination::query()
                ->where('verification_status', 'verified')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'payment_destination_id' => [
                'required',
                'exists:payment_destinations,id',
            ],
            'statement_reference' => [
                'required', 'string', 'max:120',
            ],
            'period_start' => [
                'required', 'date_format:Y-m-d',
            ],
            'period_end' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:period_start',
            ],
            'statement_file' => [
                'required',
                File::types(['pdf', 'csv'])->max('10mb'),
            ],
        ]);

        $destination = PaymentDestination::query()
            ->where('verification_status', 'verified')
            ->findOrFail($data['payment_destination_id']);

        $file = $request->file('statement_file');

        $path = $file->storeAs(
            'finance/statements/' . $destination->id,
            Str::uuid() . '.' . $file->extension(),
            'local'
        );

        try {
            DB::transaction(function () use (
                $data, $destination, $request, $path, $file
            ) {
                $batch = new WalletStatementBatch();

                $batch->forceFill([
                    'payment_destination_id' => $destination->id,
                    'statement_reference' =>
                        trim($data['statement_reference']),
                    'source_type' => 'provider_statement',
                    'file_path' => $path,
                    'file_sha256' => hash_file(
                        'sha256',
                        $file->getRealPath()
                    ),
                    'period_start' => $data['period_start'],
                    'period_end' => $data['period_end'],
                    'created_by' => $request->user()->id,
                ])->save();
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }

        return redirect()
            ->route('admin.wallet-statements.index')
            ->with('success', 'Wallet statement uploaded successfully.');
    }

    public function download(WalletStatementBatch $batch)
    {
        abort_unless(
            Storage::disk('local')->exists($batch->file_path),
            404
        );

        return Storage::disk('local')->download(
            $batch->file_path,
            'wallet-statement-' . $batch->id . '.' .
                pathinfo($batch->file_path, PATHINFO_EXTENSION),
            [
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]
        );
    }
    
}
