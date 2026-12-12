<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CashierReport;
use App\Models\Consultation;
use App\Support\NotificationPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        $user = Auth::user();
        $status = $request->query('status', 'all');
        $q = trim((string) $request->query('q', ''));

        if (! in_array($status, ['all', 'unread', 'read'], true)) {
            $status = 'all';
        }

        $query = $user->notifications()->orderByDesc('created_at');

        if ($status === 'unread') {
            $query->whereNull('read_at');
        } elseif ($status === 'read') {
            $query->whereNotNull('read_at');
        }

        if ($q !== '') {
            $query->where('data', 'like', '%'.$q.'%');
        }

        $notifications = $query->get();
        $pendingConsultations = Consultation::query()->where('status', 'pending')->count();
        $pendingReports = CashierReport::query()->where('status', 'submitted')->count();

        return view('admin.notifications.index', [
            'notifications' => $notifications,
            'unreadCount' => $user->unreadNotifications()->count(),
            'totalCount' => $user->notifications()->count(),
            'status' => $status,
            'q' => $q,
            'pendingConsultations' => $pendingConsultations,
            'pendingReports' => $pendingReports,
            'categories' => NotificationPresenter::CATEGORIES,
        ]);
    }

    public function show(string $id): View|RedirectResponse
    {
        $user = Auth::user();
        $notification = $user->notifications()->findOrFail($id);

        if ($notification->read_at === null) {
            $notification->markAsRead();
            $notification->refresh();
        }

        $presenter = NotificationPresenter::make($notification);

        // Annonces / Autres → rediriger vers l’origine (ex. message contact)
        if ($presenter->isOriginRedirectCategory() && ($origin = $presenter->actionUrl())) {
            return redirect()->to($origin);
        }

        return view('admin.notifications.show', [
            'notification' => $notification,
            'presenter' => $presenter,
            'unreadCount' => $user->unreadNotifications()->count(),
        ]);
    }

    public function markAllRead(Request $request): RedirectResponse|JsonResponse
    {
        Auth::user()->unreadNotifications->markAsRead();

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['success' => true]);
        }

        // Pas de flash success : ConvertFlashToNotification créerait une nouvelle notif non lue.
        return back();
    }

    public function markAsRead(Request $request, string $id): RedirectResponse|JsonResponse
    {
        $notification = Auth::user()->notifications()->findOrFail($id);
        $notification->markAsRead();

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['success' => true]);
        }

        return back();
    }

    public function destroy(string $id): RedirectResponse|JsonResponse
    {
        $notification = Auth::user()->notifications()->findOrFail($id);
        $notification->delete();

        if (request()->expectsJson() || request()->ajax()) {
            return response()->json(['success' => true]);
        }

        return redirect()
            ->route('admin.notifications.index')
            ->with('success', 'Notification supprimée.');
    }

    public function destroySelected(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['required', 'string', 'max:64'],
        ]);

        $deleted = Auth::user()->notifications()
            ->whereIn('id', $validated['ids'])
            ->delete();

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['success' => true, 'deleted' => $deleted]);
        }

        return redirect()
            ->route('admin.notifications.index')
            ->with('success', $deleted <= 1
                ? 'Notification supprimée.'
                : $deleted.' notifications supprimées.');
    }

    public function destroyAll(): RedirectResponse
    {
        Auth::user()->notifications()->delete();

        return redirect()
            ->route('admin.notifications.index')
            ->with('success', 'Toutes les notifications ont été supprimées.');
    }
}
