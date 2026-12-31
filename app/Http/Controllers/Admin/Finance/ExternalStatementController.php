<?php

namespace App\Http\Controllers\Admin\Finance;

use App\Http\Controllers\Controller;
use App\Models\ExternalFinancialAccount;
use App\Models\ExternalStatement;
use App\Models\ExternalStatementEvidence;
use App\Enums\ExternalStatementStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Services\Finance\Statements\ExternalStatementImportService;
use App\Services\Finance\Statements\ExternalStatementVerificationService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use App\Services\Finance\FinancialAuditService;


class ExternalStatementController extends Controller
{

  public function index(Request $request)
  {
      $data = $request->validate([
          'account_id' => [
              'nullable',
              'exists:external_financial_accounts,id',
          ],

          'status' => [
              'nullable',
              'in:pending_verification,verified,rejected',
          ],
      ]);

      $accounts = ExternalFinancialAccount::query()
          ->orderBy('account_name')
          ->get();

      $statements = ExternalStatement::query()
          ->with(['account', 'importer', 'verifier'])

          ->when(
              $data['account_id'] ?? null,
              fn ($query, $id) =>
                  $query->where(
                      'external_financial_account_id',
                      $id
                  )
          )

          ->when(
              $data['status'] ?? null,
              fn ($query, $status) =>
                  $query->where('status', $status)
          )

          ->latest('period_end_at')
          ->paginate(25)
          ->withQueryString();

      return view(
          'admin.finance.external.statements.index',
          compact('accounts', 'statements')
      );
  }


    public function create()
    {
        $accounts = ExternalFinancialAccount::query()
            ->where('status', 'active')
            ->orderBy('account_name')
            ->get();

        return view(
            'admin.finance.external.statements.create',
            compact('accounts')
        );
    }

    public function store(
        Request $request,
        ExternalStatementImportService $service
    ) {
        $data = $request->validate([
            'external_financial_account_id' => [
                'required',
                'exists:external_financial_accounts,id',
            ],

            'statement_file' => [
                'required',
                'file',
                'mimes:csv,txt',
                'max:20480',
            ],

            'period_start' => [
                'required',
                'date_format:Y-m-d',
            ],

            'period_end' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:period_start',
            ],

            'opening_balance' => [
                'required',
                'regex:/^-?\d{1,22}\.\d{2}$/D',
            ],

            'closing_balance' => [
                'required',
                'regex:/^-?\d{1,22}\.\d{2}$/D',
            ],
        ]);

        $account = ExternalFinancialAccount::query()
            ->findOrFail(
                $data['external_financial_account_id']
            );

        $start = CarbonImmutable::parse(
            $data['period_start'],
            'Africa/Accra'
        )->startOfDay();

        // The UI uses inclusive calendar dates.
        // Convert the end date to an exclusive boundary.
        $end = CarbonImmutable::parse(
            $data['period_end'],
            'Africa/Accra'
        )->startOfDay()->addDay();

        $statement = $service->import(
            account: $account,
            file: $request->file('statement_file'),
            periodStart: $start,
            periodEnd: $end,
            openingBalance: $data['opening_balance'],
            closingBalance: $data['closing_balance'],
            officer: $request->user()
        );

