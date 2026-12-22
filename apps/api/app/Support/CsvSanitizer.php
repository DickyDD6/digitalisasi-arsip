<?php

namespace App\Support;

/**
 * Netralisasi sel CSV yang dapat dieksekusi sebagai formula oleh aplikasi
 * spreadsheet (CSV/formula injection).
 *
 * Nilai yang diawali karakter pemicu formula diberi awalan apostrof (') agar
 * aplikasi spreadsheet memperlakukannya sebagai teks. Data asli di database
 * tidak diubah; sanitasi hanya dilakukan saat membentuk output CSV.
 */
class CsvSanitizer
{
    /**
     * Prefix apostrof untuk nilai yang terlihat sebagai formula.
     */
    public static function cell(mixed $value): mixed
    {
        if (! is_string($value) || $value === '') {
            return $value;
        }

        // Karakter pemicu formula di awal sel, termasuk tab/CR/LF.
        if (preg_match('/^[=+\-@\t\r\n]/', $value) === 1) {
            return "'".$value;
        }

        // Spasi di awal sebelum karakter formula juga dinetralisasi.
        if (preg_match('/^\s+[=+\-@]/', $value) === 1) {
            return "'".$value;
        }

        return $value;
    }

    /**
     * Sanitasi seluruh sel dalam satu baris CSV.
     *
     * @param  array<int, mixed>  $row
     * @return array<int, mixed>
     */
    public static function row(array $row): array
    {
        return array_map([self::class, 'cell'], $row);
    }
}
