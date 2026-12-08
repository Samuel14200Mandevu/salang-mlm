<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MemberTrashItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class MemberTrashController extends Controller
{
    public function index(Request $request)
    {
        $query = MemberTrashItem::query()
            ->with(['user:id,name,email,sponsor_id'])
            ->active()
            ->latest('trashed_at');

        if ($request->filled('type') && in_array($request->type, ['deposit', 'withdrawal'], true)) {
            $query->where('item_type', $request->type);
        }

        if ($request->filled('action') && in_array($request->action, ['cancelled', 'hidden'], true)) {
            $query->where('action', $request->action);
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $query->where(function ($q) use ($search) {
                $q->where('reference', 'like', '%'.$search.'%')
                    ->orWhere('title', 'like', '%'.$search.'%')
                    ->orWhere('provider', 'like', '%'.$search.'%')
                    ->orWhereHas('user', function ($userQuery) use ($search) {
                        $userQuery->where('name', 'like', '%'.$search.'%')
                            ->orWhere('email', 'like', '%'.$search.'%')
                            ->orWhere('sponsor_id', 'like', '%'.$search.'%');
                    });
            });
        }

        $items = $query->paginate(25)->withQueryString();

        $stats = [
            'total' => MemberTrashItem::active()->count(),
            'deposits' => MemberTrashItem::active()->where('item_type', 'deposit')->count(),
            'withdrawals' => MemberTrashItem::active()->where('item_type', 'withdrawal')->count(),
            'cancelled' => MemberTrashItem::active()->where('action', 'cancelled')->count(),
            'hidden' => MemberTrashItem::active()->where('action', 'hidden')->count(),
        ];

        return view('admin.member-trash.index', compact('items', 'stats'));
    }

    public function show(int $id)
    {
        $item = MemberTrashItem::query()
            ->with(['user:id,name,email,sponsor_id,phone', 'source', 'purgedBy:id,name'])
            ->findOrFail($id);

        return view('admin.member-trash.show', compact('item'));
    }

    public function destroy(int $id)
    {
        $item = MemberTrashItem::query()->active()->findOrFail($id);

        $item->purged_by = Auth::id();
        $item->purged_at = now();
        $item->save();

        Log::info('Admin purged member trash item', [
            'trash_id' => $item->id,
            'admin_id' => Auth::id(),
            'item_type' => $item->item_type,
            'user_id' => $item->user_id,
        ]);

        return redirect()
            ->route('admin.member-trash.index')
            ->with('success', 'Élément retiré définitivement de la poubelle.');
    }
}
