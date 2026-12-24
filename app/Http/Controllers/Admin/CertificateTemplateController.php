<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CertificateTemplate;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/** Templates are for the whole school, so they are not for someone who sees one campus. */
class CertificateTemplateController extends Controller
{
    public function index()
    {
        abort_if(Auth::user()->campus_id, 403);

        return view('certificates.templates', [
            'templates' => CertificateTemplate::where('institution_id', Auth::user()->institution_id)->orderBy('id')->get(),
        ]);
    }

    public function store(Request $request)
    {
        CertificateTemplate::create($this->validated($request) + ['institution_id' => Auth::user()->institution_id]);

        return back()->with('success', 'Template added.');
    }

    public function update(Request $request, CertificateTemplate $template)
    {
        $this->ensureSameInstitution($template->institution_id);
        $template->update($this->validated($request, $template));

        return back()->with('success', 'Template saved. Certificates already issued keep their wording.');
    }

    public function destroy(CertificateTemplate $template)
    {
        abort_if(Auth::user()->campus_id, 403);
        $this->ensureSameInstitution($template->institution_id);
        $template->delete();

        return back()->with('success', 'Template deleted. Certificates already issued are kept.');
    }

    private function validated(Request $request, ?CertificateTemplate $template = null): array
    {
        abort_if(Auth::user()->campus_id, 403);

        return $request->validateWithBag($template ? "template{$template->id}" : 'newTemplate', [
            'title' => ['required', 'string', 'max:100', Rule::unique('certificate_templates')->where('institution_id', Auth::user()->institution_id)->ignore($template)],
            'body'  => ['required', 'string', 'max:4000', function (string $attribute, mixed $value, Closure $fail) {
                preg_match_all('/\{([^}]*)\}/', (string) $value, $used);
                if ($unknown = array_diff($used[1], array_keys(CertificateTemplate::PLACEHOLDERS))) {
                    $fail('There is no detail called {' . reset($unknown) . '}.');
                }
            }],
        ]);
    }
}
