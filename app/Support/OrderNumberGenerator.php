<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class OrderNumberGenerator
{
    private const PREFIX = 'C';

    private const OFFSET = 10000;

    /**
     * Code court et lisible, ex. C10482. La lettre évite toute confusion avec l’id numérique.
     */
    public static function generate(): string
    {
        $next = (int) DB::table('orders')->max('id') + 1 + self::OFFSET;

        while (DB::table('orders')->where('order_number', self::PREFIX.$next)->exists()) {
            $next++;
        }

        return self::PREFIX.$next;
    }
}
