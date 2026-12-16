
<div class="space-y-5">

    @foreach($messages as $message)

        @php
            $own = (int) $message->sender_id === (int) auth()->id();
        @endphp

        <div class="flex {{ $own ? 'justify-end' : 'justify-start' }}">

            <div class="max-w-[90%] rounded-2xl p-4
                        {{ $own
                            ? 'bg-emerald-700 text-white'
                            : 'bg-slate-100 text-slate-800' }}">

                <p class="mb-2 text-xs font-semibold">

                    {{ $own
                        ? 'You'
                        : ($message->sender_type === 'staff'
                            ? 'EasySaveGH Support'
                            : 'Customer') }}

                </p>

                <p class="whitespace-pre-wrap break-words text-sm leading-6">{{ $message->message }}</p>

                @foreach($message->attachments as $attachment)

                    <a href="{{ route(
                        $attachmentRoute,
                        [$ticket, $attachment]
                    ) }}"
                       class="mt-3 block rounded-lg border
                              border-current p-2 text-xs">

                        Download attachment #{{ $attachment->id }}

                    </a>

                @endforeach

                <p class="mt-3 text-xs opacity-75">

                    {{ $message->created_at
                        ->timezone('Africa/Accra')
                        ->format('d M Y, H:i') }}

                </p>

            </div>

        </div>

    @endforeach

    {{ $messages->links() }}

</div>
