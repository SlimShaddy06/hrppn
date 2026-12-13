<?php

declare(strict_types=1);

namespace App\Support;

use Brick\Money\Money;
use Illuminate\Container\Container;
use InvalidArgumentException;

final class MoneyHelper
{
    public static function fromCents(int $cents): Money
    {
        return Money::ofMinor($cents, self::currencyCode());
    }

    public static function toCents(int|string|float|null $amount): int
    {
        if ($amount === null || $amount === '') {
            return 0;
        }

        $normalized = str_replace([',', 'RM', 'rm', ' '], '', (string) $amount);

        if ($normalized === '' || ! is_numeric($normalized)) {
            throw new InvalidArgumentException("Invalid monetary amount: {$amount}");
        }

        return Money::of($normalized, self::currencyCode())
            ->getMinorAmount()
            ->toInt();
    }

    public static function toRinggitString(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    public static function formatCents(int $cents, bool $withSymbol = true): string
    {
        $formatted = number_format($cents / 100, 2, '.', ',');

        if (! $withSymbol) {
            return $formatted;
        }

        $symbol = self::currencySymbol();

        return "{$symbol} {$formatted}";
    }

    private static function currencyCode(): string
    {
        $container = Container::getInstance();

        if ($container->bound('config')) {
            return (string) config('hrppn.formatting.currency', 'MYR');
        }

        return 'MYR';
    }

    private static function currencySymbol(): string
    {
        $container = Container::getInstance();

        if ($container->bound('config')) {
            return (string) config('hrppn.formatting.currency_symbol', 'RM');
        }

        return 'RM';
    }
}
