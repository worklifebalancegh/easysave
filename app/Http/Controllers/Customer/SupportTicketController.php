<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\SavingsChallenge;
use App\Models\SupportAttachment;
use App\Models\SupportTicket;
use App\Services\Support\SupportTicketService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class SupportTicketController extends Controller
{
    //
    public function index(Request $request)
    {
        $filters = $request->validate([
            'status' => [
                'nullable',
                Rule::in([
                    'open',
                    'in_progress',
                    'awaiting_customer',
                    'resolved',
                    'closed',
                ]),
            ],
        ]);

        $tickets = $request->user()
            ->supportTickets()
            ->when(
                $filters['status'] ?? null,
                fn ($query, $status) =>
                    $query->where('status', $status)
            )
            ->latest('last_message_at')
            ->paginate(15)
            ->withQueryString();

        return view(
            'customer.support.index',
            compact('tickets')
        );
    }

    public function create(Request $request)
    {
        $user = $request->user();

        $challenge = null;
        $payment = null;

        if ($request->filled('payment_id')) {

            $payment = Payment::query()
                ->where('user_id', $user->id)
                ->findOrFail($request->input('payment_id'));

            $challenge = SavingsChallenge::query()
                ->where('user_id', $user->id)
                ->findOrFail($payment->savings_challenge_id);

        } elseif ($request->filled('savings_challenge_id')) {

            $challenge = SavingsChallenge::query()
                ->where('user_id', $user->id)
                ->findOrFail(
                    $request->input('savings_challenge_id')
                );
        }

        return view(
            'customer.support.create',
            compact('challenge', 'payment')
        );
    }

    public function store(
        Request $request,
        SupportTicketService $service
    ) {

        $validated = $request->validate([
            'category' => [
                'required',
                Rule::in(array_keys(
                    config('support.categories')
                )),
            ],

            'subject' => [
                'required',
                'string',
                'min:5',
                'max:180',
            ],

            'message' => [
                'required',
                'string',
                'min:10',
                'max:5000',
            ],

            'payment_id' => [
                'nullable',
                'integer',
                'min:1',
            ],

            'savings_challenge_id' => [
                'nullable',
                'integer',
                'min:1',
            ],

            'attachments' => [
                'nullable',
                'array',
                'max:3',
            ],

            'attachments.*' => [
                'required',
                'file',
                'image',
                'mimes:jpg,jpeg,png',
                'max:5120',
                'dimensions:max_width=6000,max_height=6000',
            ],

            'user_id' => ['prohibited'],
            'assigned_to' => ['prohibited'],
            'priority' => ['prohibited'],
            'status' => ['prohibited'],
        ]);

        $ticket = $service->create(
            $request->user(),
            $validated,
            $request->file('attachments', [])
        );

        return redirect()
            ->route('customer.support.show', $ticket)
            ->with(
                'success',
                'Your support request has been submitted.'
            );
    }

    public function show(
        Request $request,
        SupportTicket $ticket
    ) {

        $this->authorizeOwner($request, $ticket);

        $messages = $ticket->messages()
            ->with('attachments')
            ->orderBy('id')
            ->paginate(30);

        return response()
            ->view(
                'customer.support.show',
                compact('ticket', 'messages')
            )
            ->header('Cache-Control', 'private, no-store');
    }

    public function reply(
        Request $request,
        SupportTicket $ticket,
        SupportTicketService $service
    ) {

        $this->authorizeOwner($request, $ticket);

        $validated = $request->validate([
            'message' => [
                'required',
                'string',
                'max:5000',
            ],

            'attachments' => [
                'nullable',
                'array',
                'max:3',
            ],

            'attachments.*' => [
                'required',
                'file',
                'image',
                'mimes:jpg,jpeg,png',
                'max:5120',
                'dimensions:max_width=6000,max_height=6000',
            ],
        ]);

        $service->reply(
            $ticket,
            $request->user(),
            $validated['message'],
            $request->file('attachments', [])
        );

        return redirect()
            ->route('customer.support.show', [
                'ticket' => $ticket,
                'page' => $ticket->messages()->paginate(30)->lastPage(),
            ])
            ->with('success', 'Your reply has been sent.');
    }

    public function close(
        Request $request,
        SupportTicket $ticket,
        SupportTicketService $service
    ) {

        $this->authorizeOwner($request, $ticket);

        $service->close($ticket, $request->user());

        return back()->with(
            'success',
            'Your support ticket has been closed.'
        );
    }

    public function download(
        Request $request,
        SupportTicket $ticket,
        SupportAttachment $attachment
    ) {

        $this->authorizeOwner($request, $ticket);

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

    private function authorizeOwner(
        Request $request,
        SupportTicket $ticket
    ): void {

        abort_unless(
            (int) $ticket->user_id
                === (int) $request->user()->id,
            404
        );
    }
    
}
