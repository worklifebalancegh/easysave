<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\KycDocument;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class KycDocumentController extends Controller
{
    //
    public function show(
        KycDocument $document
    ): BinaryFileResponse {
        $this->authorizeDocument($document);

        $disk = Storage::disk($document->storage_disk);

        abort_unless(
            $disk->exists($document->storage_path),
            404
        );

        return response()->file(
            $disk->path($document->storage_path),
            [
                'Content-Type' => $document->mime_type,
                'Content-Disposition' => 'inline',
                'Cache-Control' => 'private, no-store, max-age=0',
                'X-Content-Type-Options' => 'nosniff',
                'Content-Security-Policy' => "default-src 'none'; sandbox",
            ]
        );
    }

    private function authorizeDocument(
        KycDocument $document
    ): void {
        abort_unless(
            auth()->user()->can('kyc.documents.view'),
            403
        );

        $document->load('customerProfile.user');

        abort_unless(
            $document->customerProfile->user->hasRole('customer'),
            404
        );
    }

}
