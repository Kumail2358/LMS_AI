<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

abstract class Controller
{
    /** File types accepted for uploads that are served back from the public disk. */
    protected const UPLOAD_MIMES = 'mimes:pdf,doc,docx,ppt,pptx,xls,xlsx,txt,jpg,jpeg,png,zip';

    /** Abort unless the record belongs to the signed-in user's institution. */
    protected function ensureSameInstitution(?int $institutionId): void
    {
        abort_unless($institutionId !== null && $institutionId === Auth::user()->institution_id, 403);
    }

    /** An "exists" rule that only accepts rows from the signed-in user's institution. */
    protected function existsInInstitution(string $table): Exists
    {
        return Rule::exists($table, 'id')->where('institution_id', Auth::user()->institution_id);
    }
}
