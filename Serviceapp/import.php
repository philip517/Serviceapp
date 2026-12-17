<?php
session_start();
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: index.php');
    exit;
}

$autoload = __DIR__ . '/vendor/autoload.php';
if (!is_file($autoload)) {
    http_response_code(500);
    exit('Spreadsheet support is not installed. Run composer install in the application directory.');
}
require $autoload;
require __DIR__ . '/import_helpers.php';

if (empty($_SESSION['import_csrf'])) {
    $_SESSION['import_csrf'] = bin2hex(random_bytes(32));
}
$error = '';
$report = $_SESSION['import_report'] ?? null;
unset($_SESSION['import_report']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf']) || !is_string($_POST['csrf']) || !hash_equals($_SESSION['import_csrf'], $_POST['csrf'])) {
        http_response_code(403);
        exit('Invalid request token. Reload the page and try again.');
    }
    if (($_POST['action'] ?? '') === 'upload') {
        unset($_SESSION['import_workbook']);
        $file = $_FILES['workbook'] ?? null;
        if (!$file || $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            $error = 'Upload failed. Select an Excel file within the server upload limit and try again.';
        } elseif ($file['size'] > 5 * 1024 * 1024) {
            $error = 'The Excel file must be no larger than 5 MB.';
        } else {
            try {
                $_SESSION['import_workbook'] = readImportWorkbook($file['tmp_name']);
            } catch (Throwable $e) {
                error_log('Excel upload failed: ' . $e->getMessage());
                $error = $e instanceof RuntimeException ? $e->getMessage() : 'Unable to read the Excel file. Check that it is a valid XLS or XLSX workbook.';
            }
        }
    } elseif (($_POST['action'] ?? '') === 'import') {
        $workbook = $_SESSION['import_workbook'] ?? null;
        if (!$workbook) {
            $error = 'Upload a workbook before importing.';
        } else {
            try {
                $mapping = validateImportMapping(is_array($_POST['mapping'] ?? null) ? $_POST['mapping'] : [], count($workbook['headers']));
                mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
                require __DIR__ . '/config/conn.php';
                if (!$conn) {
                    throw new RuntimeException('Unable to connect to the database.');
                }
                $report = ['imported' => 0, 'errors' => []];
                foreach ($workbook['rows'] as $rowNumber => $row) {
                    try {
                        importServiceRow($conn, $row, $mapping);
                        $report['imported']++;
                    } catch (InvalidArgumentException $e) {
                        $report['errors'][] = "Row $rowNumber: " . $e->getMessage();
                    } catch (mysqli_sql_exception $e) {
                        error_log("Excel import row $rowNumber failed: " . $e->getMessage());
                        $report['errors'][] = "Row $rowNumber: database error; see the server log for details.";
                    }
                }
                unset($_SESSION['import_workbook']);
                $_SESSION['import_report'] = $report;
                header('Location: import.php');
                exit;
            } catch (InvalidArgumentException $e) {
                $error = $e->getMessage();
            } catch (mysqli_sql_exception $e) {
                error_log('Excel import database connection failed: ' . $e->getMessage());
                $error = 'Unable to connect to the database. See the server log for details.';
            } catch (RuntimeException $e) {
                $error = $e->getMessage();
            }
        }
    } else {
        http_response_code(400);
        $error = 'Unknown import action.';
    }
}
$workbook = $_SESSION['import_workbook'] ?? null;
$fields = [
    'plate' => 'Truck number plate (required)',
    'model' => 'Truck model (required for new trucks)',
    'date' => 'Service date (required)',
    'kilometers' => 'Service kilometers (required)',
    'next_due' => 'Next service kilometers (optional)',
    'jobcard' => 'Jobcard number (required)',
    'mechanic' => 'Mechanic name (optional)',
];
function importEscape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Import Excel services</title>
    <link rel="stylesheet" href="assets/bootstrap/css/bootstrap.min.css">
    <link rel="stylesheet" href="assets/css/Navbar-Centered-Links-icons.css">
</head>
<body style="background: var(--bs-gray-400); padding-top: 110px;">
    <?php include 'nav.php'; ?>
    <main class="container mb-5" style="max-width: 900px;">
        <div class="card"><div class="card-body">
            <h1 class="h3">Import Excel services</h1>
            <p>Upload an XLS or XLSX file (maximum 5 MB). The first row of the first worksheet must contain column headers.</p>
            <?php if ($error !== ''): ?>
                <div class="alert alert-danger" role="alert"><?php echo importEscape($error); ?></div>
            <?php endif; ?>
            <?php if ($report !== null): ?>
                <div class="alert alert-info" role="status">
                    Imported <?php echo (int) $report['imported']; ?> service records; rejected <?php echo count($report['errors']); ?> rows.
                    <?php if ($report['errors']): ?>
                        <ul class="mb-0"><?php foreach ($report['errors'] as $rowError): ?>
                            <li><?php echo importEscape($rowError); ?></li>
                        <?php endforeach; ?></ul>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <form method="post" enctype="multipart/form-data" class="mb-4">
                <input type="hidden" name="csrf" value="<?php echo importEscape($_SESSION['import_csrf']); ?>">
                <input type="hidden" name="action" value="upload">
                <label for="workbook" class="form-label">Excel workbook</label>
                <input id="workbook" type="file" name="workbook" class="form-control mb-2" accept=".xls,.xlsx" required>
                <button class="btn btn-primary" type="submit">Read columns</button>
            </form>
            <?php if ($workbook): ?>
                <h2 class="h5">Map columns from <?php echo importEscape($workbook['sheet']); ?></h2>
                <p><?php echo count($workbook['rows']); ?> non-empty rows found. Choose which sheet column supplies each field; unmapped columns are ignored.</p>
                <p>Dates must be Excel dates or YYYY-MM-DD. Jobcards use YY/NNN or YY/NNNN. New trucks need a FAW or SINO model. Mechanics must already exist. If next service kilometers is blank, 20,000 is added to the service kilometers. Existing truck/jobcard combinations are rejected.</p>
                <form method="post">
                    <input type="hidden" name="csrf" value="<?php echo importEscape($_SESSION['import_csrf']); ?>">
                    <input type="hidden" name="action" value="import">
                    <?php foreach ($fields as $key => $label): ?>
                        <div class="row mb-2 align-items-center">
                            <label class="col-sm-5 col-form-label" for="map-<?php echo $key; ?>"><?php echo importEscape($label); ?></label>
                            <div class="col-sm-7">
                                <select class="form-select" id="map-<?php echo $key; ?>" name="mapping[<?php echo $key; ?>]" <?php echo in_array($key, ['plate', 'date', 'kilometers', 'jobcard'], true) ? 'required' : ''; ?>>
                                    <option value="">Do not import</option>
                                    <?php foreach ($workbook['headers'] as $index => $header): ?>
                                        <option value="<?php echo $index; ?>" <?php echo (($_POST['mapping'][$key] ?? '') === (string) $index) ? 'selected' : ''; ?>><?php echo importEscape($header); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    <button class="btn btn-success mt-3" type="submit">Import services</button>
                </form>
            <?php endif; ?>
        </div></div>
    </main>
    <script src="assets/bootstrap/js/bootstrap.min.js"></script>
</body>
</html>
