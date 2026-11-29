<?php

namespace App\Filament\Resources\Newsletters\Pages;

use App\Filament\Resources\Newsletters\NewsletterResource;
use App\Filament\Resources\Newsletters\NewsletterSubscriberResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListNewsletters extends ListRecords
{
    protected static string $resource = NewsletterResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('subscribers')->label('Ver suscriptores')->color('gray')->icon('heroicon-o-users')
                ->url(NewsletterSubscriberResource::getUrl())
                ->visible(fn () => NewsletterSubscriberResource::canViewAny()),
            CreateAction::make()->label('Nuevo boletín'),
        ];
    }
}
