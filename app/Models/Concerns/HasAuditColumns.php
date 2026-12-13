<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

trait HasAuditColumns
{
    public static function bootHasAuditColumns(): void
    {
        static::creating(function (Model $model): void {
            if ($model->getAttribute('created_by') === null && Auth::id() !== null) {
                $model->setAttribute('created_by', Auth::id());
            }

            if ($model->getAttribute('updated_by') === null && Auth::id() !== null) {
                $model->setAttribute('updated_by', Auth::id());
            }
        });

        static::updating(function (Model $model): void {
            if (Auth::id() !== null) {
                $model->setAttribute('updated_by', Auth::id());
            }
        });
    }
}
