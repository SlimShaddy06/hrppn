<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $claim_id
 * @property int $claim_type_id
 * @property Carbon $expense_date
 * @property string $description
 * @property float|null $distance_km
 * @property int $amount_sen
 * @property string|null $receipt_path
 * @property string $receipt_disk
 * @property-read Claim $claim
 * @property-read ClaimType $claimType
 */
class ClaimItem extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'claim_id',
        'claim_type_id',
        'expense_date',
        'description',
        'distance_km',
        'amount_sen',
        'receipt_path',
        'receipt_disk',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expense_date' => 'date',
            'distance_km' => 'float',
            'amount_sen' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Claim, $this>
     */
    public function claim(): BelongsTo
    {
        return $this->belongsTo(Claim::class);
    }

    /**
     * @return BelongsTo<ClaimType, $this>
     */
    public function claimType(): BelongsTo
    {
        return $this->belongsTo(ClaimType::class);
    }
}
