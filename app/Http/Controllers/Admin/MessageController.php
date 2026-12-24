<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GradeLevel;
use App\Models\Invoice;
use App\Models\MessageDelivery;
use App\Models\Student;
use App\Services\Messenger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Messages from the office to parents, how alerts go out, and the delivery log. */
class MessageController extends Controller
{
    private const AUDIENCES = ['all' => 'All parents', 'overdue' => 'Parents with overdue fees'];

    public function __construct(private readonly Messenger $messenger)
    {
    }

    public function index(Request $request)
    {
        $user = Auth::user();

        return view('messages.index', [
            'audiences'   => self::AUDIENCES,
            'campuses'    => $this->campuses(),
            'gradeLevels' => GradeLevel::where('institution_id', $user->institution_id)->orderBy('order')->get(),
            'channels'    => array_map(fn ($channel) => $channel->label(), $this->messenger->channels()),
            'alerts'      => $user->institution->alert_channels ?? [],
            'deliveries'  => MessageDelivery::forStaff($user)
                ->when(isset(MessageDelivery::STATUSES[$request->query('status')]), fn ($q) => $q->where('status', $request->query('status')))
                ->with('user')->latest('id')->paginate(25)->withQueryString(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'form_id'        => 'required|uuid',
            'audience'       => ['required', Rule::in(array_keys(self::AUDIENCES))],
            'campus_id'      => ['nullable', Rule::in($this->campuses()->modelKeys())],
            'grade_level_id' => ['nullable', $this->existsInInstitution('grade_levels')],
            'title'          => 'required|string|max:150',
            'body'           => 'required|string|max:1000',
            'channels'       => 'nullable|array',
            'channels.*'     => Rule::in(array_keys($this->messenger->channels())),
        ]);

        $students = Student::forStaff(Auth::user())->where('status', 'active')
            ->when($data['campus_id'] ?? null, fn ($q, $id) => $q->where('campus_id', $id))
            ->when($data['grade_level_id'] ?? null, fn ($q, $id) => $q->where('grade_level_id', $id))
            ->when($data['audience'] === 'overdue', fn ($q) => $q->whereHas('invoices', fn ($q) => $q->overdue()))
            ->whereHas('guardians')
            ->with(['user', 'gradeLevel', 'guardians.user'])->get();

        if ($students->isEmpty()) {
            return back()->withInput()->withErrors(['audience' => 'No parents match this choice.']);
        }

        $school = Auth::user()->institution;
        $due    = Invoice::whereIn('student_id', $students->modelKeys())->overdue()->withPaid()->get()
            ->groupBy('student_id')->map(fn ($invoices) => $invoices->sum(fn (Invoice $invoice) => $invoice->amountDue()));

        // Pressing Send twice sends once.
        if (!Cache::add("office-message:{$data['form_id']}", true, now()->addDay())) {
            return redirect()->route('admin.messages')->with('success', 'This message was already sent.');
        }

        DB::transaction(fn () => $this->messenger->send($school, 'message', $students->map(fn (Student $student) => [
            'student' => $student,
            'users'   => $student->guardians->pluck('user'),
            'title'   => $data['title'],
            'body'    => strtr($data['body'], [
                '{student}' => $student->user->name,
                '{class}'   => $student->gradeLevel?->name ?? '',
                '{due}'     => $school->formatMoney($due[$student->id] ?? 0),
            ]),
        ]), $data['channels'] ?? []));

        return redirect()->route('admin.messages')->with('success', "Message sent to the parents of {$students->count()} student(s).");
    }

    public function updateAlerts(Request $request)
    {
        $data = $request->validate([
            'alerts'     => ['nullable', 'array:' . implode(',', array_keys(Messenger::ALERTS))],
            'alerts.*'   => 'array',
            'alerts.*.*' => Rule::in(array_keys($this->messenger->channels())),
        ]);
        Auth::user()->institution->update(['alert_channels' => $data['alerts'] ?? []]);

        return back()->with('success', 'Alert settings saved.');
    }

    public function retry(MessageDelivery $delivery)
    {
        abort_unless($delivery->isInScopeOf(Auth::user()), 403);

        $again = MessageDelivery::whereKey($delivery->id)->where('status', 'failed')->update(['status' => 'queued', 'attempts' => 0, 'send_after' => null]);

        return back()->with($again ? 'success' : 'error', $again ? 'The message will be sent again within a minute or two.' : 'Only a failed message can be sent again.');
    }
}
