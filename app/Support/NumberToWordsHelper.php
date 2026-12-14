<?php

declare(strict_types=1);

namespace App\Support;

class NumberToWordsHelper
{
    /**
     * @var array<int, string>
     */
    private const MS_WORDS = [
        0 => 'Sifar', 1 => 'Satu', 2 => 'Dua', 3 => 'Tiga', 4 => 'Empat',
        5 => 'Lima', 6 => 'Enam', 7 => 'Tujuh', 8 => 'Lapan', 9 => 'Sembilan',
        10 => 'Sepuluh', 11 => 'Sebelas', 12 => 'Dua Belas', 13 => 'Tiga Belas',
        14 => 'Empat Belas', 15 => 'Lima Belas', 16 => 'Enam Belas',
        17 => 'Tujuh Belas', 18 => 'Lapan Belas', 19 => 'Sembilan Belas',
    ];

    /**
     * @var array<int, string>
     */
    private const EN_ONES = [
        0 => 'Zero', 1 => 'One', 2 => 'Two', 3 => 'Three', 4 => 'Four',
        5 => 'Five', 6 => 'Six', 7 => 'Seven', 8 => 'Eight', 9 => 'Nine',
        10 => 'Ten', 11 => 'Eleven', 12 => 'Twelve', 13 => 'Thirteen',
        14 => 'Fourteen', 15 => 'Fifteen', 16 => 'Sixteen',
        17 => 'Seventeen', 18 => 'Eighteen', 19 => 'Nineteen',
    ];

    /**
     * @var array<int, string>
     */
    private const EN_TENS = [
        2 => 'Twenty', 3 => 'Thirty', 4 => 'Forty', 5 => 'Fifty',
        6 => 'Sixty', 7 => 'Seventy', 8 => 'Eighty', 9 => 'Ninety',
    ];

    public static function toMalayRinggit(int $cents): string
    {
        $cents = max(0, $cents);
        $ringgit = intdiv($cents, 100);
        $sen = $cents % 100;

        $text = 'Ringgit Malaysia '.self::convertMalay($ringgit);
        if ($sen > 0) {
            $text .= ' Dan '.self::convertMalay($sen).' Sen';
        }

        return $text.' Sahaja';
    }

    public static function toEnglishRinggit(int $cents): string
    {
        $cents = max(0, $cents);
        $ringgit = intdiv($cents, 100);
        $sen = $cents % 100;

        $text = 'Ringgit Malaysia '.self::convertEnglish($ringgit);
        if ($sen > 0) {
            $text .= ' And '.self::convertEnglish($sen).' Sen';
        }

        return $text.' Only';
    }

    private static function convertMalay(int $number): string
    {
        if ($number < 20) {
            return self::MS_WORDS[$number];
        }

        if ($number < 100) {
            $tens = intdiv($number, 10);
            $rem = $number % 10;

            return self::MS_WORDS[$tens].' Puluh'.($rem > 0 ? ' '.self::MS_WORDS[$rem] : '');
        }

        if ($number < 1000) {
            $hundreds = intdiv($number, 100);
            $rem = $number % 100;
            $prefix = $hundreds === 1 ? 'Seratus' : self::MS_WORDS[$hundreds].' Ratus';

            return $prefix.($rem > 0 ? ' '.self::convertMalay($rem) : '');
        }

        if ($number < 1000000) {
            $thousands = intdiv($number, 1000);
            $rem = $number % 1000;
            $prefix = $thousands === 1 ? 'Seribu' : self::convertMalay($thousands).' Ribu';

            return $prefix.($rem > 0 ? ' '.self::convertMalay($rem) : '');
        }

        $millions = intdiv($number, 1000000);
        $rem = $number % 1000000;

        return self::convertMalay($millions).' Juta'.($rem > 0 ? ' '.self::convertMalay($rem) : '');
    }

    private static function convertEnglish(int $number): string
    {
        if ($number < 20) {
            return self::EN_ONES[$number];
        }

        if ($number < 100) {
            $tens = intdiv($number, 10);
            $rem = $number % 10;

            return self::EN_TENS[$tens].($rem > 0 ? ' '.self::EN_ONES[$rem] : '');
        }

        if ($number < 1000) {
            $hundreds = intdiv($number, 100);
            $rem = $number % 100;

            return self::EN_ONES[$hundreds].' Hundred'.($rem > 0 ? ' '.self::convertEnglish($rem) : '');
        }

        if ($number < 1000000) {
            $thousands = intdiv($number, 1000);
            $rem = $number % 1000;

            return self::convertEnglish($thousands).' Thousand'.($rem > 0 ? ' '.self::convertEnglish($rem) : '');
        }

        $millions = intdiv($number, 1000000);
        $rem = $number % 1000000;

        return self::convertEnglish($millions).' Million'.($rem > 0 ? ' '.self::convertEnglish($rem) : '');
    }
}