        return redirect()
            ->route(
                'admin.finance.external.statements.show',
                $statement
            )
            ->with(
                'success',
                'Statement imported and awaiting verification.'
            );
    }

    public function show(ExternalStatement $statement)
    {
        $statement->load([
            'account',
            'importer',
            'verifier',
            'reviews',
        ]);

        $transactions = $statement->transactions()
            ->with('match')
            ->orderBy('transaction_at')
            ->orderBy('id')
            ->paginate(50);

        return view(
            'admin.finance.external.statements.show',
            ['statement'=>$statement, 'transactions'=>$transactions, 'originalEvidence'=>ExternalStatementEvidence::query()->where('external_statement_id',$statement->id)->where('evidence_type','original_provider_statement')->first()]
        );
    }

    public function verify(
        Request $request,
        ExternalStatement $statement,
        ExternalStatementVerificationService $service
    ) {
        $data = $request->validate([
            'notes' => [
                'required',
                'string',
                'min:20',
                'max:3000',
            ],

            'source_confirmed' => ['accepted'],

            'opening_balance_confirmed' => [
                'nullable',
                'boolean',
            ],
        ]);

        $service->verify(
            $statement,
            $request->user(),
            $data['notes'],
            $request->boolean('source_confirmed'),
            $request->boolean('opening_balance_confirmed')
        );

        return back()->with(
            'success',
            'External statement independently verified.'
        );
    }

    public function reject(
        Request $request,
        ExternalStatement $statement,
        ExternalStatementVerificationService $service
    ) {
        $data = $request->validate([
            'reason' => [
                'required',
                'string',
                'min:20',
                'max:3000',
            ],
        ]);

        $service->reject(
            $statement,
            $request->user(),
            $data['reason']
        );

        return back()->with(
            'success',
            'Statement rejected. Evidence has been retained.'
        );
    }


    public function attachOriginal(Request $request, ExternalStatement $statement, FinancialAuditService $audit)
    {
        abort_unless($request->user()->can('finance.statements.import'),403);
        $data=$request->validate(['original_statement'=>['required','file','mimes:pdf,csv,txt','max:20480']]);
        $file=$data['original_statement'];
        $hash=hash_file('sha256',$file->getRealPath());
        abort_unless(is_string($hash),422,'Cannot hash evidence file.');
        $path=null;
        $disk=Storage::disk('financial_evidence');
        try {
            DB::transaction(function() use($request,$statement,$audit,$file,$hash,$disk,&$path) {
                $statement=ExternalStatement::query()->lockForUpdate()->findOrFail($statement->id);
                abort_unless($statement->status===ExternalStatementStatus::PendingVerification
                    && (int)$statement->imported_by===(int)$request->user()->id,403,'Only the importer can attach pending statement evidence.');
                abort_if(ExternalStatementEvidence::query()->where('external_statement_id',$statement->id)
                    ->where('evidence_type','original_provider_statement')->exists(),422,'Original evidence is immutable and already attached.');
                $path=$disk->putFileAs('original-statements/'.$statement->id,$file,Str::uuid().'.'.($file->guessExtension()?:'bin'));
                abort_unless(is_string($path) && hash_equals($hash,(string)hash_file('sha256',$disk->path($path))),422,'Stored evidence hash mismatch.');
                $evidence=new ExternalStatementEvidence();
                $evidence->forceFill(['external_statement_id'=>$statement->id,'evidence_type'=>'original_provider_statement',
                    'storage_disk'=>'financial_evidence','storage_path'=>$path,'sha256_hash'=>$hash,
                    'mime_type'=>$file->getMimeType(),'file_size'=>$file->getSize(),'uploaded_by'=>$request->user()->id,
                    'created_at'=>now()])->save();
                $audit->record($request->user(),'external_statement.original_attached','external_statement',(int)$statement->id,
                    ['evidence_id'=>$evidence->id,'sha256'=>$hash]);
            },1);
        } catch (\Throwable $e) {
            if (is_string($path) && !ExternalStatementEvidence::query()->where('storage_path',$path)->exists()) $disk->delete($path);
            throw $e;
        }
        return back()->with('success','Original statement evidence attached.');
    }

    public function downloadOriginal(Request $request, ExternalStatement $statement, FinancialAuditService $audit)
    {
        abort_unless($request->user()->can('finance.statements.download') || $request->user()->can('finance.statements.verify'),403);
        $evidence=ExternalStatementEvidence::query()->where('external_statement_id',$statement->id)
            ->where('evidence_type','original_provider_statement')->limit(2)->get();
        abort_unless($evidence->count()===1,404);
        $evidence=$evidence->first();
        abort_unless($evidence->storage_disk==='financial_evidence',404);
        $disk=Storage::disk('financial_evidence');
        abort_unless($disk->exists($evidence->storage_path),404);
        $hash=hash_file('sha256',$disk->path($evidence->storage_path));
        abort_unless(is_string($hash) && hash_equals($evidence->sha256_hash,$hash),409,'Original statement evidence hash mismatch.');
        $audit->record($request->user(),'external_statement.original_download','external_statement',(int)$statement->id,['evidence_id'=>$evidence->id]);
        $extension=match($evidence->mime_type){'application/pdf'=>'pdf','text/csv'=>'csv',default=>'txt'};
        return $disk->download($evidence->storage_path,'original-statement-'.$statement->id.'.'.$extension,
            ['Content-Type'=>'application/octet-stream','X-Content-Type-Options'=>'nosniff','Cache-Control'=>'private, no-store']);
    }

    public function download(
        ExternalStatement $statement,
        FinancialAuditService $audit
    ) {
        abort_unless(
            $statement->source_disk === 'financial_statements',
            404
        );

        $disk = Storage::disk('financial_statements');

        abort_unless(
            $disk->exists($statement->source_path),
            404
        );

        $hash = hash_file(
            'sha256',
            $disk->path($statement->source_path)
        );

        abort_unless(
            is_string($hash)
            && hash_equals($statement->source_hash, $hash),
            409,
            'Statement source integrity check failed.'
        );

        $audit->record(
            actor: request()->user(),
            action: 'external_statement.download_authorized',
            subjectType: 'external_statement',
            subjectId: $statement->id,
            metadata: [
                'statement_reference' => $statement->statement_reference,
                'source_hash' => $statement->source_hash,
            ]
        );

        return $disk->download(
            $statement->source_path,
            $statement->statement_reference . '.csv',
            [
                'Content-Type' => 'application/octet-stream',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ]
        );
    }

}
