<?php

namespace App\Support;

final class AmountInWords
{
    private const UNITS = [
        '', 'UN', 'DOS', 'TRES', 'CUATRO', 'CINCO', 'SEIS', 'SIETE', 'OCHO', 'NUEVE',
    ];

    private const TEENS = [
        10 => 'DIEZ', 11 => 'ONCE', 12 => 'DOCE', 13 => 'TRECE', 14 => 'CATORCE',
        15 => 'QUINCE', 16 => 'DIECISÉIS', 17 => 'DIECISIETE', 18 => 'DIECIOCHO', 19 => 'DIECINUEVE',
    ];

    private const TWENTIES = [
        20 => 'VEINTE', 21 => 'VEINTIÚN', 22 => 'VEINTIDÓS', 23 => 'VEINTITRÉS', 24 => 'VEINTICUATRO',
        25 => 'VEINTICINCO', 26 => 'VEINTISÉIS', 27 => 'VEINTISIETE', 28 => 'VEINTIOCHO', 29 => 'VEINTINUEVE',
    ];

    private const TENS = [
        3 => 'TREINTA', 4 => 'CUARENTA', 5 => 'CINCUENTA',
        6 => 'SESENTA', 7 => 'SETENTA', 8 => 'OCHENTA', 9 => 'NOVENTA',
    ];

    private const HUNDREDS = [
        1 => 'CIENTO', 2 => 'DOSCIENTOS', 3 => 'TRESCIENTOS', 4 => 'CUATROCIENTOS',
        5 => 'QUINIENTOS', 6 => 'SEISCIENTOS', 7 => 'SETECIENTOS', 8 => 'OCHOCIENTOS', 9 => 'NOVECIENTOS',
    ];

    public static function format(string|int|float $amount, string $currencyCode = 'PEN'): string
    {
        $normalized = number_format(abs((float) $amount), 2, '.', '');
        [$integerPart, $decimalPart] = explode('.', $normalized);
        $integer = (int) $integerPart;
        $words = $integer === 0 ? 'CERO' : self::convertInteger($integer);
        $currency = self::currencyName(strtoupper(trim($currencyCode)));

        return sprintf('SON %s CON %s/100 %s', $words, $decimalPart, $currency);
    }

    private static function currencyName(string $currencyCode): string
    {
        return match ($currencyCode) {
            'PEN' => 'SOLES',
            'USD' => 'DÓLARES AMERICANOS',
            'EUR' => 'EUROS',
            default => $currencyCode,
        };
    }

    private static function convertInteger(int $number): string
    {
        if ($number >= 1_000_000) {
            $millions = intdiv($number, 1_000_000);
            $remainder = $number % 1_000_000;
            $prefix = $millions === 1 ? 'UN MILLÓN' : self::convertInteger($millions).' MILLONES';

            return $remainder === 0 ? $prefix : $prefix.' '.self::convertInteger($remainder);
        }

        if ($number >= 1_000) {
            $thousands = intdiv($number, 1_000);
            $remainder = $number % 1_000;
            $prefix = $thousands === 1 ? 'MIL' : self::convertUnderThousand($thousands).' MIL';

            return $remainder === 0 ? $prefix : $prefix.' '.self::convertUnderThousand($remainder);
        }

        return self::convertUnderThousand($number);
    }

    private static function convertUnderThousand(int $number): string
    {
        if ($number === 0) {
            return '';
        }
        if ($number === 100) {
            return 'CIEN';
        }

        $parts = [];
        $hundreds = intdiv($number, 100);
        $remainder = $number % 100;

        if ($hundreds > 0) {
            $parts[] = self::HUNDREDS[$hundreds];
        }

        if ($remainder > 0) {
            if ($remainder < 10) {
                $parts[] = self::UNITS[$remainder];
            } elseif ($remainder < 20) {
                $parts[] = self::TEENS[$remainder];
            } elseif ($remainder < 30) {
                $parts[] = self::TWENTIES[$remainder];
            } else {
                $tens = intdiv($remainder, 10);
                $units = $remainder % 10;
                $parts[] = $units === 0
                    ? self::TENS[$tens]
                    : self::TENS[$tens].' Y '.self::UNITS[$units];
            }
        }

        return implode(' ', $parts);
    }
}
