<?php

// Load the separate public package's fax PDF classes on demand.
spl_autoload_register(static function (string $class): void {
    if (str_contains($class, '\\')) {
        return;
    }
    $root = dirname(__DIR__, 2).'/public/resources';
    switch (strtolower($class)) {
        case 'tcpdf':
        case 'tcpdf_font_data':
        case 'tcpdf_fonts':
        case 'tcpdf_colors':
        case 'tcpdf_images':
        case 'tcpdf_static':
            require_once $root.'/tcpdf/tcpdf.php';
            break;
        case 'fpdi':
        case 'fpdf_tpl':
        case 'fpdi_bridge':
            // FPDI selects the PDF engine from the classes already loaded.
            require_once $root.'/tcpdf/tcpdf.php';
            require_once $root.'/fpdi/fpdi.php';
            break;
    }
});
