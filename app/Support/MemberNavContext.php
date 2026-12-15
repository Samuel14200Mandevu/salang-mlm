<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Contexte de navigation membre pour pages partagées (ex. Mes commissions).
 * Accueil → commissions : menu Accueil actif ; Portefeuille → commissions : Portefeuille actif.
 */
class MemberNavContext
{
    public const SESSION_KEY = 'member_nav_context';

    public const HOME = 'home';

    public const WALLET = 'wallet';

    public static function rememberFromRequest(Request $request): void
    {
        $nav = strtolower((string) $request->query('nav', ''));
        if (in_array($nav, [self::HOME, self::WALLET], true)) {
            $request->session()->put(self::SESSION_KEY, $nav);

            return;
        }

        if (! $request->routeIs('commissions.*')) {
            return;
        }

        $referer = (string) $request->headers->get('referer', '');
        $path = (string) (parse_url($referer, PHP_URL_PATH) ?: '');
        if ($path === '') {
            return;
        }

        // Navigation interne Mes commissions : garder le contexte déjà mémorisé.
        if (preg_match('#(^|/)commissions(/|$)#', $path)) {
            return;
        }

        if (preg_match('#(^|/)(wallet|withdrawal|my-pv)(/|$)#', $path)) {
            $request->session()->put(self::SESSION_KEY, self::WALLET);

            return;
        }

        if (preg_match('#(^|/)(dashboard|rank)(/|$)#', $path)) {
            $request->session()->put(self::SESSION_KEY, self::HOME);
        }
    }

    public static function current(): string
    {
        $value = (string) session(self::SESSION_KEY, self::WALLET);

        return in_array($value, [self::HOME, self::WALLET], true) ? $value : self::WALLET;
    }

    public static function commissionsUnderHome(): bool
    {
        return self::current() === self::HOME;
    }
}
