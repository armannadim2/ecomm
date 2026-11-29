<?php

namespace App\Filament\Resources\Discounts\Pages;

use App\Filament\Resources\Discounts\DiscountResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;

class EditDiscount extends EditRecord
{
    protected static string $resource = DiscountResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return DiscountResource::normalize($data);
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()->label('Enviar a la papelera'),
            RestoreAction::make(),
        ];
    }
}
