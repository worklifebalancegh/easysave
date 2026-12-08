<?php

namespace App\Http\Controllers\Admin\Finance;

use App\Http\Controllers\Controller;
use App\Models\ExternalFinancialAccount;
use App\Models\LedgerAccount;
use App\Models\PaymentDestination;
use App\Services\Finance\ExternalFinancialAccountService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Services\Finance\ExternalFinancialAccountLifecycleService;

class ExternalFinancialAccountController extends Controller
{

    public function index(Request $request)
    {
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:pending,active,suspended,closed'],
        ]);

        $accounts = ExternalFinancialAccount::query()
            ->with(['ledgerAccount', 'creator', 'verifier'])

            ->when(
                $data['status'] ?? null,
                fn ($query, $status) =>
                    $query->where('status', $status)
            )

            ->when(
                $data['search'] ?? null,
                function ($query, $search) {
                    $query->where(function ($query) use ($search) {
                        $query->where(
                            'account_name',
                            'like',
                            '%' . $search . '%'
                        )->orWhere(
                            'provider',
                            'like',
                            '%' . $search . '%'
                        )->orWhere(
                            'account_code',
                            'like',
                            '%' . $search . '%'
                        );
                    });
                }
            )

            ->latest()
            ->paginate(25)
            ->withQueryString();

        return view(
            'admin.finance.external.accounts.index',
            compact('accounts')
        );
    }

    public function show(ExternalFinancialAccount $account)
    {
        $account->load([
            'ledgerAccount',
            'creator',
            'verifier',
        ]);

        $reviews = $account->reviews()
            ->with('reviewer')
            ->latest('created_at')
            ->paginate(20);

        return view(
            'admin.finance.external.accounts.show',
            compact('account', 'reviews')
        );
    }



    // public function create()
    // {
    //     $ledgerAccounts = LedgerAccount::query()
    //         ->where('type', 'asset')
    //
    //         ->where('currency', 'GHS')
    //
    //         ->whereNotIn(
    //             'id',
    //             ExternalFinancialAccount::query()
    //                 ->select('ledger_account_id')
    //         )
    //
    //         ->orderBy('code')
    //
    //         ->get();
    //
    //     $destinations = PaymentDestination::query()
    //
    //         ->where('verification_status', 'verified')
    //
    //         ->whereNotNull('created_by')
    //
    //         ->whereNotNull('verified_at')
    //
    //         ->whereNotNull('verified_by')
    //
    //         ->whereColumn(
    //             'created_by',
    //             '<>',
    //             'verified_by'
    //         )
    //
    //         ->whereNotNull('ledger_account_id')
    //
    //         ->whereDoesntHave(
    //             'externalFinancialAccount'
    //         )
    //
    //         ->with('ledgerAccount')
    //
    //         ->orderBy('name')
    //
    //         ->get();
    //
    //     return view(
    //         'admin.finance.external.accounts.create',
    //         compact(
    //             'ledgerAccounts',
    //             'destinations'
    //         )
    //     );
    // }


    public function create(Request $request)
    {
        $ledgerAccounts = LedgerAccount::query()
            ->where('type', 'asset')
            ->where('currency', 'GHS')
            ->whereNotIn(
                'id',
                ExternalFinancialAccount::query()
                    ->select('ledger_account_id')
            )
            ->orderBy('code')
            ->get();

        $destinations = PaymentDestination::query()
            ->where('verification_status', 'verified')
            ->whereNotNull('verified_at')
            ->whereNotNull('verified_by')
            ->whereNotNull('created_by')
            ->whereColumn('created_by', '!=', 'verified_by')
            ->where('is_active', false)
            ->whereDoesntHave('externalFinancialAccount')
            ->orderBy('name')
            ->get();

        $selectedDestination = $destinations->firstWhere(
            'id',
            $request->integer('destination')
        );

        return view(
            'admin.finance.external.accounts.create',
            compact(
                'ledgerAccounts',
                'destinations',
                'selectedDestination'
            )
        );
    }



    public function store(
        Request $request,
        ExternalFinancialAccountService $service
    ) {
        $data = $request->validate([
            'account_name' => ['required', 'string', 'max:255'],

            'account_type' => [
                'required',
                Rule::in(['mobile_money', 'bank']),
            ],

            'provider' => ['required', 'string', 'max:80'],

            'account_identifier' => [
                'required',
                'string',
                'max:80',
            ],

            'ledger_account_id' => [
                'required',
                'exists:ledger_accounts,id',
            ],

            'payment_destination_id' => [
                'nullable',
                'exists:payment_destinations,id',
            ],
        ]);

        $service->register(
            $data,
            $request->user()
        );

        return redirect()
            ->route('admin.finance.external.accounts.index')
            ->with(
                'success',
                'Account registered and awaiting verification.'
            );
    }

    public function verify(
        Request $request,
        ExternalFinancialAccount $account,
        ExternalFinancialAccountService $service
    ) {
        $data = $request->validate([
            'account_identifier' => [
                'required',
                'string',
                'max:80',
            ],

            'notes' => [
                'required',
                'string',
                'min:20',
                'max:3000',
            ],
        ]);

        $service->verify(
            $account,
            $request->user(),
            $data['account_identifier'],
            $data['notes']
        );

        return back()->with(
            'success',
            'External financial account verified.'
        );
    }



    public function transition(
        Request $request,
        ExternalFinancialAccount $account,
        ExternalFinancialAccountLifecycleService $service
    ) {
        $data = $request->validate([
            'decision' => [
                'required',
                'in:reject,suspend,reactivate,close',
            ],

            'reason' => [
                'required',
                'string',
                'min:20',
                'max:3000',
            ],
        ]);

        $officer = $request->user();

        match ($data['decision']) {
            'reject' => $service->reject(
                $account, $officer, $data['reason']
            ),

            'suspend' => $service->suspend(
                $account, $officer, $data['reason']
            ),

            'reactivate' => $service->reactivate(
                $account, $officer, $data['reason']
            ),

            'close' => $service->close(
                $account, $officer, $data['reason']
            ),
        };

        return back()->with(
            'success',
            'Financial account status updated.'
        );
    }


}
