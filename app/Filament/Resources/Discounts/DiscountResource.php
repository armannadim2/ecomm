<?php

namespace App\Filament\Resources\Discounts;

use App\Domain\Catalog\Models\Category;
use App\Domain\Marketing\Enums\DiscountType;
use App\Domain\Marketing\Models\Discount;
use App\Filament\Resources\Discounts\Pages\CreateDiscount;
use App\Filament\Resources\Discounts\Pages\EditDiscount;
use App\Filament\Resources\Discounts\Pages\ListDiscounts;
use App\Filament\Support\MoneyInput;
use BackedEnum;
use Closure;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

/** MKT-02 coupons and MKT-03 automatic discounts. */
class DiscountResource extends Resource
{
    protected static ?string $model = Discount::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTicket;

    protected static string|UnitEnum|null $navigationGroup = 'Contenido';

    protected static ?string $navigationLabel = 'Cupones y descuentos';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $modelLabel = 'descuento';

    protected static ?string $pluralModelLabel = 'cupones y descuentos';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('1. Qué descuento es')
                ->columns(2)
                ->schema([
                    TextInput::make('name')->label('Nombre')->required()->maxLength(120)
                        ->helperText('Se ve en la cesta de los descuentos automáticos. Ej.: «10 % en compras de más de 50 €».'),
                    TextInput::make('code')->label('Código del cupón')->maxLength(40)
                        ->alphaNum()
                        ->helperText('Lo escribe el cliente en la cesta (letras y números, da igual si es mayúscula). Déjalo VACÍO para un descuento automático, que se aplica solo.')
                        ->rules([fn (?Discount $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                            $code = mb_strtoupper((string) $value);
                            if ($code !== '' && Discount::query()->where('code', $code)->when($record, fn ($q) => $q->whereKeyNot($record->getKey()))->exists()) {
                                $fail('Ya existe un descuento con este código.');
                            }
                        }]),
                    Select::make('type')->label('Tipo')->options(DiscountType::class)->required()->live()
                        ->default(DiscountType::Percent),
                    TextInput::make('percent')->label('Porcentaje')->numeric()->integer()->minValue(1)->maxValue(100)->suffix('%')
                        ->required(fn (Get $get) => $get('type') === DiscountType::Percent->value || $get('type') === DiscountType::Percent)
                        ->visible(fn (Get $get) => $get('type') === DiscountType::Percent->value || $get('type') === DiscountType::Percent),
                    MoneyInput::make('amount_cents')->label('Importe a descontar')->minValue(0.01)
                        ->required(fn (Get $get) => $get('type') === DiscountType::Fixed->value || $get('type') === DiscountType::Fixed)
                        ->visible(fn (Get $get) => $get('type') === DiscountType::Fixed->value || $get('type') === DiscountType::Fixed)
                        ->helperText('IVA incluido. Nunca supera el total de los productos.'),
                ]),
            Section::make('2. Cuándo y cuántas veces')
                ->columns(2)
                ->schema([
                    MoneyInput::make('min_subtotal_cents')->label('Compra mínima')->default(0)
                        ->helperText('Importe de los productos (IVA incluido) a partir del cual vale. 0 = sin mínimo.'),
                    Toggle::make('is_active')->label('Activado')->default(true)
                        ->helperText('Desactívalo para pausarlo sin borrarlo.'),
                    DateTimePicker::make('starts_at')->label('Empieza')->seconds(false)->native(false)
                        ->helperText('Vacío = ya.'),
                    DateTimePicker::make('ends_at')->label('Termina')->seconds(false)->native(false)->after('starts_at')
                        ->helperText('Vacío = sin fecha final.'),
                    TextInput::make('usage_limit')->label('Usos en total')->numeric()->integer()->minValue(1)
                        ->helperText('Vacío = sin límite. Un pedido cancelado devuelve el uso.'),
                    TextInput::make('per_customer_limit')->label('Usos por cliente')->numeric()->integer()->minValue(1)
                        ->helperText('Se cuenta por correo electrónico. Vacío = sin límite.'),
                ]),
            Section::make('3. Opciones (opcional)')
                ->columns(2)
                ->schema([
                    Select::make('category_ids')->label('Solo para estas categorías')
                        ->multiple()->searchable()->preload()
                        ->options(fn () => Category::query()->orderBy('name')->pluck('name', 'id')->all())
                        ->helperText('Rebajas por categoría: el descuento solo cuenta los productos de estas categorías (y sus subcategorías). Vacío = toda la tienda.')
                        ->columnSpanFull(),
                    Toggle::make('abandoned_cart_offer')->label('Ofrecerlo en el correo de cesta abandonada')
                        ->helperText('Solo para cupones con código. Si marcas varios, se usa el primero que esté activo.')
                        ->columnSpanFull(),
                ]),
        ]);
    }

    /** Keeps only the value that belongs to the chosen type. @param  array<string, mixed>  $data */
    public static function normalize(array $data): array
    {
        $type = $data['type'] instanceof DiscountType ? $data['type'] : DiscountType::from($data['type']);

        if ($type !== DiscountType::Percent) {
            $data['percent'] = null;
        }
        if ($type !== DiscountType::Fixed) {
            $data['amount_cents'] = null;
        }
        $data['min_subtotal_cents'] = (int) ($data['min_subtotal_cents'] ?? 0);
        $data['category_ids'] = array_values(array_map('intval', (array) ($data['category_ids'] ?? []))) ?: null;
        // The e-mail can only offer a code the customer can type.
        if (blank($data['code'] ?? null)) {
            $data['abandoned_cart_offer'] = false;
        }

        return $data;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')->label('Descuento')->searchable()
                    ->description(fn (Discount $record) => $record->code ? 'Cupón · '.$record->code : 'Automático'),
                TextColumn::make('type')->label('Tipo')->badge()->color('gray'),
                TextColumn::make('value')->label('Valor')->state(fn (Discount $record) => $record->valueLabel()),
                TextColumn::make('state')->label('Estado')->badge()
                    ->state(fn (Discount $record) => $record->stateLabel())
                    ->color(fn (string $state) => match ($state) {
                        'En curso' => 'success',
                        'Programado' => 'info',
                        'Agotado' => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('times_used')->label('Usos')
                    ->formatStateUsing(fn ($state, Discount $record) => $record->usage_limit ? "{$state} / {$record->usage_limit}" : (string) $state)
                    ->alignEnd(),
                TextColumn::make('ends_at')->label('Termina')->dateTime('d/m/Y H:i')->placeholder('Sin fecha')->sortable(),
            ])
            ->filters([TrashedFilter::make()->label('Papelera')])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->label('Enviar a la papelera'),
                RestoreAction::make(),
            ])
            ->emptyStateHeading('Sin cupones ni descuentos')
            ->emptyStateDescription('Crea un cupón (código que escribe el cliente) o un descuento automático (se aplica solo en la cesta).');
    }

    /** @return Builder<Discount> */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDiscounts::route('/'),
            'create' => CreateDiscount::route('/create'),
            'edit' => EditDiscount::route('/{record}/edit'),
        ];
    }
}
