<?php

namespace App\Filament\Resources\Newsletters;

use App\Domain\Marketing\Models\NewsletterSubscriber;
use App\Filament\Resources\Newsletters\Pages\ListNewsletterSubscribers;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** Read-only list of newsletter subscribers (MKT-04). They manage themselves with the e-mail links. */
class NewsletterSubscriberResource extends Resource
{
    protected static ?string $model = NewsletterSubscriber::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $modelLabel = 'suscriptor';

    protected static ?string $pluralModelLabel = 'suscriptores del boletín';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('email')->label('Correo')->searchable(),
                TextColumn::make('state')->label('Estado')->badge()
                    ->state(fn (NewsletterSubscriber $record) => $record->stateLabel())
                    ->color(fn (string $state) => match ($state) {
                        'Confirmado' => 'success',
                        'Baja' => 'gray',
                        default => 'warning',
                    }),
                TextColumn::make('locale')->label('Idioma')->badge()->color('gray'),
                TextColumn::make('confirmed_at')->label('Confirmado')->dateTime('d/m/Y H:i')->placeholder('—')->sortable(),
                TextColumn::make('created_at')->label('Alta')->dateTime('d/m/Y H:i')->sortable(),
            ])
            ->filters([
                SelectFilter::make('state')->label('Estado')->options(['active' => 'Confirmados', 'pending' => 'Pendientes', 'out' => 'De baja'])
                    ->query(fn ($query, array $data) => match ($data['value'] ?? null) {
                        'active' => $query->active(),
                        'pending' => $query->whereNull('confirmed_at')->whereNull('unsubscribed_at'),
                        'out' => $query->whereNotNull('unsubscribed_at'),
                        default => $query,
                    }),
            ])
            ->emptyStateHeading('Todavía no hay suscriptores');
    }

    public static function getPages(): array
    {
        return ['index' => ListNewsletterSubscribers::route('/')];
    }
}
