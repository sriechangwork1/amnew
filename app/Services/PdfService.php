<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\View;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/** Renders a views/pdf/* template to PDF with a Thai font. */
final class PdfService
{
    /** @param string $module  key in config/modules.php, for the colours @param array<string, mixed> $data */
    public static function render(string $module, string $template, array $data, string $title, bool $landscape = false): string
    {
        ob_start();
        try {
            View::render($template, $data + ['colors' => config("modules.{$module}.colors")], '');
        } finally {
            $html = (string) ob_get_clean();
        }
        $tmp = dirname(__DIR__, 2) . '/storage/tmp';
        if (!is_dir($tmp)) {
            mkdir($tmp, 0750, true);
        }
        $mpdf = new Mpdf([
            'mode' => 'utf-8', 'format' => $landscape ? 'A4-L' : 'A4', 'default_font' => 'garuda', 'default_font_size' => 11,
            'margin_left' => $landscape ? 12 : 22, 'margin_right' => $landscape ? 12 : 18, 'margin_top' => 15, 'margin_bottom' => 15,
            'tempDir' => $tmp,
        ]);
        $mpdf->SetTitle($title);
        $mpdf->SetAuthor((string) config('app.office'));
        if ($landscape) {
            $mpdf->SetFooter('พิมพ์เมื่อ ' . fmt_datetime(date('Y-m-d H:i:s')) . '||หน้า {PAGENO}/{nbpg}');
        }
        $mpdf->WriteHTML($html);
        return (string) $mpdf->Output('', Destination::STRING_RETURN);
    }

    /** Render and send as a download. @param array<string, mixed> $data */
    public static function download(string $module, string $template, array $data, string $title, string $filename): never
    {
        $pdf = self::render($module, $template, $data, $title, landscape: true);
        header('Content-Type: application/pdf');
        header('Content-Length: ' . strlen($pdf));
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        echo $pdf;
        exit;
    }
}
