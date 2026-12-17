<?php

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;

function readImportWorkbook(string $path): array
{
    $type = IOFactory::identify($path, [IOFactory::READER_XLS, IOFactory::READER_XLSX]);
    if ($type === IOFactory::READER_XLSX) {
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException('Unable to open the XLSX workbook.');
        }
        $expandedSize = 0;
        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = $zip->statIndex($i);
                if ($entry === false) {
                    throw new RuntimeException('Unable to inspect the XLSX workbook.');
                }
                $expandedSize += $entry['size'];
                if ($expandedSize > 50 * 1024 * 1024) {
                    throw new RuntimeException('The expanded XLSX workbook must be no larger than 50 MB.');
                }
            }
        } finally {
            $zip->close();
        }
    }
    $reader = IOFactory::createReader($type);
    $info = $reader->listWorksheetInfo($path);
    if (!$info || $info[0]['totalRows'] < 2 || $info[0]['totalRows'] > 5001 || $info[0]['totalColumns'] > 100) {
        throw new RuntimeException('The first worksheet must have a header, at least one data row, at most 5,000 data rows and at most 100 columns.');
    }

    $reader->setLoadSheetsOnly($info[0]['worksheetName']);
    $book = $reader->load($path);
    $sheet = $book->getActiveSheet();
    $headers = [];
    $rows = [];
    $totalBytes = 0;
    for ($row = 1; $row <= $info[0]['totalRows']; $row++) {
        $values = [];
        $hasData = false;
        for ($col = 1; $col <= $info[0]['totalColumns']; $col++) {
            $coordinate = Coordinate::stringFromColumnIndex($col) . $row;
            $value = '';
            if ($sheet->cellExists($coordinate)) {
                $cell = $sheet->getCell($coordinate);
                $raw = $cell->getValue();
                if ($cell->isFormula()) {
                    $value = null;
                } elseif (is_numeric($raw) && Date::isDateTime($cell)) {
                    $value = Date::excelToDateTimeObject((float) $raw)->format('Y-m-d');
                } else {
                    $value = trim((string) $raw);
                }
                if ($value !== null && strlen($value) > 500) {
                    throw new RuntimeException("Cell $coordinate exceeds 500 characters.");
                }
                $totalBytes += strlen($value ?? '');
                if ($totalBytes > 5 * 1024 * 1024) {
                    throw new RuntimeException('The worksheet contains more than 5 MB of cell text.');
                }
            }
            if ($value !== '') {
                $hasData = true;
            }
            $values[] = $value;
        }
        if ($row === 1) {
            foreach ($values as $index => $value) {
                if ($value === null) {
                    throw new RuntimeException('Column headers cannot contain formulas.');
                }
                $headers[] = Coordinate::stringFromColumnIndex($index + 1) . ': ' . ($value === '' ? '(empty header)' : $value);
            }
        } elseif ($hasData) {
            $rows[$row] = $values;
        }
    }
    $book->disconnectWorksheets();
    if (!$rows) {
        throw new RuntimeException('The first worksheet has no data rows.');
    }
    return ['sheet' => $info[0]['worksheetName'], 'headers' => $headers, 'rows' => $rows];
}

function validateImportMapping(array $mapping, int $columnCount): array
{
    $fields = ['plate', 'model', 'date', 'kilometers', 'next_due', 'jobcard', 'mechanic'];
    $required = ['plate', 'date', 'kilometers', 'jobcard'];
    $result = [];
    foreach ($fields as $field) {
        $value = $mapping[$field] ?? '';
        if (!is_string($value) || ($value !== '' && (!ctype_digit($value) || (int) $value >= $columnCount))) {
            throw new InvalidArgumentException('Invalid column mapping.');
        }
        if ($value === '' && in_array($field, $required, true)) {
            throw new InvalidArgumentException('Map all required fields before importing.');
        }
        if ($value !== '') {
            $result[$field] = (int) $value;
        }
    }
    if (count($result) !== count(array_unique($result))) {
        throw new InvalidArgumentException('Each field must use a different column.');
    }
    return $result;
}

