<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table(
            'savings_payout_requests',
            function (Blueprint $table) {

                $table->foreignId('assigned_to')
                    ->nullable()
                    ->constrained('users')
                    ->restrictOnDelete();

                $table->timestamp('assigned_at')
                    ->nullable();

                $table->foreignId('reviewed_by')
                    ->nullable()
                    ->constrained('users')
                    ->restrictOnDelete();

                $table->timestamp('reviewed_at')
                    ->nullable();

                $table->foreignId('authorized_by')
                    ->nullable()
                    ->constrained('users')
                    ->restrictOnDelete();

                $table->timestamp('admin_authorized_at')
                    ->nullable();

                $table->foreignId('rejected_by')
                    ->nullable()
                    ->constrained('users')
                    ->restrictOnDelete();

                $table->timestamp('rejected_at')
                    ->nullable();

                $table->string('rejection_reason', 1000)
                    ->nullable();

                $table->string('exception_code', 80)
                    ->nullable();

                $table->unsignedInteger('review_round')
                    ->default(0);

                $table->index([
                    'assigned_to',
                    'status',
                ], 'spr_assigned_status_index');
            }
        );
    }

    public function down(): void
    {
        Schema::table(
            'savings_payout_requests',
            function (Blueprint $table) {

                $table->dropIndex(
                    'spr_assigned_status_index'
                );

                foreach ([
                    'assigned_to',
                    'reviewed_by',
                    'authorized_by',
                    'rejected_by',
                ] as $column) {

                    $table->dropConstrainedForeignId(
                        $column
                    );
                }

                $table->dropColumn([
                    'assigned_at',
                    'reviewed_at',
                    'admin_authorized_at',
                    'rejected_at',
                    'rejection_reason',
                    'exception_code',
                    'review_round',
                ]);
            }
        );
    }
};
