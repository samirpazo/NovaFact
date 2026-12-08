<?php

namespace App\Services\Facturacion;

use Dompdf\Canvas;
use Dompdf\Dompdf;
use Dompdf\Frame;
use Dompdf\Options;

final class DocumentPdfLayout
{
    public static function render(string $html, Options $options, int $columns): string
    {
        $layout = self::measure($html, $options);
        if ($layout['itemsPage'] !== $layout['endPage'] && str_contains($html, 'id="last-item"')) {
            $withLastItem = str_replace('id="last-item"', 'id="last-item" style="page-break-before: always"', $html);
            $candidate = self::measure($withLastItem, $options);
            if ($candidate['itemsPage'] === $candidate['endPage']
                && $candidate['pdf']->getCanvas()->get_page_count() <= $layout['pdf']->getCanvas()->get_page_count()) {
                $html = $withLastItem;
                $layout = $candidate;
            }
        }

        $pdf = $layout['pdf'];
        if ($layout['endY'] === null || $layout['itemsPage'] !== $layout['endPage']) {
            return $pdf->output();
        }

        // Match the shared @page bottom margin and leave room for table rounding.
        $fill = (int) floor($pdf->getCanvas()->get_height() - 8 * 72 / 25.4 - $layout['endY'] - 3);
        if ($fill <= 0) {
            return $pdf->output();
        }

        $cells = str_repeat('<td style="height:'.$fill.'pt;padding:0"></td>', $columns);
        $padded = self::measure(str_replace('<!-- items-fill -->', '<tr>'.$cells.'</tr>', $html), $options);

        return $padded['itemsPage'] === $padded['endPage']
            && $padded['pdf']->getCanvas()->get_page_count() === $pdf->getCanvas()->get_page_count()
            ? $padded['pdf']->output()
            : $pdf->output();
    }

    private static function measure(string $html, Options $options): array
    {
        $itemsPage = null;
        $endPage = null;
        $endY = null;
        $pdf = new Dompdf($options);
        $pdf->setPaper('A4');
        $pdf->setCallbacks([[
            'event' => 'end_frame',
            'f' => static function (Frame $frame, Canvas $canvas) use (&$itemsPage, &$endPage, &$endY): void {
                $node = $frame->get_node();
                if (! $node instanceof \DOMElement) {
                    return;
                }
                if ($node->getAttribute('id') === 'items-end') {
                    $itemsPage = $canvas->get_page_number();
                }
                if ($node->getAttribute('id') === 'document-end') {
                    $endPage = $canvas->get_page_number();
                    $endY = $frame->get_position('y');
                }
            },
        ]]);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->render();

        return compact('pdf', 'itemsPage', 'endPage', 'endY');
    }
}
