<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Filters;
use App\Export\Csv;
use App\Export\Pdf;
use App\Export\Xlsx;
use App\Reports\Builder;

Auth::requireLogin();

$type = (string) ($_GET['report'] ?? 'summary');
if (!isset(Builder::TYPES[$type])) {
    $type = 'summary';
}
$format = (string) ($_GET['format'] ?? 'csv');
if (!in_array($format, ['csv', 'xlsx', 'pdf'], true)) {
    $format = 'csv';
}

$range = Filters::range();
$siteIds = array_key_exists('sites', $_GET) ? Filters::multiSiteIds() : Filters::scopeIds();
$report = Builder::build($type, $siteIds, $range);
$filename = 'pulse-' . $type . '-' . $range->startDate . '-to-' . $range->endDate;

Audit::log('report_exported', 'report', $type, 'Exported ' . $type . ' report as ' . strtoupper($format));

switch ($format) {
    case 'xlsx':
        $data = Xlsx::build($report);
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $filename . '.xlsx"');
        header('Content-Length: ' . strlen($data));
        echo $data;
        break;
    case 'pdf':
        $data = Pdf::build($report);
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $filename . '.pdf"');
        header('Content-Length: ' . strlen($data));
        echo $data;
        break;
    default:
        $data = Csv::build($report);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
        header('Content-Length: ' . strlen($data));
        echo $data;
}
exit;
