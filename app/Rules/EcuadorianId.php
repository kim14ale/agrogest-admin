<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Valida una cédula (10 dígitos) o un RUC (13 dígitos) de Ecuador con su
 * dígito verificador. Se acepta 9999999999999 (consumidor final).
 *  - Cédula y RUC de persona natural: módulo 10, coeficientes 2,1,2,1,2,1,2,1,2.
 *  - RUC de sociedad privada (3er dígito 9): módulo 11, coeficientes 4,3,2,7,6,5,4,3,2.
 *  - RUC de entidad pública (3er dígito 6): módulo 11, coeficientes 3,2,7,6,5,4,3,2.
 */
class EcuadorianId implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $id = (string) $value;

        if ($id === '9999999999999') {
            return;
        }
        if (! preg_match('/^\d{10}(\d{3})?$/', $id)) {
            $fail('La cédula debe tener 10 dígitos o el RUC 13 dígitos, solo números.');

            return;
        }
        $province = (int) substr($id, 0, 2);
        if (! (($province >= 1 && $province <= 24) || $province === 30)) {
            $fail('Los dos primeros dígitos no corresponden a una provincia de Ecuador.');

            return;
        }

        $third = (int) $id[2];
        $ok = match (true) {
            $third < 6 => self::modulo10($id) && (strlen($id) === 10 || substr($id, 10) !== '000'),
            $third === 9 && strlen($id) === 13 => self::modulo11($id, [4, 3, 2, 7, 6, 5, 4, 3, 2], 9) && substr($id, 10) !== '000',
            $third === 6 && strlen($id) === 13 => self::modulo11($id, [3, 2, 7, 6, 5, 4, 3, 2], 8) && substr($id, 9) !== '0000',
            default => false,
        };

        if (! $ok) {
            $fail('La cédula o RUC no es válido: el dígito verificador no coincide.');
        }
    }

    private static function modulo10(string $id): bool
    {
        $sum = 0;
        for ($i = 0; $i < 9; $i++) {
            $p = (int) $id[$i] * ($i % 2 === 0 ? 2 : 1);
            $sum += $p > 9 ? $p - 9 : $p;
        }

        return (10 - $sum % 10) % 10 === (int) $id[9];
    }

    private static function modulo11(string $id, array $coef, int $checkPos): bool
    {
        $sum = 0;
        foreach ($coef as $i => $c) {
            $sum += (int) $id[$i] * $c;
        }
        $check = 11 - $sum % 11;
        $check = $check === 11 ? 0 : $check;

        return $check !== 10 && $check === (int) $id[$checkPos];
    }
}
