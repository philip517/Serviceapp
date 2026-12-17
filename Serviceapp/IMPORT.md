# Importing service records

Run `composer install` in the application directory before using the import. The
PHP extensions required by PhpSpreadsheet must be enabled.

Open **More > Import Excel**, upload an XLS or XLSX workbook, and map the first
worksheet's header columns to service fields. The first row contains headers;
up to 5,000 data rows and 100 columns are supported (maximum file size 5 MB).
The worksheet may contain at most 5 MB of cell text, and an expanded XLSX
archive may be at most 50 MB. Unmapped columns are ignored. Formula cells
cannot be imported.

Map the truck number plate, service date, service kilometers, and jobcard.
Dates must be Excel date cells or text in `YYYY-MM-DD` format; jobcards should
be stored as text and use the same `YY/NNN` or `YY/NNNN` format as the service entry form. Existing
trucks are matched by plate. A new truck requires a model column containing
`FAW` or `SINO` and a plate of three letters followed by three or four digits.
An optional mechanic name must match one existing mechanic. If next service
kilometers is not mapped or is blank, it defaults to service kilometers plus
20,000.

Each valid row is imported separately, including multiple services for the
same truck. Existing truck/jobcard combinations and invalid rows are rejected
and reported with their spreadsheet row numbers; other rows still import.
Imported entries appear in the service log and the individual truck's history.

To run the focused import test, use `php tests/import_test.php`. It uses
connection-local temporary tables in the `test` database (XAMPP root defaults);
set `IMPORT_TEST_HOST`, `IMPORT_TEST_USER`, `IMPORT_TEST_PASSWORD`, and
`IMPORT_TEST_DB` to use another test connection.
