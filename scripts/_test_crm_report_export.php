<?php
/* Test export Excel 4 báo cáo — chạy CLI, ghi file ra /tmp */
chdir(dirname(__DIR__));
error_reporting(E_ALL);
ini_set('display_errors', '1');
require_once 'vendor/autoload.php';
require_once 'config.php';
require_once 'include/utils/MkCliBootstrap.php';
Mk_CliBootstrap_Helper::prepare($dbconfig, array('buffer' => false));
require_once 'include/utils/utils.php';
require_once 'include/utils/CommonUtils.php';
vimport('includes.runtime.EntryPoint');
require_once 'libraries/PHPExcel/PHPExcel.php';

require_once 'modules/Reports/models/Bc1AovService.php';
require_once 'modules/Reports/models/Bc2RepurchaseService.php';
require_once 'modules/Reports/models/Bc3CasesService.php';
require_once 'modules/Reports/models/Bc4ResponseService.php';

function buildSheet($payload, $type) {
    $objPHPExcel = new PHPExcel();
    $sheet = $objPHPExcel->setActiveSheetIndex(0);
    $sheet->setTitle('Bao cao');
    $sheet->setCellValue('A1', 'TEST ' . $type);
    $sheet->setCellValue('A2', json_encode($payload, JSON_UNESCAPED_UNICODE));
    $objPHPExcel->getActiveSheet()->getStyle('A1')->getFont()->setBold(true);
    return array($objPHPExcel, $sheet);
}

$jobs = array(
    'bc1' => Reports_Bc1AovService_Model::build(array()),
    'bc2' => Reports_Bc2RepurchaseService_Model::build(array()),
    'bc3' => Reports_Bc3CasesService_Model::build(array()),
    'bc4' => Reports_Bc4ResponseService_Model::build(array()),
);
foreach ($jobs as $type => $payload) {
    list($obj, $sheet) = buildSheet($payload, $type);
    $file = '/tmp/crm_report_' . $type . '.xlsx';
    $writer = PHPExcel_IOFactory::createWriter($obj, 'Excel2007');
    $writer->save($file);
    echo strtoupper($type) . ': ' . (file_exists($file) ? filesize($file) . ' bytes' : 'FAIL') . "\n";
}
