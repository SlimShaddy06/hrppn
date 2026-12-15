<?php

declare(strict_types=1);

namespace App\Filament\Resources\Claims\Support;

use App\Models\Claim;
use App\Models\ClaimItem;
use Filament\Actions\Action;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

final class ClaimItemsModalAction
{
    public static function make(): Action
    {
        return Action::make('view_items')
            ->label(__('hrppn.resources.claim.actions.view_receipts'))
            ->icon('heroicon-o-document-magnifying-glass')
            ->color('info')
            ->modalHeading(fn (Claim $record): string => $record->claim_no.' — '.$record->title)
            ->modalWidth(Width::FourExtraLarge)
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(__('hrppn.resources.claim.actions.close'))
            ->modalContent(function (Claim $record): View {
                $record->loadMissing(['employee', 'employment', 'items.claimType']);

                return view('filament.claims.partials.claim-items-modal', [
                    'claim' => $record,
                ]);
            });
    }

    public static function receiptCountColumn(): TextColumn
    {
        return TextColumn::make('receipts_count')
            ->label(__('hrppn.resources.claim.fields.receipts'))
            ->state(function (Claim $record): string {
                $items = $record->items;
                $total = $items->count();
                $uploaded = $items->whereNotNull('receipt_path')->count();

                return sprintf('%d / %d', $uploaded, $total);
            })
            ->badge()
            ->color(function (Claim $record): string {
                $items = $record->items;
                $missingRequired = $items->contains(
                    fn (ClaimItem $item): bool => (bool) ($item->claimType->requires_receipt ?? false) && $item->receipt_path === null,
                );

                if ($missingRequired) {
                    return 'warning';
                }

                return $items->whereNotNull('receipt_path')->isNotEmpty() ? 'success' : 'gray';
            });
    }

    /**
     * @return array{inline: string, download: string, is_image: bool, exists: bool}|null
     */
    public static function receiptMeta(ClaimItem $item): ?array
    {
        if ($item->receipt_path === null || $item->receipt_path === '') {
            return null;
        }

        $extension = Str::lower(pathinfo($item->receipt_path, PATHINFO_EXTENSION));
        $isImage = in_array($extension, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true);
        $expiresAt = now()->addMinutes(15);

        return [
            'inline' => URL::temporarySignedRoute('claims.receipt', $expiresAt, [
                'claimItem' => $item->getKey(),
                'inline' => 1,
            ]),
            'download' => URL::temporarySignedRoute('claims.receipt', $expiresAt, [
                'claimItem' => $item->getKey(),
            ]),
            'is_image' => $isImage,
            'exists' => Storage::disk($item->receipt_disk)->exists($item->receipt_path),
        ];
    }
}
