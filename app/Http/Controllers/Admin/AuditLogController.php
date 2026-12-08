<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use Illuminate\Http\Request;
use Illuminate\View\View;


class AuditLogController extends Controller
{
    //
    public function index(Request $request): View
    {
        $logs = AdminAuditLog::query()
            ->with([
                'actor:id,name,email',
                'subjectUser:id,name,email',
            ])
            ->latest()
            ->paginate(25);

        return view('admin.audit-logs.index', compact('logs'));
    }
    
}
