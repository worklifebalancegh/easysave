<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(
            'payout_disbursements',
            function (Blueprint $table) {

                $table->id();

                $table->string('reference', 60)
                    ->unique();

                $table->foreignId('savings_payout_request_id')
                    ->constrained('savings_payout_requests')
                    ->restrictOnDelete();

                $table->foreignId('source_account_id')
                    ->constrained('external_financial_accounts')
                    ->restrictOnDelete();

                $table->foreignId('source_ledger_account_id')
                    ->constrained('ledger_accounts')
                    ->restrictOnDelete();

                /*
                 * Historical financial account snapshots.
                 */

                $table->longText('source_account_snapshot');

                $table->longText('destination_account_snapshot');

                /*
                 * Financial details.
                 */

                $table->string('currency', 3)
                    ->default('GHS');

                $table->decimal('amount', 15, 2);

                $table->string('method', 30);

                $table->string('status', 30)
                    ->default('prepared');

                /*
                 * Prevent simultaneous active instructions.
                 */

                $table->unsignedTinyInteger('active_slot')
                    ->nullable()
                    ->default(1);

                /*
                 * External transfer information.
                 */

                $table->string('external_reference', 191)
                    ->nullable();

                $table->string('evidence_path')
                    ->nullable();

                $table->string('evidence_sha256', 64)
                    ->nullable();

                $table->timestamp('transferred_at')
                    ->nullable();

                /*
                 * Instruction creation.
                 */

                $table->foreignId('prepared_by')
                    ->constrained('users')
                    ->restrictOnDelete();

                $table->timestamp('prepared_at')->nullable();

                /*
                 * Transfer recording.
                 */

                $table->foreignId('recorded_by')
                    ->nullable()
                    ->constrained('users')
                    ->restrictOnDelete();

                $table->timestamp('recorded_at')
                    ->nullable();

                /*
                 * Independent verification.
                 */

                $table->foreignId('verified_by')
                    ->nullable()
                    ->constrained('users')
                    ->restrictOnDelete();

                $table->timestamp('verified_at')
                    ->nullable();

                $table->text('verification_notes')
                    ->nullable();

                /*
                 * Exception management.
                 */

                $table->string('exception_code', 80)
                    ->nullable();

                $table->text('exception_reason')
                    ->nullable();

                $table->timestamp('settled_at')
                    ->nullable();

                $table->timestamps();

                /*
                 * Only one active disbursement per payout.
                 */

                $table->unique(
                    [
                        'savings_payout_request_id',
                        'active_slot',
                    ],
                    'pd_request_active_unique'
                );

                /*
                 * Prevent reuse of outgoing transfer evidence.
                 */

                $table->unique(
                    [
                        'source_account_id',
                        'external_reference',
                    ],
                    'pd_source_reference_unique'
                );

                $table->index(
                    ['status', 'prepared_at'],
                    'pd_status_date_index'
                );

            }
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('payout_disbursements');
    }
};
