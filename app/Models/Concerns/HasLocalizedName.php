<?php

declare(strict_types=1);

namespace App\Models\Concerns;

trait HasLocalizedName
{
    public function getLocalizedNameAttribute(): string
    {
        $locale = app()->getLocale();

        if ($locale === 'en') {
            return (string) ($this->getAttribute('name_en') ?: $this->getAttribute('name_ms'));
        }

        return (string) ($this->getAttribute('name_ms') ?: $this->getAttribute('name_en'));
    }
}
