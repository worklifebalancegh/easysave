<?php

namespace App\Models;

use App\Models\Concerns\PreventsFinancialMutation;
use Illuminate\Database\Eloquent\Model;

class ExternalStatementEvidence extends Model
{
    //
    use PreventsFinancialMutation;

    protected $table = 'external_statement_evidence';

    public $timestamps = false;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
        ];
    }
    
}
