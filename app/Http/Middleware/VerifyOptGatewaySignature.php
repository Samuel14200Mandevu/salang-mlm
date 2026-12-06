<?php

namespace App\Http\Middleware;

use App\Services\OptGatewayService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyOptGatewaySignature
{
    public function __construct(protected OptGatewayService $optGateway)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->optGateway->verifyWebhookSignature($request)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid or missing OPTGateway signature',
            ], 401);
        }

        return $next($request);
    }
}
