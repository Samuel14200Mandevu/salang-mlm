<?php

namespace App\Http\Controllers\Cashier;

use App\Http\Controllers\Controller;
use App\Services\CashierDailyCashService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class CashierCaisseController extends Controller
{
    public function __construct(private CashierDailyCashService $cashService)
    {
        $this->middleware(['auth', 'active']);

        $this->middleware(function ($request, $next) {
            if (! auth()->user()->hasRole('cashier') && ! auth()->user()->hasRole('admin')) {
                abort(403, 'Accès réservé aux caissiers et administrateurs.');
            }

            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $validated = $request->validate([
            'date' => ['nullable', 'date', 'before_or_equal:today'],
            'cal' => ['nullable', 'date_format:Y-m'],
        ]);

        $date = Carbon::parse($validated['date'] ?? today()->toDateString())->startOfDay();
        $calendarMonth = ! empty($validated['cal'])
            ? Carbon::createFromFormat('!Y-m', $validated['cal'])->startOfMonth()
            : $date->copy()->startOfMonth();

        if ($calendarMonth->greaterThan(today()->copy()->startOfMonth())) {
            $calendarMonth = today()->copy()->startOfMonth();
        }

        $ledger = $this->cashService->forCashier((int) auth()->id(), $date);

        return view('cashier.caisse.index', [
            'ledger' => $ledger,
            'date' => $date,
            'calendarMonth' => $calendarMonth,
            'calendarOpen' => $request->filled('cal'),
        ]);
    }
}
