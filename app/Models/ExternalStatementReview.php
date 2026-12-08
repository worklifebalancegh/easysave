<?php

namespace App\Models;

use App\Models\Concerns\PreventsFinancialMutation;
use Illuminate\Database\Eloquent\Model;

class ExternalStatementReview extends Model
{
    //
    use PreventsFinancialMutation;

    public $timestamps = false;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'validation_results' => 'array',
            'created_at' => 'datetime',
        ];
    }
    
}
