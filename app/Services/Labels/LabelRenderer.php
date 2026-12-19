<?php

namespace App\Services\Labels;

use App\Enums\LabelType;
use Illuminate\Support\Facades\View;

/**
 * Renders labels as ZPL for thermal printers, and as HTML for the browser fallback (print from the page, no
 * printer driver). PDF output needs a package decision and is not built here.
 */
class LabelRenderer
{
    /**
     * @param  array{title?: ?string, barcode?: ?string, lines?: list<string>}  $fields
     */
    public function zpl(LabelType $type, array $fields, int $copies = 1): string
    {
        $title = $this->clean($fields['title'] ?? $type->getLabel());
        $barcode = $this->clean($fields['barcode'] ?? '');
        $lines = array_map(fn (string $line): string => $this->clean($line), $fields['lines'] ?? []);

        $commands = ['^XA', '^PQ'.max(1, $copies), '^CF0,36', "^FO40,40^FD{$title}^FS"];

        if ($barcode !== '') {
            $commands[] = "^FO40,100^BY2^BCN,110,Y,N,N^FD{$barcode}^FS";
        }

        $y = 260;

        foreach ($lines as $line) {
            $commands[] = '^CF0,28';
            $commands[] = "^FO40,{$y}^FD{$line}^FS";
            $y += 40;
        }

        $commands[] = '^XZ';

        return implode("\n", $commands);
    }

    /**
     * @param  array{title?: ?string, barcode?: ?string, lines?: list<string>}  $fields
     */
    public function html(LabelType $type, array $fields, int $copies = 1): string
    {
        return View::make('filament.labels.print', [
            'type' => $type->getLabel(),
            'title' => (string) ($fields['title'] ?? $type->getLabel()),
            'barcode' => (string) ($fields['barcode'] ?? ''),
            'lines' => array_values($fields['lines'] ?? []),
            'copies' => max(1, $copies),
        ])->render();
    }

    /**
     * Printer commands break on ^ and ~ and on line ends, so those are replaced before the text is used.
     */
    private function clean(string $value): string
    {
        return trim(str_replace(['^', '~', "\r", "\n"], ' ', $value));
    }
}
