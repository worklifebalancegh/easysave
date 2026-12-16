<?php

namespace App\Http\Controllers\Admin;

use App\Enums\SupportTicketStatus;
use App\Http\Controllers\Controller;
use App\Models\SupportAttachment;
use App\Models\SupportTicket;
use App\Models\User;
use App\Notifications\SupportTicketUpdated;
use App\Services\Support\SupportTicketService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class SupportTicketController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'status' => [
                'nullable',
                Rule::enum(SupportTicketStatus::class),
            ],

            'priority' => [
                'nullable',
                Rule::in(array_keys(
                    config('support.priorities')
                )),
            ],

            'category' => [
                'nullable',
                Rule::in(array_keys(
                    config('support.categories')
                )),
            ],

            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $summary = SupportTicket::query()
            ->selectRaw('status, COUNT(*) AS total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $tickets = SupportTicket::query()
            ->with([
                'customer:id,name',
                'assignedOfficer:id,name',
            ])
            ->when(
                $filters['status'] ?? null,
                fn ($query, $value) =>
                    $query->where('status', $value)
            )
            ->when(
                $filters['priority'] ?? null,
                fn ($query, $value) =>
                    $query->where('priority', $value)
            )
            ->when(
                $filters['category'] ?? null,
                fn ($query, $value) =>
                    $query->where('category', $value)
            )
            ->when(
                $filters['search'] ?? null,
                function ($query, $value) {

                    $query->where(function ($query) use ($value) {

                        $query->where(
                            'ticket_number',
                            'like',
                            '%' . $value . '%'
                        )->orWhere(
                            'subject',
                            'like',
                            '%' . $value . '%'
                        );
                    });
                }
            )
            ->orderByRaw("
                CASE WHEN status IN ('resolved', 'closed')
                    THEN 1 ELSE 0 END
            ")
            ->orderByRaw("
                CASE priority
                    WHEN 'urgent' THEN 1
                    WHEN 'high' THEN 2
                    WHEN 'normal' THEN 3
                    ELSE 4
                END
            ")
            ->latest('last_message_at')
            ->paginate(25)
            ->withQueryString();

        return view(
            'admin.support.index',
            compact('tickets', 'summary')
        );
    }

    public function show(
        Request $request,
        SupportTicket $ticket
    ) {

        $ticket->load([
            'customer:id,name,email',
            'assignedOfficer:id,name',
        ]);

        $messages = $ticket->messages()
            ->with('attachments')
            ->orderBy('id')
            ->paginate(30);

        $officers = collect();

        if ($request->user()->can('support.tickets.assign')) {

            $officers = User::permission('support.tickets.reply')
                ->where('is_active', true)
                ->whereDoesntHave('roles', function ($query) {
                    $query->where('name', 'customer');
                })
                ->orderBy('name')
                ->get(['id', 'name']);
        }

        return response()
            ->view(
                'admin.support.show',
                compact('ticket', 'messages', 'officers')
            )
            ->header('Cache-Control', 'private, no-store');
    }

    public function reply(
        Request $request,
        SupportTicket $ticket,
        SupportTicketService $service
    ) {

        $validated = $request->validate([
            'message' => [
                'required',
                'string',
                'max:5000',
            ],

            'status' => [
                'nullable',
                Rule::in([
                    'in_progress',
                    'awaiting_customer',
                    'resolved',
                ]),
            ],

            'attachments' => ['nullable', 'array', 'max:3'],

            'attachments.*' => [
                'required',
                'file',
                'image',
                'mimes:jpg,jpeg,png',
                'max:5120',
                'dimensions:max_width=6000,max_height=6000',
            ],
        ]);

        $updated = $service->reply(
            $ticket,
            $request->user(),
            $validated['message'],
            $request->file('attachments', []),
            true,
            isset($validated['status'])
                ? SupportTicketStatus::from($validated['status'])
                : null
        );

        try {

            $updated->customer->notify(
                new SupportTicketUpdated($updated)
            );

        } catch (\Throwable $exception) {

            // A notification failure must not undo
            // an already committed support response.

            report($exception);
        }

        return redirect()
            ->route('admin.support.show', [
                'ticket' => $updated,
                'page' => max(
                    1,
                    (int) ceil($updated->messages()->count() / 30)
                ),
            ])
            ->with('success', 'Support response sent.');
    }

    public function assign(
        Request $request,
        SupportTicket $ticket
    ) {

        $validated = $request->validate([
            'assigned_to' => [
                'required',
                'integer',
                'exists:users,id',
            ],
        ]);

        DB::transaction(function () use ($ticket, $validated) {

            $locked = SupportTicket::query()
                ->lockForUpdate()
                ->findOrFail($ticket->id);

            abort_unless(
                $locked->status->canReply(),
                422,
                'Closed tickets cannot be reassigned.'
            );

            $officer = User::query()
                ->findOrFail($validated['assigned_to']);

            abort_unless(
                $officer->is_active
                && !$officer->hasRole('customer')
                && $officer->can('support.tickets.view')
                && $officer->can('support.tickets.reply'),
                422,
                'Select an eligible support officer.'
            );

            $locked->forceFill([
                'assigned_to' => $officer->id,
            ])->save();

        }, 3);

        return back()->with('success', 'Ticket assigned.');
    }

    public function prioritize(
        Request $request,
        SupportTicket $ticket
    ) {

        $validated = $request->validate([
            'priority' => [
                'required',
                Rule::in(array_keys(
                    config('support.priorities')
                )),
            ],
        ]);

        DB::transaction(function () use ($ticket, $validated) {

            $locked = SupportTicket::query()
                ->lockForUpdate()
                ->findOrFail($ticket->id);

            abort_unless(
                $locked->status->canReply(),
                422
            );

            $locked->forceFill([
                'priority' => $validated['priority'],
            ])->save();

        }, 3);

        return back()->with('success', 'Priority updated.');
    }

    public function download(
        SupportTicket $ticket,
        SupportAttachment $attachment
    ) {

        abort_unless(
            $attachment->message()
                ->where('support_ticket_id', $ticket->id)
                ->exists(),
            404
        );

        $disk = Storage::disk($attachment->storage_disk);

        abort_unless(
            $disk->exists($attachment->storage_path),
            404
        );

        $extension = $attachment->mime_type === 'image/png'
            ? 'png'
            : 'jpg';

        return $disk->download(
            $attachment->storage_path,
            'support-attachment-' . $attachment->id . '.' . $extension,
            [
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
                'Content-Type' => 'application/octet-stream',
            ]
        );
    }
}
