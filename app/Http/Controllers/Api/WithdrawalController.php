<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WithdrawalController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'Liste des retraits via API non disponible.',
        ], 501);
    }

    public function show(int|string $id): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'Détail retrait via API non disponible.',
        ], 501);
    }

    public function cancel(int|string $id): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'Annulation retrait via API non disponible.',
        ], 501);
    }

    public function store(Request $request): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'Retrait via API non disponible. Utilisez le portefeuille membre.',
        ], 501);
    }
}
