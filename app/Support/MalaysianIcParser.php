<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\Gender;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

final class MalaysianIcParser
{
    public static function normalize(string $ic): string
    {
        return preg_replace('/[^0-9]/', '', $ic) ?? '';
    }

    public static function isValid(string $ic): bool
    {
        $digits = self::normalize($ic);

        if (strlen($digits) !== 12) {
            return false;
        }

        return self::extractDateOfBirth($digits) !== null;
    }

    public static function format(string $ic): string
    {
        $digits = self::normalize($ic);

        if (strlen($digits) !== 12) {
            return $ic;
        }

        return substr($digits, 0, 6).'-'.substr($digits, 6, 2).'-'.substr($digits, 8, 4);
    }

    public static function hash(string $ic): string
    {
        $digits = self::normalize($ic);
        $key = (string) config('app.key', 'hrppn');

        return hash_hmac('sha256', $digits, $key);
    }

    public static function maskIc(?string $ic): string
    {
        if ($ic === null || $ic === '') {
            return '-';
        }

        $digits = self::normalize($ic);

        if (strlen($digits) < 4) {
            return str_repeat('X', strlen($digits));
        }

        $lastFour = substr($digits, -4);

        return "XXXXXX-XX-{$lastFour}";
    }

    public static function maskAccountNo(?string $accountNo): string
    {
        if ($accountNo === null || $accountNo === '') {
            return '-';
        }

        $clean = trim($accountNo);

        if (strlen($clean) <= 4) {
            return str_repeat('•', strlen($clean));
        }

        return str_repeat('•', strlen($clean) - 4).substr($clean, -4);
    }

    public static function extractDateOfBirth(string $ic): ?CarbonImmutable
    {
        $digits = self::normalize($ic);

        if (strlen($digits) !== 12) {
            return null;
        }

        $yy = (int) substr($digits, 0, 2);
        $mm = (int) substr($digits, 2, 2);
        $dd = (int) substr($digits, 4, 2);

        $currentTwoDigitYear = (int) now()->format('y');
        $year = $yy <= $currentTwoDigitYear ? (2000 + $yy) : (1900 + $yy);

        if (! checkdate($mm, $dd, $year)) {
            return null;
        }

        return CarbonImmutable::create($year, $mm, $dd)->startOfDay();
    }

    public static function extractGender(string $ic): ?Gender
    {
        $digits = self::normalize($ic);

        if (strlen($digits) !== 12) {
            return null;
        }

        $lastDigit = (int) substr($digits, -1);

        return ($lastDigit % 2 === 1) ? Gender::Male : Gender::Female;
    }

    public static function calculateRetirementDate(CarbonInterface $dateOfBirth, int $retirementAge = 60): CarbonImmutable
    {
        return CarbonImmutable::instance($dateOfBirth)->addYears($retirementAge);
    }
}
