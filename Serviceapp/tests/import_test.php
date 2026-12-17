<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../import_helpers.php';

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

function checkImport(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function expectInvalid(callable $action, string $message): void
{
    try {
        $action();
    } catch (InvalidArgumentException $e) {
        return;
    }
    throw new RuntimeException($message);
}

$spreadsheet = new Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->fromArray([
    ['Plate', 'Model', 'Date', 'KM', 'Next KM', 'Jobcard', 'Mechanic', 'Ignored'],
    ['BBC2020', 'sino', Date::PHPToExcel(new DateTimeImmutable('2024-01-15')), 12000, '', '26/107', '', 'extra'],
    ['BBC2020', 'sino', '2024-02-15', 18000, 38000, '26/108', '', 'extra'],
    ['BBC2020', 'sino', '2024-03-15', 20000, '', '26/108', '', 'duplicate'],
    ['BBA2010', 'faw', '2024-04-15', 22000, '', '26/109', 'Unknown', 'invalid mechanic'],
    ['BBC2020', 'sino', '2024-05-15', '=1+2', '', '26/110', '', 'formula'],
]);
$sheet->getStyle('C2')->getNumberFormat()->setFormatCode('yyyy-mm-dd');
$temp = tempnam(sys_get_temp_dir(), 'service-import-test-');
try {
    foreach (['Xlsx', 'Xls'] as $type) {
        IOFactory::createWriter($spreadsheet, $type)->save($temp);
        $workbook = readImportWorkbook($temp);
        checkImport(count($workbook['headers']) === 8 && count($workbook['rows']) === 5, "$type workbook dimensions");
        checkImport($workbook['rows'][2][2] === '2024-01-15', "$type Excel date");
        checkImport($workbook['rows'][6][3] === null, "$type formula detection");
    }
} finally {
    unlink($temp);
    $spreadsheet->disconnectWorksheets();
}

$mapping = validateImportMapping([
    'plate' => '0', 'model' => '1', 'date' => '2', 'kilometers' => '3',
    'next_due' => '4', 'jobcard' => '5', 'mechanic' => '6',
], 8);
expectInvalid(function () {
    validateImportMapping(['plate' => '0', 'date' => '0', 'kilometers' => '2', 'jobcard' => '3'], 8);
}, 'Duplicate mapping should be rejected');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$conn = new mysqli(
    getenv('IMPORT_TEST_HOST') ?: '127.0.0.1',
    getenv('IMPORT_TEST_USER') ?: 'root',
    getenv('IMPORT_TEST_PASSWORD') ?: '',
    getenv('IMPORT_TEST_DB') ?: 'test'
);
$conn->set_charset('utf8mb4');
$conn->query('CREATE TEMPORARY TABLE trucks (truck_id INT AUTO_INCREMENT PRIMARY KEY, number_plate VARCHAR(20) UNIQUE NOT NULL, model VARCHAR(100) NOT NULL) ENGINE=InnoDB');
$conn->query('CREATE TEMPORARY TABLE mechanic (mechanic_id INT AUTO_INCREMENT PRIMARY KEY, mechanic_name VARCHAR(255) NOT NULL) ENGINE=InnoDB');
$conn->query('CREATE TEMPORARY TABLE service_records (service_id INT AUTO_INCREMENT PRIMARY KEY, truck_id INT NOT NULL, service_date DATE NOT NULL, service_kilometers INT NOT NULL, next_due_kilometers INT NOT NULL, jobcard_number VARCHAR(100) NOT NULL, created_by INT NULL) ENGINE=InnoDB');
$conn->query("INSERT INTO mechanic (mechanic_name) VALUES ('Test Mechanic')");

importServiceRow($conn, $workbook['rows'][2], $mapping);
importServiceRow($conn, $workbook['rows'][3], $mapping);
expectInvalid(function () use ($conn, $workbook, $mapping) {
    importServiceRow($conn, $workbook['rows'][4], $mapping);
}, 'Duplicate jobcard should be rejected');
expectInvalid(function () use ($conn, $workbook, $mapping) {
    importServiceRow($conn, $workbook['rows'][5], $mapping);
}, 'Unknown mechanic should be rejected');
expectInvalid(function () use ($conn, $workbook, $mapping) {
    importServiceRow($conn, $workbook['rows'][6], $mapping);
}, 'Formula should be rejected');
$existing = ['BBC2020', '', '2024-06-15', '25000', '', '26/111', 'Test Mechanic', ''];
importServiceRow($conn, $existing, $mapping);
expectInvalid(function () use ($conn, $existing, $mapping) {
    $existing[2] = '2024-02-30';
    importServiceRow($conn, $existing, $mapping);
}, 'Invalid date should be rejected');

$trucks = $conn->query('SELECT truck_id, number_plate FROM trucks')->fetch_all(MYSQLI_ASSOC);
$services = $conn->query('SELECT truck_id, next_due_kilometers, created_by FROM service_records ORDER BY service_id')->fetch_all(MYSQLI_ASSOC);
checkImport(count($trucks) === 1 && $trucks[0]['number_plate'] === 'BBC2020', 'Failed row must not create a truck');
checkImport(count($services) === 3 && $services[0]['truck_id'] === $services[1]['truck_id'] && $services[1]['truck_id'] === $services[2]['truck_id'], 'Services must belong to the same truck');
checkImport((int) $services[0]['next_due_kilometers'] === 32000 && (int) $services[1]['next_due_kilometers'] === 38000, 'Default and mapped next service kilometers');
checkImport($services[0]['created_by'] === null, 'Optional mechanic must be null');
checkImport((int) $services[2]['created_by'] === 1, 'Existing mechanic must be linked');
echo "Import tests passed.\n";
