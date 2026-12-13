<?php

declare(strict_types=1);

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum DocumentCategory: string implements HasLabel
{
    case IcCopy = 'ic_copy';
    case Certificate = 'certificate';
    case OfferLetter = 'offer_letter';
    case Contract = 'contract';
    case Other = 'other';

    public function getLabel(): string
    {
        return __("hrppn.enums.document_category.{$this->value}");
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $case): array => [$case->value => $case->getLabel()])
            ->all();
    }
}
