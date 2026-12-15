<?php

define('ABSPATH', __DIR__);
function get_post_meta($id, $key, $single) {
    return '{"Jane Doe":"TechOps/Dev"}';
}
function sanitize_textarea_field($value) {
    return trim(strip_tags($value));
}
function sanitize_text_field($value) { return sanitize_textarea_field($value); }
function add_action(...$args) {}
function add_filter(...$args) {}
function get_option($key, $default) { return $default; }

require __DIR__ . '/../as-ms-reporting/functions/terms.php';
require __DIR__ . '/../as-ms-reporting/functions/ms-data-pipeline.php';
require __DIR__ . '/../as-ms-reporting/functions/cpt-meta.php';

function check_import($condition, $message) {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$map = asms_role_map_from_rows(
    ['Jane Doe', ' jane doe ', 'New Person', 'Legacy Person', 'Invalid Role', ''],
    ['Other', 'Director', 'Other', 'Historic Role', 'Unknown', 'Other'],
    ['Legacy Person' => 'Historic Role']
);
check_import($map === ['jane doe' => 'Director', 'New Person' => 'Other', 'Legacy Person' => 'Historic Role'], 'Role repeater did not preserve valid choices and legacy roles.');

$paste = "Date\tFirst Name\tLast Name\tTask\tBillable Amount\n3/11/2026\tJane\tDoe\tSupport\t100";
check_import(asms_variations_from_rows(['2026-11-03', '2026-11-03', ''], ['0', '-25.50', '']) === [
    ['date' => '2026-11-03', 'amount' => 0.0],
    ['date' => '2026-11-03', 'amount' => -25.5],
], 'The variation editor must preserve zero, signed decimals and same-day entries.');
check_import(asms_variations_from_rows(['2026-11-31'], ['20']) === null, 'Invalid variations must not replace stored data.');
check_import(asms_variations_from_rows([], []) === [], 'Removing all variations must save an empty list.');
check_import(asms_variations_from_rows(['2026-11-15', '2026-12-01'], ['-1', '0'], ['<b>Carry forward</b>', '']) === [
    ['date' => '2026-11-15', 'amount' => -1.0, 'comment' => 'Carry forward'],
    ['date' => '2026-12-01', 'amount' => 0.0],
], 'Saving a comment must preserve legacy dates and signed amounts.');
check_import(asms_variations_from_rows([''], [''], ['Unassigned comment']) === null, 'A comment without a month and amount must not be discarded silently.');
check_import(asms_variations_from_rows(['2026-12-01'], ['1'], []) === null, 'A truncated comment field must not overwrite the saved rows.');
check_import(asms_variations_from_rows(['2026-12'], ['42'], ['']) === [
    ['date' => '2026-12-01', 'amount' => 42.0],
], 'The default month must save as the first day of the month.');
check_import(asms_variations_from_rows(['2026-12'], [''], ['']) === [], 'An untouched new row must not create a variation.');
check_import(asms_variations_from_rows(['2026-12-01'], [''], ['']) === null, 'Clearing an existing amount must not silently remove the variation.');
$legacy = as_ms_parse_csv($paste, 1);
check_import(count($legacy) === 1 && $legacy[0]['date'] === '2026-11-03', 'Legacy paste parsing failed.');
$legacy[0]['type'] = 'Break/Fix';

$csv = "\xEF\xBB\xBF\"Date\",First Name,Last Name,Task,Billable Amount,Notes,Cost Amount\n"
    . "2026-11-03,Jane,Doe,Support,100,\"First line\nSecond line\",99\n"
    . "2026-11-03,Jane,Doe,Support,100,Another note,99\n"
    . "2026-11-03,Jane,Doe,Support,100,Another note,99\n";
$rows = as_ms_parse_csv($csv, 1);
check_import(count($rows) === 3 && $rows[0]['notes'] === "First line\nSecond line", 'Quoted multiline CSV parsing failed.');
check_import(!isset($rows[0]['cost amount']), 'Unexpected CSV columns were retained.');
[$matched, $delta] = asms_report_import_delta($legacy, $rows);
check_import(count($delta) === 2 && $matched[0]['type'] === 'Break/Fix' && isset($matched[0]['notes']), 'Legacy enrichment changed report totals or category.');
$stored = array_merge($matched, $delta);
[, $delta] = asms_report_import_delta($stored, array_reverse($rows));
check_import($delta === [], 'Repeat upload added duplicates.');
[, $delta] = asms_report_import_delta($stored, array_merge($rows, [$rows[0]]));
check_import(count($delta) === 1, 'Overlapping upload did not preserve occurrence counts.');
[, $delta] = asms_report_import_delta($stored, $legacy);
check_import($delta === [], 'Legacy paste duplicated a raw CSV entry.');
$mtd = asms_month_to_date_notes(array_merge($stored, [
    ['date' => '2026-11-15', 'notes' => 'Future'],
    ['date' => '2026-10-31', 'notes' => 'Prior month'],
]), '2026-11-10');
check_import(substr_count($mtd, 'Another note') === 1 && strpos($mtd, 'Future') === false && strpos($mtd, 'Prior month') === false, 'Month-to-date filtering failed.');
check_import(asms_parse_report_date('2026-11-31') === '', 'Invalid dates must not roll into the next month.');

if (isset($argv[1])) {
    $sample = as_ms_parse_csv(file_get_contents($argv[1]), 1);
    check_import(count($sample) === 28, 'Expected all 28 Harvest sample entries.');
    [, $delta] = asms_report_import_delta($sample, array_reverse($sample));
    check_import($delta === [], 'Re-importing the sample must add zero entries.');
}

echo "Harvest import checks passed.\n";
