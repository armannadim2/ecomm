<?php

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\Category;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Color;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Excel template for the product bulk import (CAT-10).
 *
 * Sheet 1 "Productos": the headers the importer recognises (the same as the CSV export) plus example rows.
 * Sheet 2 "Instrucciones": what each column means, and how to import the file.
 * Sheet 3 "Listas": the real categories and brands of the shop and the accepted VAT values.
 *
 * The importer reads CSV, so the staff member fills in the template in Excel, saves it as
 * "CSV UTF-8 (delimitado por comas)" and uploads it with "Importar CSV".
 */
class BuildProductImportTemplate
{
    /** @var list<array{0: string, 1: string, 2: string, 3: string}> header, required, description, example */
    public const COLUMNS = [
        ['sku', 'Sí', 'Referencia única de la variante (una fila = una variante). Si ya existe, se actualiza; si no, se crea. No la dejes vacía.', 'CAM-M-AZUL'],
        ['producto', 'Sí, en referencias nuevas', 'Nombre del producto. Las filas con el mismo nombre son variantes del mismo producto. Los productos nuevos se crean como borrador.', 'Camiseta básica'],
        ['variante', 'No', 'Nombre de la variante (talla, color…). Si el producto solo tiene una, déjalo vacío.', 'M / Azul'],
        ['precio', 'Sí, en referencias nuevas', 'Precio de venta en euros, IVA incluido. Escribe 12,50 o 12.50, sin el símbolo €.', '12,50'],
        ['precio_anterior', 'No', 'Precio antes de la oferta, en euros. Debe ser mayor que el precio actual.', '15,00'],
        ['stock', 'No', 'Unidades en tienda (número entero). En variantes que ya existen, el stock pasa a este valor y queda anotado como «Importación CSV».', '10'],
        ['ean', 'No', 'Código de barras. Escríbelo como texto para que Excel no lo convierta en 8,41E+12.', '8410000000017'],
        ['peso', 'No', 'Peso en gramos (número entero).', '250'],
        ['categorias', 'No', 'Nombres de categorías separados por «|» (hoja Listas). La categoría debe existir ya en Catálogo → Categorías.', 'Camisetas|Ropa'],
        ['marca', 'No', 'Marca. Si no existe, se crea.', ''],
        ['descripcion_corta', 'No', 'Resumen de una o dos frases (máximo 500 caracteres).', 'Algodón 100 % de corte clásico'],
        ['descripcion', 'No', 'Descripción completa (máximo 20.000 caracteres).', ''],
        ['iva', 'No', 'general (21 %), reducido (10 %) o superreducido (4 %). Admitidos: general, reduced, super_reduced, 21, 10, 4. Vacío = no se cambia (los nuevos usan el general).', 'general'],
        ['publicar', 'No', '«sí» publica el producto si está listo para vender (precio, categoría…). «no» o vacío lo deja como borrador.', 'no'],
    ];

    /** @return list<list<string|int>> */
    private function exampleRows(string $category): array
    {
        return [
            ['EJEMPLO-CAM-S', 'Producto de ejemplo (bórralo)', 'S', '12,50', '15,00', 10, '8410000000017', 250, $category, '', 'Fila de ejemplo: bórrala antes de importar.', '', 'general', 'no'],
            ['EJEMPLO-CAM-M', 'Producto de ejemplo (bórralo)', 'M', '12,50', '', 5, '', 250, $category, '', '', '', '', 'no'],
            ['EJEMPLO-TAZA', 'Otro producto de ejemplo (bórralo)', '', '4,95', '', 20, '', 300, $category, '', '', '', 'general', 'no'],
        ];
    }

    /** Writes the .xlsx file to `$path`. */
    public function handle(string $path): string
    {
        $categories = Category::query()->orderBy('name')->pluck('name')->all();
        $brands = Brand::query()->orderBy('name')->pluck('name')->all();

        $options = new Options;
        $options->setColumnWidth(18, 1);
        $options->setColumnWidth(30, 2);
        $options->setColumnWidth(14, 3, 8);
        $options->setColumnWidth(28, 9);
        $options->setColumnWidth(24, 10, 14);

        $writer = new Writer($options);
        $writer->openToFile($path);

        $header = (new Style)->setFontBold()->setFontColor(Color::WHITE)->setBackgroundColor('1D3557');
        $bold = (new Style)->setFontBold();
        $wrap = (new Style)->setShouldWrapText();
        $note = (new Style)->setFontItalic()->setFontColor('4A5B76');

        // 1. The sheet staff fill in. Text columns are written as text so Excel keeps SKUs and EANs as they are.
        $writer->getCurrentSheet()->setName('Productos');
        $writer->addRow(new Row(array_map(fn (array $c) => Cell::fromValue($c[0], $header), self::COLUMNS)));
        foreach ($this->exampleRows($categories[0] ?? 'Categoría') as $values) {
            $writer->addRow(Row::fromValues($values));
        }

        // 2. Instructions.
        $writer->addNewSheetAndMakeItCurrent()->setName('Instrucciones');
        $writer->addRow(Row::fromValues(['Cómo importar productos en bloque'], $bold));
        foreach ([
            '1. En la hoja «Productos» escribe una fila por variante. No cambies los títulos de la primera fila.',
            '2. Borra las filas de ejemplo (referencias que empiezan por EJEMPLO).',
            '3. Guarda con Archivo → Guardar como → «CSV UTF-8 (delimitado por comas)». Solo se guarda la hoja «Productos».',
            '4. En el panel: Catálogo → Productos → «Importar CSV», elige el archivo y pulsa Importar.',
            '5. Los productos nuevos quedan como borrador salvo que pongas «sí» en la columna publicar. Si hay errores, se descarga un archivo con el motivo de cada fila.',
            '6. ¿Quieres editar lo que ya tienes? Pulsa «Exportar CSV», cambia lo que necesites y vuelve a importar el archivo: las referencias existentes se actualizan.',
        ] as $line) {
            $writer->addRow(Row::fromValues([$line]));
        }
        $writer->addRow(Row::fromValues(['']));
        $writer->addRow(new Row([Cell::fromValue('Columna', $bold), Cell::fromValue('¿Obligatoria?', $bold), Cell::fromValue('Qué poner', $bold), Cell::fromValue('Ejemplo', $bold)]));
        foreach (self::COLUMNS as [$name, $required, $description, $example]) {
            $writer->addRow(new Row([Cell::fromValue($name, $bold), Cell::fromValue($required), Cell::fromValue($description, $wrap), Cell::fromValue($example)]));
        }

        // 3. Real values to copy from.
        $writer->addNewSheetAndMakeItCurrent()->setName('Listas');
        $writer->addRow(new Row([Cell::fromValue('Categorías de la tienda', $bold), Cell::fromValue('Marcas de la tienda', $bold), Cell::fromValue('IVA (columna iva)', $bold), Cell::fromValue('Publicar', $bold)]));
        $vat = ['general (21 %)', 'reduced (10 %)', 'super_reduced (4 %)'];
        $publish = ['sí', 'no'];
        $rows = max(count($categories), count($brands), count($vat), count($publish));
        for ($i = 0; $i < $rows; $i++) {
            $writer->addRow(Row::fromValues([$categories[$i] ?? '', $brands[$i] ?? '', $vat[$i] ?? '', $publish[$i] ?? '']));
        }
        if ($categories === []) {
            $writer->addRow(new Row([Cell::fromValue('Todavía no hay categorías: créalas en Catálogo → Categorías.', $note)]));
        }

        $writer->close();

        return $path;
    }
}
