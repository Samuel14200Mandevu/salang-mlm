<?php

namespace App\Http\Controllers\Admin\Pharmacy;

use App\Http\Controllers\Controller;
use App\Models\Pharmacy\CashEntry;
use App\Models\Pharmacy\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CashController extends Controller
{
    public function index(Request $request): View
    {
        $query = CashEntry::query()->with('user');

        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where(function ($q) use ($search) {
                $q->where('label', 'like', "%{$search}%")
                    ->orWhere('notes', 'like', "%{$search}%");
            });
        }

        if ($request->filled('category')) {
            $query->where('category', $request->string('category'));
        }

        if ($request->filled('date_from')) {
            $query->whereDate('entry_date', '>=', $request->date('date_from'));
        }

        if ($request->filled('date_to')) {
            $query->whereDate('entry_date', '<=', $request->date('date_to'));
        }

        $entries = $query->orderByDesc('entry_date')->orderByDesc('id')->paginate(20)->withQueryString();

        $settings = Setting::current();
        $cashFloat = (float) $settings->cash_float;

        // Mouvements de la période filtrée (info)
        $basePeriod = CashEntry::query();
        if ($request->filled('date_from')) {
            $basePeriod->whereDate('entry_date', '>=', $request->date('date_from'));
        }
        if ($request->filled('date_to')) {
            $basePeriod->whereDate('entry_date', '<=', $request->date('date_to'));
        }
        $periodIn = (float) (clone $basePeriod)->sum('amount_in');
        $periodOut = (float) (clone $basePeriod)->sum('amount_out');

        // Solde global temps réel (sans restriction de période)
        $balance = CashEntry::currentBalance($cashFloat);

        $stats = [
            'float' => $cashFloat,
            'in' => $periodIn,
            'out' => $periodOut,
            'period_net' => round($periodIn - $periodOut, 2),
            'balance' => $balance,
            'count' => CashEntry::query()->count(),
        ];

        $categoryCounts = CashEntry::query()
            ->selectRaw('category, COUNT(*) as aggregate')
            ->groupBy('category')
            ->pluck('aggregate', 'category')
            ->map(fn ($n) => (int) $n)
            ->all();

        return view('admin.pharmacy.cash.index', [
            'entries' => $entries,
            'stats' => $stats,
            'categories' => CashEntry::CATEGORIES,
            'categoryCounts' => $categoryCounts,
        ]);
    }

    public function create(): View
    {
        return view('admin.pharmacy.cash.create', [
            'categories' => CashEntry::CATEGORIES,
            'cashFloat' => (float) Setting::current()->cash_float,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'entry_date' => ['required', 'date'],
            'label' => ['required', 'string', 'max:200'],
            'category' => ['required', Rule::in(array_keys(CashEntry::CATEGORIES))],
            'amount_in' => ['nullable', 'numeric', 'min:0'],
            'amount_out' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $in = round((float) ($data['amount_in'] ?? 0), 2);
        $out = round((float) ($data['amount_out'] ?? 0), 2);
        if ($in <= 0 && $out <= 0) {
            return back()->withInput()->with('error', 'Indiquez un montant entrant ou sortant.');
        }

        CashEntry::query()->create([
            'entry_date' => $data['entry_date'],
            'label' => $data['label'],
            'category' => $data['category'],
            'amount_in' => $in,
            'amount_out' => $out,
            'notes' => $data['notes'] ?? null,
            'user_id' => $request->user()?->id,
        ]);

        return redirect()
            ->route('admin.pharmacy.cash.index')
            ->with('success', 'Mouvement de caisse enregistré.');
    }

    public function updateFloat(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'cash_float' => ['required', 'numeric', 'min:0'],
        ]);

        $settings = Setting::current();
        $settings->update(['cash_float' => round((float) $data['cash_float'], 2)]);

        return back()->with('success', 'Fond de caisse mis à jour.');
    }
}
