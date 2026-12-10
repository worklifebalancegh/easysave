<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\PaymentReceipt;
use App\Models\SavingsChallenge;
use App\Models\SavingsChallengeAcceptance;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DocumentController extends Controller
{
    //
    public function index(Request $request)
    {
        $customer = $request->user();

        $filters = $request->validate([
            'type' => [
                'nullable',
                Rule::in([
                    'agreements',
                    'receipts',
                    'statements',
                ]),
            ],

            'search' => [
                'nullable',
                'string',
                'max:100',
            ],
        ]);

        $type = $filters['type'] ?? 'agreements';

        $search = trim($filters['search'] ?? '');

        $agreements = SavingsChallengeAcceptance::query()
            ->where('user_id', $customer->id)
            ->whereHas('challenge', function ($query) use ($customer) {
                $query->where('user_id', $customer->id);
            });

        $receipts = PaymentReceipt::query()
            ->where('status', 'issued')
            ->whereNull('voided_at')
            ->whereHas('payment', function ($query) use ($customer) {
                $query->where('user_id', $customer->id)
                    ->where('status', 'approved')
                    ->whereHas('challenge', function ($challenge) use ($customer) {
                        $challenge->where('user_id', $customer->id);
                    });
            });

        $statements = SavingsChallenge::query()
            ->where('user_id', $customer->id);

        $summary = [
            'agreements' => (clone $agreements)->count(),
            'receipts' => (clone $receipts)->count(),
            'statements' => (clone $statements)->count(),
        ];

        $query = match ($type) {
            'agreements' => $agreements
                ->with(['agreement', 'challenge'])
                ->orderByDesc('accepted_at'),

            'receipts' => $receipts
                ->with(['payment.challenge'])
                ->orderByDesc('issued_at'),

            'statements' => $statements
                ->with('product')
                ->latest(),
        };

        if ($search !== '') {

            match ($type) {

                'agreements' => $query->where(
                    function ($query) use ($search) {

                        $query->whereHas(
                            'agreement',
                            fn ($agreement) => $agreement
                                ->where('title', 'like', "%{$search}%")
                        )->orWhereHas(
                            'challenge',
                            fn ($challenge) => $challenge
                                ->where('name', 'like', "%{$search}%")
                                ->orWhere(
                                    'challenge_code',
                                    'like',
                                    "%{$search}%"
                                )
                        );
                    }
                ),

                'receipts' => $query->where(
                    function ($query) use ($search) {

                        $query->where(
                            'receipt_number',
                            'like',
                            "%{$search}%"
                        )->orWhereHas(
                            'payment.challenge',
                            fn ($challenge) => $challenge
                                ->where('name', 'like', "%{$search}%")
                                ->orWhere(
                                    'challenge_code',
                                    'like',
                                    "%{$search}%"
                                )
                        );
                    }
                ),

                'statements' => $query->where(
                    function ($query) use ($search) {

                        $query->where(
                            'name',
                            'like',
                            "%{$search}%"
                        )->orWhere(
                            'challenge_code',
                            'like',
                            "%{$search}%"
                        );
                    }
                ),
            };
        }

        $documents = $query
            ->paginate(12)
            ->withQueryString();

        return response()
            ->view(
                'customer.account.documents.index',
                compact(
                    'documents',
                    'summary',
                    'type',
                    'search'
                )
            )
            ->header(
                'Cache-Control',
                'no-store, private'
            );
    }

    public function showAgreement(
        Request $request,
        SavingsChallengeAcceptance $acceptance
    ) {
        $this->authorizeAgreement(
            $request,
            $acceptance
        );

        return response()
            ->view(
                'customer.account.documents.agreement',
                compact('acceptance')
            )
            ->header(
                'Cache-Control',
                'no-store, private'
            );
    }

    public function downloadAgreement(
        Request $request,
        SavingsChallengeAcceptance $acceptance
    ) {
        $this->authorizeAgreement(
            $request,
            $acceptance
        );

        $pdf = Pdf::loadView(
            'pdf.savings-agreement',
            compact('acceptance')
        )->setPaper('a4');

        $response = $pdf->download(
            'EasySaveGH-Agreement-' .
            $acceptance->id . '.pdf'
        );

        $response->headers->set(
            'Cache-Control',
            'no-store, private'
        );

        return $response;
    }

    private function authorizeAgreement(
        Request $request,
        SavingsChallengeAcceptance $acceptance
    ): void {

        $customerId = (int) $request->user()->id;

        abort_unless(
            (int) $acceptance->user_id === $customerId,
            404
        );

        $acceptance->load([
            'agreement',
            'challenge',
        ]);

        abort_unless(
            $acceptance->challenge
                && $acceptance->agreement
                && (int) $acceptance->challenge->user_id
                    === $customerId,
            404
        );

        abort_unless(
            (int) $acceptance->agreement->savings_product_id
                === (int) $acceptance->challenge->savings_product_id,
            409,
            'The agreement record requires administrative review.'
        );

        $calculatedHash = hash(
            'sha256',
            $acceptance->agreement->content
        );

        abort_unless(
            hash_equals(
                $acceptance->agreement_hash,
                $calculatedHash
            )
            && hash_equals(
                $acceptance->agreement->content_hash,
                $calculatedHash
            ),
            409,
            'The accepted agreement could not be verified. '
            . 'Please contact EasySaveGH support.'
        );
    }
    
}
