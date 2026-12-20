<?php

declare(strict_types=1);

namespace App\Util;

/**
 * Вспомогательные методы для точной работы с денежными суммами.
 *
 * Суммы хранятся в БД как DECIMAL(10,2) и в PHP представлены строками.
 * Арифметика выполняется в целых копейках, чтобы избежать ошибок округления float.
 */
final class Money
{
    private function __construct()
    {
    }

    public static function toCents(string|int|float|null $amount): int
    {
        if ($amount === null || $amount === '') {
            return 0;
        }

        return (int) round((float) $amount * 100);
    }

    public static function fromCents(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $absolute = abs($cents);

        return sprintf('%s%d.%02d', $sign, intdiv($absolute, 100), $absolute % 100);
    }

    public static function normalize(string|int|float|null $amount): string
    {
        return self::fromCents(self::toCents($amount));
    }
}
