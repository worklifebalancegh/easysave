<?php

namespace App\Http\Controllers\Admin\Finance;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\FinancialAuditEvent;

class FinancialAuditController extends Controller
{
    //
    public function index(Request $request)
    {
        $data = $request->validate([
            'action' => ['nullable', 'string', 'max:100'],

            'actor_id' => [
                'nullable',
                'exists:users,id',
            ],

            'subject_type' => [
                'nullable',
                'string',
                'max:100',
            ],

            'subject_id' => [
                'nullable',
                'integer',
                'min:1',
            ],
        ]);

        $events = FinancialAuditEvent::query()
            ->with('actor');

        foreach ([
            'action',
            'actor_id',
            'subject_type',
            'subject_id',
        ] as $field) {

            if (isset($data[$field])) {
                $events->where($field, $data[$field]);
            }
        }

        $events = $events
            ->latest('id')
            ->paginate(50)
            ->withQueryString();

        return view(
            'admin.finance.external.audit.index',
            compact('events')
        );
    }
    
}
