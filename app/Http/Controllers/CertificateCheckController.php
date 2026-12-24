<?php

namespace App\Http\Controllers;

use App\Models\Certificate;

/** The public page behind the QR code on a printed certificate. */
class CertificateCheckController extends Controller
{
    public function __invoke(string $token)
    {
        $certificate = Certificate::with('institution')->where('token', $token)->first();

        return response()->view('certificates.check', compact('certificate'), $certificate ? 200 : 404)
            ->withHeaders(['X-Robots-Tag' => 'noindex', 'Referrer-Policy' => 'no-referrer', 'Cache-Control' => 'no-store, private']);
    }
}
