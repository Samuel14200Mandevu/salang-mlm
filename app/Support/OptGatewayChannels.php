<?php

namespace App\Support;

/**
 * Accès typé au catalogue config/optgateway.php (canaux dépôt OPTGateway).
 */
final class OptGatewayChannels
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        $channels = config('optgateway.channels', []);

        return is_array($channels) ? $channels : [];
    }

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_keys(self::all());
    }

    /**
     * Canaux exposés à l’UI (sans le générique « Tous opérateurs »).
     *
     * @return list<string>
     */
    public static function selectableKeys(): array
    {
        return array_values(array_filter(
            self::keys(),
            static fn (string $key): bool => $key !== 'mobile_money'
        ));
    }

    /**
     * Opérateurs Mobile Money à téléphone (hors générique).
     *
     * @return list<string>
     */
    public static function payoutOperatorKeys(): array
    {
        $keys = [];
        foreach (self::all() as $key => $channel) {
            if ($key === 'mobile_money') {
                continue;
            }
            if (! empty($channel['requires_phone'])) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    public static function exists(string $channel): bool
    {
        return array_key_exists(strtolower($channel), self::all());
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function get(string $channel): ?array
    {
        $key = strtolower($channel);
        $all = self::all();

        return $all[$key] ?? null;
    }

    public static function label(string $channel): string
    {
        return (string) (self::get($channel)['label'] ?? $channel);
    }

    public static function requiresPhone(string $channel): bool
    {
        return (bool) (self::get($channel)['requires_phone'] ?? false);
    }

    public static function validatesOperatorPrefix(string $channel): bool
    {
        return (bool) (self::get($channel)['validate_operator_prefix'] ?? false);
    }

    /**
     * @return list<string>
     */
    public static function apiMethods(string $channel): array
    {
        $methods = self::get($channel)['api_methods'] ?? ['mobile_money'];

        return array_values(is_array($methods) ? $methods : ['mobile_money']);
    }

    /**
     * @return list<string>
     */
    public static function currencies(string $channel): array
    {
        $currencies = self::get($channel)['currencies'] ?? ['USD'];

        return array_values(is_array($currencies) ? $currencies : ['USD']);
    }

    public static function minAmount(string $channel, string $currency = 'USD'): float
    {
        $mins = self::get($channel)['min'] ?? [];
        $currency = strtoupper($currency);

        if (is_array($mins) && isset($mins[$currency])) {
            return (float) $mins[$currency];
        }

        return $currency === 'CDF' ? 1000.0 : 1.0;
    }

    public static function maxAmount(string $channel, string $currency = 'USD'): float
    {
        $maxs = self::get($channel)['max'] ?? [];
        $currency = strtoupper($currency);

        if (is_array($maxs) && isset($maxs[$currency])) {
            return (float) $maxs[$currency];
        }

        return $currency === 'CDF' ? 1_000_000.0 : 5000.0;
    }

    public static function depositCurrency(): string
    {
        return strtoupper((string) config('optgateway.deposit_currency', 'USD'));
    }

    /**
     * Alias historiques → canal catalogue.
     */
    public static function normalize(string $channel): string
    {
        $channel = strtolower(trim($channel));

        return match ($channel) {
            'flexpay', 'optgateway', '' => 'mobile_money',
            default => $channel,
        };
    }
}
