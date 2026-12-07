<?php

use App\Support\AmountInWords;

test('it formats PEN and USD amounts into SUNAT legend 1000 words', function (string|int|float $amount, string $currency, string $expected) {
    expect(AmountInWords::format($amount, $currency))->toBe($expected);
})->with([
    ['0.00', 'PEN', 'SON CERO CON 00/100 SOLES'],
    ['1.00', 'PEN', 'SON UN CON 00/100 SOLES'],
    ['21.50', 'PEN', 'SON VEINTIÚN CON 50/100 SOLES'],
    ['100.00', 'PEN', 'SON CIEN CON 00/100 SOLES'],
    ['118.00', 'PEN', 'SON CIENTO DIECIOCHO CON 00/100 SOLES'],
    ['1250.75', 'USD', 'SON MIL DOSCIENTOS CINCUENTA CON 75/100 DÓLARES AMERICANOS'],
    ['1000000.00', 'USD', 'SON UN MILLÓN CON 00/100 DÓLARES AMERICANOS'],
    ['2345678.90', 'USD', 'SON DOS MILLONES TRESCIENTOS CUARENTA Y CINCO MIL SEISCIENTOS SETENTA Y OCHO CON 90/100 DÓLARES AMERICANOS'],
]);
