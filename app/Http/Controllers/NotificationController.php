<?php

namespace App\Http\Controllers;

use App\Models\Publication;
use App\Notifications\ActionFeedbackNotification;
use App\Notifications\PublicationPublishedNotification;
use App\Support\NotificationPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        $user = Auth::user();

        if ($user?->hasRole('admin')) {
            return redirect()->route('admin.notifications.index');
        }

        $this->pruneExpiredPublicationNotifications($user);

        $status = $request->query('status', 'all');
        $category = $request->query('category', 'all');
        $q = trim((string) $request->query('q', ''));

        if (! in_array($status, ['all', 'unread', 'read'], true)) {
            $status = 'all';
        }
        if (! array_key_exists($category, NotificationPresenter::CATEGORIES)) {
            $category = 'all';
        }

        $query = $user->notifications()->orderByDesc('created_at');

        if ($status === 'unread') {
            $query->whereNull('read_at');
        } elseif ($status === 'read') {
            $query->whereNotNull('read_at');
        }

        if ($q !== '') {
            $like = '%'.$q.'%';
            $query->where('data', 'like', $like);
        }

        $notifications = $query->get();

        if ($category !== 'all') {
            $notifications = $notifications
                ->filter(function ($notification) use ($category) {
                    return NotificationPresenter::make($notification)->category() === $category;
                })
                ->values();
        }

        $unreadCount = $user->unreadNotifications()->count();
        $totalCount = $user->notifications()->count();

        return view('notifications.index', [
            'notifications' => $notifications,
            'unreadCount' => $unreadCount,
            'totalCount' => $totalCount,
            'status' => $status,
            'category' => $category,
            'q' => $q,
            'categories' => NotificationPresenter::CATEGORIES,
        ]);
    }

    public function show(string $id): View|RedirectResponse
    {
        $user = Auth::user();

        if ($user?->hasRole('admin')) {
            return redirect()->route('admin.notifications.show', $id);
        }

        $notification = $user->notifications()->findOrFail($id);

        if (PublicationPublishedNotification::isExpired($notification)) {
            $notification->delete();
            abort(404);
        }

        if ($notification->read_at === null) {
            $notification->markAsRead();
            $notification->refresh();
        }

        $presenter = NotificationPresenter::make($notification);

        // Annonces / Autres → aller à l’origine (sauf dialogue « lien manquant »)
        if (
            $presenter->isOriginRedirectCategory()
            && ! session()->has('notification_link_missing')
        ) {
            if ($presenter->publicationId() !== null) {
                return $this->openLinked($id);
            }

            if ($origin = $presenter->actionUrl()) {
                return redirect()->to($origin);
            }
        }

        return view('notifications.show', [
            'notification' => $notification,
            'presenter' => $presenter,
            'unreadCount' => $user->unreadNotifications()->count(),
        ]);
    }

    protected function pruneExpiredPublicationNotifications($user): void
    {
        $user->notifications()
            ->where('type', PublicationPublishedNotification::class)
            ->orderBy('id')
            ->each(function ($notification) {
                if (PublicationPublishedNotification::isExpired($notification)) {
                    $notification->delete();
                }
            });
    }

    /**
     * Ouvre l’élément lié (annonce Services). Si la publication a été
     * supprimée / dépubliée → retour au détail avec dialogue.
     */
    public function openLinked(string $id): RedirectResponse
    {
        $user = Auth::user();

        if ($user?->hasRole('admin')) {
            return redirect()->route('admin.notifications.show', $id);
        }

        $notification = $user->notifications()->findOrFail($id);
        $presenter = NotificationPresenter::make($notification);
        $publicationId = $presenter->publicationId();

        if ($publicationId !== null) {
            $publication = Publication::query()->find($publicationId);

            // Soft-deleted, dépubliée ou absente → dialogue style Services
            if (! $publication || ! $publication->is_published) {
                return redirect()
                    ->route('notifications.show', $id)
                    ->with('notification_link_missing', true);
            }

            $this->authorize('view', $publication);

            return redirect()->route('publications.show', $publication);
        }

        // Hors annonces : pas de redirection depuis open
        return redirect()->route('notifications.show', $id);
    }

    public function markAsRead(Request $request, $id)
    {
        $user = Auth::user();
        $notification = $user->notifications()->findOrFail($id);
        $notification->markAsRead();

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['success' => true]);
        }

        return back();
    }

    public function markAllRead(Request $request)
    {
        $user = Auth::user();
        $user->unreadNotifications->markAsRead();

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['success' => true]);
        }

        // Pas de flash success : ConvertFlashToNotification créerait une nouvelle notif non lue.
        return back();
    }

    /**
     * Marquer comme lues les confirmations d'action (cloche).
     */
    public function markActionFeedbackRead(Request $request)
    {
        $user = Auth::user();

        $user->unreadNotifications()
            ->where('type', ActionFeedbackNotification::class)
            ->get()
            ->each
            ->markAsRead();

        return response()->json([
            'success' => true,
            'unread' => $user->unreadNotifications()->count(),
        ]);
    }

    public function destroy($id)
    {
        $user = Auth::user();
        $notification = $user->notifications()->findOrFail($id);
        $notification->delete();

        if (request()->expectsJson() || request()->ajax()) {
            return response()->json(['success' => true]);
        }

        return redirect()
            ->route('notifications.index')
            ->with('success', 'Notification supprimée.');
    }

    public function destroyAll()
    {
        $user = Auth::user();
        $user->notifications()->delete();

        if (request()->expectsJson() || request()->ajax()) {
            return response()->json(['success' => true]);
        }

        return redirect()
            ->route('notifications.index')
            ->with('success', 'Toutes les notifications ont été supprimées.');
    }

    public function destroySelected(Request $request)
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['required', 'string', 'max:64'],
        ]);

        $user = Auth::user();
        $deleted = $user->notifications()
            ->whereIn('id', $validated['ids'])
            ->delete();

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['success' => true, 'deleted' => $deleted]);
        }

        return redirect()
            ->route('notifications.index')
            ->with('success', $deleted <= 1
                ? 'Notification supprimée.'
                : $deleted.' notifications supprimées.');
    }
}
