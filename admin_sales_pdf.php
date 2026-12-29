<?php
// C3: Print Sales Report (PDF)

//Guard
require_once '_guards.php';
Guard::adminOnly();

require_once 'models/SalesReportPdf.php';

$filter = SalesFilter::fromQuery($_GET);
$reportPage = 'admin_sales.php?'.http_build_query($filter->toQuery());

if ($filter->error) {
    flashMessage('sales_pdf', 'No PDF was created. Please check the filter and try again.', FLASH_ERROR);
    redirect($reportPage);
}

try {
    $report = Sales::getReport($filter);

    if (!$report['rows']) {
        flashMessage('sales_pdf', 'There are no sales to print, so no PDF was created.', FLASH_ERROR);
        redirect($reportPage);
    }

    // The database clock also stamps the orders, so the printed time matches them
    $printedAt = $connection->query("SELECT DATE_FORMAT(NOW(), '%Y-%m-%d %H:%i')")->fetchColumn();
    $pdf = SalesReportPdf::create($report, $filter->describe(), $printedAt);
} catch (Throwable $e) {
    error_log('Sales report PDF failed: '.$e->getMessage());
    flashMessage('sales_pdf', 'The PDF could not be created. Please try again.', FLASH_ERROR);
    redirect($reportPage);
}

header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="sales-report.pdf"');
header('Content-Length: '.strlen($pdf));
header('Cache-Control: no-store');
echo $pdf;
