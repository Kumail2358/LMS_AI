<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Models\Event;
use App\Models\Message;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class CommunicationController extends Controller
{
    // ── Announcements ──────────────────────────────────────────────────────────

    public function announcements(Request $request)
    {
        $user = Auth::user();

        $query = Announcement::where('institution_id', $user->institution_id)
            ->published()
            ->forAudience($user->role?->slug)
            ->with('creator')
            ->latest('published_at');

        if ($category = $request->query('category')) {
            $query->where('category', $category);
        }
        if (($priority = $request->query('priority')) && $priority !== 'all') {
            $query->where('priority', $priority);
        }

        $announcements = $query->paginate(15);
        $categories = Announcement::where('institution_id', $user->institution_id)
            ->distinct()->pluck('category')->filter();

        return view('communications.announcements', compact('announcements', 'categories'));
    }

    public function showAnnouncement(Announcement $announcement)
    {
        $this->ensureSameInstitution($announcement->institution_id);
        abort_unless($announcement->isVisibleTo(Auth::user()), 403);
        return view('communications.announcement-detail', compact('announcement'));
    }

    public function createAnnouncement()
    {
        if(!Auth::user()->isAdmin() && !Auth::user()->isTeacher()) {
            abort(403);
        }
        return view('communications.announcement-form');
    }

    public function storeAnnouncement(Request $request)
    {
        if(!Auth::user()->isAdmin() && !Auth::user()->isTeacher()) {
            abort(403);
        }

        $data = $request->validate([
            'title'        => 'required|string|max:255',
            'body'         => 'required|string',
            'audience'     => 'required|in:all,students,teachers,parents,staff',
            'priority'     => 'required|in:low,normal,high,urgent',
            'category'     => 'nullable|string|max:50',
            'published_at' => 'nullable|date',
            'expires_at'   => 'nullable|date|after:published_at',
            'send_email'   => 'boolean',
            'send_push'    => 'boolean',
            'attachment'   => ['nullable', 'file', 'max:5120', self::UPLOAD_MIMES],
        ]);

        $data['institution_id'] = Auth::user()->institution_id;
        $data['created_by']     = Auth::id();
        $data['published_at']   = $data['published_at'] ?? now();

        if ($request->hasFile('attachment')) {
            $data['attachment'] = $request->file('attachment')->store('announcements', 'public');
        }

        Announcement::create($data);

        return redirect()->route('communications.announcements')->with('success', 'Announcement published successfully.');
    }

    public function editAnnouncement(Announcement $announcement)
    {
        $this->ensureCanManage($announcement);
        return view('communications.announcement-form', compact('announcement'));
    }

    public function updateAnnouncement(Request $request, Announcement $announcement)
    {
        $this->ensureCanManage($announcement);

        $data = $request->validate([
            'title'      => 'required|string|max:255',
            'body'       => 'required|string',
            'audience'   => 'required|in:all,students,teachers,parents,staff',
            'priority'   => 'required|in:low,normal,high,urgent',
            'category'   => 'nullable|string|max:50',
            'published_at' => 'nullable|date',
            'expires_at' => 'nullable|date',
            'attachment' => ['nullable', 'file', 'max:5120', self::UPLOAD_MIMES],
        ]);

        // Clearing the date keeps the original one instead of hiding the announcement.
        $data['published_at'] = $data['published_at'] ?? $announcement->published_at;

        if ($request->hasFile('attachment')) {
            $data['attachment'] = $request->file('attachment')->store('announcements', 'public');
        }

        $announcement->update($data);

        return redirect()->route('communications.announcements')->with('success', 'Announcement updated.');
    }

    public function deleteAnnouncement(Announcement $announcement)
    {
        $this->ensureCanManage($announcement);
        $announcement->delete();
        return redirect()->route('communications.announcements')->with('success', 'Announcement deleted.');
    }

    /** Admins manage every announcement in their school; teachers manage their own. */
    private function ensureCanManage(Announcement $announcement): void
    {
        $this->ensureSameInstitution($announcement->institution_id);
        abort_unless($announcement->isManageableBy(Auth::user()), 403);
    }

    // ── Messages ───────────────────────────────────────────────────────────────

    public function inbox()
    {
        $messages = Message::where('receiver_id', Auth::id())->orWhere('sender_id', Auth::id())
            ->whereNull('parent_message_id')
            ->with('sender')
            ->latest()
            ->paginate(20);

        $unreadCount = Message::where('receiver_id', Auth::id())
            ->where('is_read', false)
            ->count();

        return view('communications.inbox', compact('messages', 'unreadCount'));
    }

    public function compose()
    {
        $users = User::where('institution_id', Auth::user()->institution_id)
            ->where('id', '!=', Auth::id())
            ->where('is_active', true)
            ->get(['id','name','email']);

        return view('communications.compose', compact('users'));
    }

    public function sendMessage(Request $request)
    {
        $data = $request->validate([
            'receiver_id'      => ['required', $this->existsInInstitution('users')],
            'subject'          => 'nullable|string|max:255',
            'body'             => 'required|string',
            'attachment'       => ['nullable', 'file', 'max:5120', self::UPLOAD_MIMES],
            // Replies may only join a conversation the sender is part of.
            'parent_message_id'=> ['nullable', Rule::exists('messages', 'id')->where(
                fn($q) => $q->where(fn($q) => $q->where('sender_id', Auth::id())->orWhere('receiver_id', Auth::id()))
            )],
        ]);

        $data['sender_id'] = Auth::id();

        if ($request->hasFile('attachment')) {
            $data['attachment'] = $request->file('attachment')->store('messages', 'public');
        }

        $newMessage = Message::create($data);

        // If this is a reply, return to the thread (parent message); otherwise go to inbox.
        if (!empty($data['parent_message_id'])) {

            return redirect()->route('communications.inbox.show', Message::find($data['parent_message_id']))
                ->with('success', 'Reply sent.');
        }

        return redirect()->route('communications.inbox')->with('success', 'Message sent.');
    }

    public function showMessage(Message $message)
    {
        abort_unless(
            $message->sender_id === Auth::id() || $message->receiver_id === Auth::id(),
            403
        );

        if ($message->receiver_id === Auth::id() && !$message->is_read) {
            $message->update(['is_read' => true, 'read_at' => now()]);
        }

        $thread = Message::where(function ($q) use ($message) {
            $parentId = $message->parent_message_id ?? $message->id;
            $q->where('id', $parentId)->orWhere('parent_message_id', $parentId);
        })->with('sender')->orderBy('created_at')->get();

        $users = User::where('institution_id', Auth::user()->institution_id)
            ->where('id', '!=', Auth::id())
            ->get(['id','name','email']);

        return view('communications.message', compact('message', 'thread', 'users'));
    }

    // ── Notifications ──────────────────────────────────────────────────────────

    public function notifications()
    {
        $notifications = Notification::where('user_id', Auth::id())
            ->latest()
            ->paginate(20);

        Notification::where('user_id', Auth::id())
            ->where('is_read', false)
            ->update(['is_read' => true, 'read_at' => now()]);

        return view('communications.notifications', compact('notifications'));
    }

    // ── Events ─────────────────────────────────────────────────────────────────

    public function calendar()
    {
        $user   = Auth::user();
        $audiences = Announcement::audiencesFor($user->role?->slug);

        $upcomingEvents = Event::where('institution_id', $user->institution_id);
        if(!$user->isAdmin()) {
            $upcomingEvents = $upcomingEvents->whereIn('audience', $audiences);
        }
        $upcomingEvents = $upcomingEvents->where('starts_at', '>=', now()->startOfMonth())
            ->where('starts_at', '<=', now()->endOfMonth()->addMonths(2))
            ->orderBy('starts_at')
            ->get();

        $pastEvents = Event::where('institution_id', $user->institution_id);
        if(!$user->isAdmin()) {
            $pastEvents = $pastEvents->whereIn('audience', $audiences);
        }
        $pastEvents = $pastEvents->where('starts_at', '<', now()->startOfMonth())
            ->orderBy('starts_at', 'desc')
            ->get();

        return view('communications.calendar', compact('upcomingEvents', 'pastEvents'));
    }

    public function storeEvent(Request $request)
    {
        if(!Auth::user()->isAdmin() && !Auth::user()->isTeacher()) {
            abort(403);
        }

        $data = $request->validate([
            'title'       => 'required|string|max:255',
            'description' => 'nullable|string',
            'location'    => 'nullable|string|max:255',
            'starts_at'   => 'required|date',
            'ends_at'     => 'required|date|after:starts_at',
            'audience'    => 'required|in:all,students,teachers,parents',
            'is_holiday'  => 'boolean',
            'color'       => 'nullable|string|max:20',
        ]);

        $data['institution_id'] = Auth::user()->institution_id;
        $data['created_by']     = Auth::id();

        Event::create($data);

        return redirect()->route('communications.calendar')->with('success', 'Event created.');
    }
}