function importServiceRow(mysqli $conn, array $row, array $mapping): void
{
    $values = [];
    foreach ($mapping as $field => $column) {
        if (!array_key_exists($column, $row) || $row[$column] === null) {
            throw new InvalidArgumentException("The $field cell contains a formula or is missing; use a value instead.");
        }
        $values[$field] = trim($row[$column]);
    }
    $plate = strtoupper($values['plate']);
    $model = strtolower($values['model'] ?? '');
    $date = $values['date'];
    $jobcard = $values['jobcard'];
    $mechanic = $values['mechanic'] ?? '';
    $kilometers = $values['kilometers'];
    $nextDue = $values['next_due'] ?? '';
    $parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if ($plate === '' || mb_strlen($plate) > 20) {
        throw new InvalidArgumentException('Number plate is required and must be at most 20 characters.');
    }
    if (!$parsedDate || $parsedDate->format('Y-m-d') !== $date) {
        throw new InvalidArgumentException('Service date must be a valid Excel date or YYYY-MM-DD.');
    }
    if (!preg_match('/^[0-9]{2}\/[0-9]{1,4}$/', $jobcard)) {
        throw new InvalidArgumentException('Jobcard must use the format YY/NNN or YY/NNNN.');
    }
    if (!ctype_digit($kilometers) || (float) $kilometers > 2147463647) {
        throw new InvalidArgumentException('Service kilometers must be a non-negative whole number no greater than 2147463647.');
    }
    if ($nextDue !== '' && (!ctype_digit($nextDue) || (float) $nextDue > 2147483647)) {
        throw new InvalidArgumentException('Next service kilometers must be a non-negative whole number no greater than 2147483647.');
    }
    $kilometers = (int) $kilometers;
    $nextDue = $nextDue === '' ? $kilometers + 20000 : (int) $nextDue;
    $mechanicId = null;

    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare('SELECT truck_id FROM trucks WHERE number_plate = ? FOR UPDATE');
        $stmt->bind_param('s', $plate);
        $stmt->execute();
        $truck = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$truck) {
            if (!preg_match('/^[A-Z]{3}\d{3,4}$/', $plate) || !in_array($model, ['faw', 'sino'], true)) {
                throw new InvalidArgumentException('New trucks need a plate of three letters and three or four digits, and a model of FAW or SINO.');
            }
            $stmt = $conn->prepare('INSERT INTO trucks (number_plate, model) VALUES (?, ?)');
            $stmt->bind_param('ss', $plate, $model);
            $stmt->execute();
            $truckId = $conn->insert_id;
            $stmt->close();
        } else {
            $truckId = (int) $truck['truck_id'];
        }
        if ($mechanic !== '') {
            $stmt = $conn->prepare('SELECT mechanic_id FROM mechanic WHERE mechanic_name = ? LIMIT 2');
            $stmt->bind_param('s', $mechanic);
            $stmt->execute();
            $matches = $stmt->get_result();
            if ($matches->num_rows !== 1) {
                throw new InvalidArgumentException('Mechanic name must match exactly one existing mechanic.');
            }
            $mechanicId = (int) $matches->fetch_assoc()['mechanic_id'];
            $stmt->close();
        }
        $stmt = $conn->prepare('SELECT service_id FROM service_records WHERE truck_id = ? AND jobcard_number = ? LIMIT 1');
        $stmt->bind_param('is', $truckId, $jobcard);
        $stmt->execute();
        $duplicate = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        if ($duplicate) {
            throw new InvalidArgumentException('This truck already has a service record with that jobcard.');
        }
        $stmt = $conn->prepare('INSERT INTO service_records (truck_id, service_date, service_kilometers, next_due_kilometers, jobcard_number, created_by) VALUES (?, ?, ?, ?, ?, ?)');
        $stmt->bind_param('isiisi', $truckId, $date, $kilometers, $nextDue, $jobcard, $mechanicId);
        $stmt->execute();
        $stmt->close();
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
}
