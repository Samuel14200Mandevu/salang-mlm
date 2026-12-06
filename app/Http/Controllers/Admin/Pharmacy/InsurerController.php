<?php

namespace App\Http\Controllers\Admin\Pharmacy;

use App\Http\Controllers\Controller;
use App\Models\Pharmacy\Insurer;
use App\Models\Pharmacy\Patient;
use App\Models\Pharmacy\Sale;
use App\Services\Pharmacy\PharmacyOpsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InsurerController extends Controller
{
    public function __construct(
        protected PharmacyOpsService $pharmacyOps
    ) {}

    public function index(Request $request): View
    {
        $query = Insurer::query()->withCount('patients');

        if ($request->filled('search')) {
            $search = $request->string('search')->toString();
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('contact', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            if ($request->string('status')->toString() === 'active') {
                $query->where('is_active', true);
            } elseif ($request->string('status')->toString() === 'inactive') {
                $query->where('is_active', false);
            }
        }

        $insurers = $query->orderBy('name')->paginate(20)->withQueryString();
        $insurers->getCollection()->transform(function (Insurer $insurer) {
            $insurer->billed = $insurer->billedAmount();
            $insurer->paid = $insurer->paidAmount();
            $insurer->receivable = round($insurer->billed - $insurer->paid, 2);

            return $insurer;
        });

        $stats = [
            'total' => Insurer::query()->count(),
            'active' => Insurer::query()->where('is_active', true)->count(),
            'patients' => Patient::query()->whereNotNull('insurer_id')->count(),
            'billed' => (float) Sale::query()->sum('insurance_amount'),
            'paid' => (float) \App\Models\Pharmacy\InsurerPayment::query()->sum('amount'),
        ];
        $stats['receivable'] = round($stats['billed'] - $stats['paid'], 2);

        return view('admin.pharmacy.insurers.index', compact('insurers', 'stats'));
    }

    public function create(): View
    {
        return view('admin.pharmacy.insurers.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'coverage_rate' => ['required', 'numeric', 'min:0', 'max:1'],
            'contact' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        Insurer::query()->create([
            'name' => $data['name'],
            'coverage_rate' => round((float) $data['coverage_rate'], 4),
            'contact' => $data['contact'] ?? null,
            'notes' => $data['notes'] ?? null,
            'is_active' => true,
        ]);

        return redirect()
            ->route('admin.pharmacy.insurers.index')
            ->with('success', 'Assurance ajoutée.');
    }

    public function update(Request $request, Insurer $insurer): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'coverage_rate' => ['required', 'numeric', 'min:0', 'max:1'],
            'contact' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $insurer->update([
            'name' => $data['name'],
            'coverage_rate' => round((float) $data['coverage_rate'], 4),
            'contact' => $data['contact'] ?? null,
            'notes' => $data['notes'] ?? null,
            'is_active' => $request->boolean('is_active', $insurer->is_active),
        ]);

        return redirect()
            ->route('admin.pharmacy.insurers.index')
            ->with('success', 'Assurance mise à jour.');
    }

    public function storePayment(Request $request, Insurer $insurer): RedirectResponse
    {
        $data = $request->validate([
            'paid_at' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'reference' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $this->pharmacyOps->recordInsurerPayment($insurer, $data, $request->user());
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('admin.pharmacy.insurers.index')
            ->with('success', 'Remboursement enregistré pour '.$insurer->name.'.');
    }
}
