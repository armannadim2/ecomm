<?php

use App\Domain\Catalog\Actions\BuildProductImportTemplate;
use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Staff\Models\Staff;
use App\Filament\Imports\ProductImporter;
use App\Filament\Resources\Products\Pages\ListProducts;
use Filament\Actions\Imports\ImportColumn;
use Filament\Actions\Imports\Models\Import;
use Filament\Facades\Filament;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader;

use function Pest\Laravel\actingAs;

/** Reads every sheet of the template: sheet name => list of rows (each a list of cell values). */
function readTemplate(string $path): array
{
    $reader = new Reader;
    $reader->open($path);
    $sheets = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $sheets[$sheet->getName()][] = $row->toArray();
        }
    }
    $reader->close();

    return $sheets;
}

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    $this->path = tempnam(sys_get_temp_dir(), 'tpl-');
});

afterEach(fn () => @unlink($this->path));

it('builds an Excel file with the products, instructions and lists sheets', function () {
    Category::factory()->create(['name' => 'Cocina']);
    Category::factory()->create(['name' => 'Baño']);
    Brand::factory()->create(['name' => 'Marca Uno']);

    app(BuildProductImportTemplate::class)->handle($this->path);
    $sheets = readTemplate($this->path);

    expect(array_keys($sheets))->toBe(['Productos', 'Instrucciones', 'Listas'])
        ->and($sheets['Productos'][0])->toBe(array_column(BuildProductImportTemplate::COLUMNS, 0))
        ->and($sheets['Productos'])->toHaveCount(4) // header + 3 examples
        ->and($sheets['Productos'][1][0])->toBe('EJEMPLO-CAM-S')
        ->and($sheets['Productos'][1][8])->toBe('Baño') // a real category, so the examples import cleanly
        ->and(collect($sheets['Listas'])->flatten()->all())->toContain('Cocina', 'Baño', 'Marca Uno', 'general (21 %)')
        ->and(collect($sheets['Instrucciones'])->flatten()->implode(' '))->toContain('Importar CSV', 'sku', 'publicar');
});

it('keeps text columns as text so SKUs and barcodes are not turned into numbers', function () {
    Category::factory()->create(['name' => 'Cocina']);
    app(BuildProductImportTemplate::class)->handle($this->path);

    $row = readTemplate($this->path)['Productos'][1];

    expect($row[6])->toBeString()->toBe('8410000000017')->and($row[3])->toBeString()->toBe('12,50');
});

it('uses headers the importer recognises for every one of its columns', function () {
    $headers = array_column(BuildProductImportTemplate::COLUMNS, 0);

    foreach (ProductImporter::getColumns() as $column) {
        /** @var ImportColumn $column */
        $recognised = array_intersect(array_map('mb_strtolower', [$column->getName(), ...$column->getGuesses()]), $headers);
        expect($recognised)->not->toBeEmpty("{$column->getName()} has no matching template header");
    }
});

it('creates products and variants when the example rows are imported', function () {
    Category::factory()->create(['name' => 'Cocina']);
    actingAs(staffWithRole(Staff::OWNER_ROLE), Staff::GUARD);
    app(BuildProductImportTemplate::class)->handle($this->path);
    $rows = readTemplate($this->path)['Productos'];
    $headers = array_shift($rows);

    $import = Import::query()->create([
        'file_name' => 'plantilla.csv', 'file_path' => 'plantilla.csv', 'importer' => ProductImporter::class,
        'total_rows' => count($rows), 'user_id' => auth()->id(),
    ]);
    // Column map: importer column => template header (matched by the importer's own guesses).
    $map = [];
    foreach (ProductImporter::getColumns() as $column) {
        $map[$column->getName()] = collect($headers)->first(fn ($h) => in_array($h, array_map('mb_strtolower', [$column->getName(), ...$column->getGuesses()]), true));
    }
    foreach ($rows as $values) {
        $importer = new ProductImporter($import, $map, []);
        $importer(array_combine($headers, $values));
    }

    expect(Product::query()->count())->toBe(2)
        ->and(ProductVariant::query()->count())->toBe(3)
        ->and(ProductVariant::query()->where('sku', 'EJEMPLO-CAM-S')->sole())
        ->price_cents->toBe(1250)
        ->compare_at_price_cents->toBe(1500)
        ->stock->toBe(10)
        ->and(Product::query()->where('name', 'Producto de ejemplo (bórralo)')->sole()->variants)->toHaveCount(2);
});

it('offers the template download to staff who can import, and to nobody else', function () {
    actingAs(staffWithRole(Staff::OWNER_ROLE), Staff::GUARD);
    Livewire::test(ListProducts::class)
        ->assertActionVisible('importTemplate')
        ->callAction('importTemplate')
        ->assertFileDownloaded('plantilla-productos.xlsx');

    actingAs(staffWithRole('Almacén'), Staff::GUARD);
    Livewire::test(ListProducts::class)->assertActionHidden('importTemplate');
});
