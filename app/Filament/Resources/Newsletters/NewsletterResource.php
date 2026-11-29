<?php

namespace App\Filament\Resources\Newsletters;

use App\Domain\Catalog\Models\Product;
use App\Domain\Marketing\Models\Newsletter;
use App\Filament\Resources\Newsletters\Pages\CreateNewsletter;
use App\Filament\Resources\Newsletters\Pages\EditNewsletter;
use App\Filament\Resources\Newsletters\Pages\ListNewsletters;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** MKT-04: write a newsletter edition, send yourself a test, send it to the confirmed subscribers. */
class NewsletterResource extends Resource
{
    protected static ?string $model = Newsletter::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    protected static string|UnitEnum|null $navigationGroup = 'Contenido';

    protected static ?string $navigationLabel = 'Boletín';

    protected static ?string $recordTitleAttribute = 'subject';

    protected static ?string $modelLabel = 'boletín';

    protected static ?string $pluralModelLabel = 'boletines';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('1. Asunto y titular')
                ->columns(2)
                ->schema([
                    TextInput::make('subject')->label('Asunto del correo')->required()->maxLength(150)
                        ->helperText('Lo que se ve en la bandeja de entrada.'),
                    TextInput::make('headline')->label('Titular')->required()->maxLength(120),
                    Textarea::make('intro')->label('Introducción')->rows(2)->maxLength(400)->columnSpanFull(),
                ]),
            Section::make('2. Historia destacada (opcional)')
                ->columns(2)
                ->schema([
                    TextInput::make('feature_title')->label('Título')->maxLength(150)->columnSpanFull(),
                    Textarea::make('feature_body')->label('Texto')->rows(4)->maxLength(1500)->columnSpanFull(),
                    TextInput::make('feature_cta_label')->label('Texto del botón')->maxLength(60),
                    TextInput::make('feature_cta_url')->label('Enlace del botón')->maxLength(255)->url()
                        ->helperText('Una dirección completa que empiece por https://'),
                ]),
            Section::make('3. Productos (hasta 3)')
                ->schema([
                    Select::make('product_ulids')->label('Productos de la tienda')
                        ->multiple()->maxItems(Newsletter::MAX_PRODUCTS)->searchable()
                        ->getSearchResultsUsing(fn (string $search) => Product::query()->published()->where('name', 'like', "%{$search}%")->limit(20)->pluck('name', 'ulid')->all())
                        ->getOptionLabelsUsing(fn (array $values) => Product::query()->whereIn('ulid', $values)->pluck('name', 'ulid')->all())
                        ->helperText('Salen con foto, precio y botón. Solo se muestran los publicados.'),
                ]),
            Section::make('4. Texto final (opcional)')
                ->collapsed()
                ->schema([
                    Textarea::make('extra_body')->label('Texto')->rows(4)->maxLength(2000),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('subject')->label('Boletín')->searchable(),
                TextColumn::make('status')->label('Estado')->badge()
                    ->formatStateUsing(fn (string $state) => $state === 'sent' ? 'Enviado' : 'Borrador')
                    ->color(fn (string $state) => $state === 'sent' ? 'success' : 'gray'),
                TextColumn::make('recipients_count')->label('Enviado a')->alignEnd()->placeholder('—'),
                TextColumn::make('sent_at')->label('Fecha de envío')->dateTime('d/m/Y H:i')->placeholder('—')->sortable(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->emptyStateHeading('Todavía no hay boletines')
            ->emptyStateDescription('Crea uno, envíate una prueba y mándalo a los suscriptores confirmados.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListNewsletters::route('/'),
            'create' => CreateNewsletter::route('/create'),
            'edit' => EditNewsletter::route('/{record}/edit'),
        ];
    }
}
