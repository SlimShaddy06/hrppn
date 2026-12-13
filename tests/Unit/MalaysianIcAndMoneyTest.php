<?php

declare(strict_types=1);

use App\Enums\Gender;
use App\Support\MalaysianIcParser;
use App\Support\MoneyHelper;

it('parses Malaysian IC numbers for DOB, gender, retirement date, and PDPA masking', function (): void {
    $ic = '900512-11-5123';

    expect(MalaysianIcParser::isValid($ic))->toBeTrue();
    expect(MalaysianIcParser::format('900512115123'))->toBe('900512-11-5123');

    $dob = MalaysianIcParser::extractDateOfBirth($ic);
    expect($dob?->format('Y-m-d'))->toBe('1990-05-12');
    expect(MalaysianIcParser::extractGender($ic))->toBe(Gender::Male);
    expect(MalaysianIcParser::calculateRetirementDate($dob)->format('Y-m-d'))->toBe('2050-05-12');

    expect(MalaysianIcParser::extractGender('920815-11-5024'))->toBe(Gender::Female);
    expect(MalaysianIcParser::maskIc($ic))->toBe('XXXXXX-XX-5123');
    expect(MalaysianIcParser::maskAccountNo('13017020123456'))->toBe('••••••••••3456');

    expect(MalaysianIcParser::isValid('900230-11-5123'))->toBeFalse();
    expect(MalaysianIcParser::isValid('12345'))->toBeFalse();
});

it('converts and formats monetary values in cents without floating point precision errors', function (): void {
    expect(MoneyHelper::toCents('2,500.50'))->toBe(250050);
    expect(MoneyHelper::toCents('RM 1,234.56'))->toBe(123456);
    expect(MoneyHelper::toCents('19.99'))->toBe(1999);
    expect(MoneyHelper::formatCents(123456))->toBe('RM 1,234.56');
    expect(MoneyHelper::toRinggitString(250050))->toBe('2500.50');
});
