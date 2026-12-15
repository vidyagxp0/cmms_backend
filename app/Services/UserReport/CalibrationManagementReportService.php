<?php

namespace App\Services\UserReport;

use App\Helpers\ResponseHelper;
use App\Helpers\PdfHelper;
use App\Models\InstrumentMaster;
use App\Models\ProcessRecord;
use App\Models\RecordActivityHistory;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;

class CalibrationManagementReportService
{
    /* generate calibration management report */
    public static function generateReport($id)
    {
        try {
            $record = ProcessRecord::with(['process', 'stage', 'department', 'initiator', 'gridRecords'])->findOrFail($id);

            /* process data */
            $processData = $record->process_data;
            if (is_string($processData)) {
                $processData = json_decode($processData, true);
            }
            if (!is_array($processData)) {
                $processData = [];
            }

            /* prepare process fields */
            $processFields = [];
            foreach ($processData as $field) {
                if (!is_array($field)) {
                    continue;
                }
                $key = $field['key'] ?? null;
                if (!$key) {
                    continue;
                }

                $processFields[$key] = [
                    'key' => $key,
                    'label' => $field['label'] ?? self::formatFieldLabel($key),
                    'value' => $field['value'] ?? null,
                ];
            }

            /* get record attachments */
            $recordAttachments = $record->attachments;
            if (is_string($recordAttachments)) {
                $decoded = json_decode($recordAttachments, true);
                $recordAttachments = is_array($decoded) ? $decoded : [];
            }
            if (!is_array($recordAttachments)) {
                $recordAttachments = [];
            }

            foreach ($processFields as $key => &$field) {
                if (str_contains(strtolower($key), 'attachment')) {
                    $linked = self::getAttachmentsByField($recordAttachments, $key);

                    if (!empty($linked)) {
                        $field['value'] = $linked;
                    } elseif (!is_array($field['value'])) {
                        $field['value'] = [];
                    }
                    // else: keep the attachment array already stored in process_data
                }
            }
            unset($field);

            /* basic record information */
            $recordNumber = self::getProcessFieldValue($processFields, 'recordNumber');
            $siteLocationCode = self::getProcessFieldValue($processFields, 'siteLocationCode');

            /* grid data (prepared first: the instrument details need the grid's done date) */
            $gridResult = self::prepareGridData($record->gridRecords ?? []);
            $grids = $gridResult['grids'];
            $monthlyCalibration = $gridResult['monthlyCalibration'];

            /* show the grid's Calibration Done Date in the instrument details */
            if (!empty($gridResult['calibrationDoneDate']) && isset($processFields['previousCalibrationDate'])) {
                $processFields['previousCalibrationDate']['value'] = $gridResult['calibrationDoneDate'];
            }

            /* general information */
            $systemInformation = self::prepareReportFields(array_merge(
                self::getFieldsByKeys($processFields, ['recordNumber']),
                [['key' => 'process', 'label' => 'Process', 'value' => $record->process?->name]],
                self::getFieldsByKeys($processFields, [
                    'initiator', 'dateOfInitiation', 'shortDescription',
                ])
            ));

            $instrumentEquipmentFields = self::prepareReportFields(self::getFieldsByKeys($processFields, [
                'previousCalibrationDate', 'nextCalibrationDate', 'instrumentName', 'instrumentId', 'make',
                'instrumentRange', 'model', 'operatingRange', 'leastCount', 'accuracy', 'calibrationTestPoints',
                'location', 'envTemperature', 'envHumidity', 'category',  'calibrationType', 'certificateAttachment',
            ]));

            /* prepare comments and review rows */
            $commentsRow = self::prepareReviewRow(
                $processFields,
                'comments',
                'attachment',
                'Comments',
                'Attachment'
            );

            /* result field */
            if (isset($processFields['remarks'])) {
                $processFields['remarks']['label'] = 'Result';
            }
            $remarksRow = self::prepareReportFields(self::getFieldsByKeys($processFields, ['remarks']))[0] ?? null;

            $reviewRows = [
                self::prepareReviewRow($processFields, 'implementorComments', 'implementorAttachment', 'HOD / Designee Comments', 'HOD / Designee Attachment'),
                self::prepareReviewRow($processFields, 'qaReviewComments', 'qaReviewAttachment', 'QA Review Comments', 'QA Review Attachment'),
            ];

            /* report sections */
            $tabs = [
                [
                    'tab_title' => 'General Information',
                    'sections' => [
                        [
                            // 'title' => 'System Information',
                            'fields' => $systemInformation,
                        ],
                        ['title' => 'Instrument / Equipment Details', 'fields' => $instrumentEquipmentFields],
                    ],
                ],
            ];

            $esignHistory = RecordActivityHistory::with([
                'performedBy:id,username',
                'activity:id,name',
                'stage:id,name',
                'targetStage:id,name',
            ])
                ->where('process_record_id', $record->id)
                ->orderBy('performed_at')
                ->get()
                ->map(fn ($item) => [
                    'user_name' => $item->performedBy?->username ?? '-',
                    'activity_name' => $item->activity?->name ?? '-',
                    'performed_at' => $item->performed_at
                        ? Carbon::parse($item->performed_at)->format('d/m/Y H:i:s')
                        : '-',
                ])
                ->toArray();

            /* report data */
            $data = [
                'header' => [
                    'company_name' => 'Shilpa Medicare Pvt Ltd',
                    'report_title' => $record->process?->name ?? 'Calibration Management',
                    'document_number' => 'SMLJ/ENG/SOP-GEN/005/F08-02',
                    'document_type' => 'Formats',
                ],

                'record' => [
                    'record_id' => $record->id,
                    'record_number' => $recordNumber,
                    'site_location_code' => $siteLocationCode,
                    'process' => $record->process?->name,
                    'stage' => $record->stage?->name,
                    'department' => $record->department?->name,
                    'initiator' => $record->initiator?->name,
                    'short_description' => $record->short_description,
                    'initiation_date' => self::formatReportDate($record->initiation_date),
                    'document_number' => $processFields['documentNumber']['value'] ?? null,
                    'document_type' => $processFields['documentType']['value'] ?? null,
                ],

                'tabs' => $tabs,
                'commentsRow' => $commentsRow,
                'remarksRow' => $remarksRow,
                'reviewRows' => $reviewRows,

                /* calibrationResults, testResults = masterInstrumentsDetails */
                'grids' => $grids,
                'esign_history' => $esignHistory,
                'monthlyCalibration' => $monthlyCalibration,

                'footer' => [
                    'generated_by' => auth()->user()?->name,
                    'generated_at' => now()->format('d/m/Y H:i:s'),
                ],
            ];

            /* Generate report using the common PDF helper */
            return PdfHelper::generate(
                'Reports.User.CalibrationManagementReport',
                $data,
                'calibration-management-' . $record->id . '.pdf',
                [
                    'recordNumber' => $recordNumber ?? $record->id,
                    'reportTitle' => $record->department?->name ?? '',
                    'heading' => $data['header']['report_title'] ?? '',
                    'orientation' => 'portrait',
                    'master' => false,
                ],
                static function () use ($data, $record) {
                    $pdf = Pdf::loadView('Reports.User.CalibrationManagementReport', $data);

                    $pdf->setPaper('a4', 'portrait');

                    return $pdf->stream('calibration-management-' . $record->id . '.pdf');
                }
            );
        } catch (\Exception $e) {
            return ResponseHelper::error($e->getMessage(), 500);
        }
    }

    /* prepare one comments and attachment row */
    private static function prepareReviewRow($fields, $commentKey, $attachmentKey, $commentLabel, $attachmentLabel)
    {
        $comment = $fields[$commentKey] ?? ['key' => $commentKey, 'value' => null];
        $attachment = $fields[$attachmentKey] ?? ['key' => $attachmentKey, 'value' => null];

        $comment['label'] = $comment['label'] ?? $commentLabel;
        $attachment['label'] = $attachment['label'] ?? $attachmentLabel;

        $prepared = self::prepareReportFields([$comment, $attachment]);

        return [
            'comment' => $prepared[0] ?? ['key' => $commentKey, 'label' => $commentLabel, 'value' => '-'],
            'attachment' => $prepared[1] ?? ['key' => $attachmentKey, 'label' => $attachmentLabel, 'value' => '-'],
        ];
    }

    /* prepare grid data */
    private static function prepareGridData($gridRecords)
    {
        $grids = [];
        $monthlyCalibration = [];
        $doneDates = [];

        foreach ($gridRecords as $gridRecord) {
            $gridData = $gridRecord->grid_data ?? null;

            if (is_string($gridData)) {
                $gridData = json_decode($gridData, true);
            }

            if (!is_array($gridData)) {
                continue;
            }

            /* support both [grid, grid] and a single grid object */
            if (isset($gridData['name'])) {
                $gridData = [$gridData];
            }

            foreach ($gridData as $grid) {
                if (!is_array($grid)) {
                    continue;
                }

                $gridName = $grid['name'] ?? null;

                if (!$gridName) {
                    continue;
                }

                $rows = $grid['rows'] ?? [];

                if (!is_array($rows)) {
                    $rows = [];
                }

                $preparedRows = [];

                foreach ($rows as $row) {
                    if (!is_array($row)) {
                        continue;
                    }

                    if (isset($row['monthlyCalibration']) && is_array($row['monthlyCalibration'])) {
                        $monthlyCalibration = $row['monthlyCalibration'];
                    }

                    /* collect the raw done date of the master instruments (before it is formatted) */
                    if (in_array($gridName, ['masterInstrumentsDetails', 'testResults'], true)) {
                        $done = self::getRowFieldValue(array_change_key_case($row, CASE_LOWER), 'calibrationdonedate');

                        if ($done !== null && trim((string) $done) !== '') {
                            $doneDates[] = trim((string) $done);
                        }
                    }

                    $preparedRow = [];

                    foreach ($row as $key => $field) {
                        if ($key === 'row_id' || $key === 'monthlyCalibration') {
                            if ($key === 'row_id') {
                                $preparedRow['row_id'] = $field;
                            }

                            continue;
                        }

                        $fieldValue = is_array($field) ? ($field['value'] ?? null) : $field;

                        /* every date column in every grid -> DD/MM/YYYY */
                        if (stripos((string) $key, 'date') !== false) {
                            $fieldValue = self::formatReportDate($fieldValue);
                        }

                        $storedLabel = is_array($field) ? ($field['label'] ?? null) : null;

                        $preparedRow[$key] = [
                            'key' => is_array($field) ? ($field['key'] ?? $key) : $key,
                            'label' => self::formatGridColumnLabel($key, $gridName, $storedLabel),
                            'value' => $fieldValue,
                        ];
                    }

                    if (!empty($preparedRow)) {
                        $preparedRows[] = $preparedRow;
                    }
                }

                if ($gridName === 'calibrationResults') {
                    $preparedRows = self::prepareCalibrationResultRows($preparedRows);
                } elseif ($gridName === 'masterInstrumentsDetails') {
                    $preparedRows = self::prepareMasterInstrumentRows($preparedRows);
                }

                /* keep original grid name so every grid is available to the report */
                $grids[$gridName] = [
                    'name' => $gridName,
                    'label' => self::getGridTitle($gridName),
                    'rows' => $preparedRows,
                ];
            }
        }

        return [
            'grids' => $grids,
            'monthlyCalibration' => self::formatMonthlyDates($monthlyCalibration),
            /* latest done date among the master instruments (ISO dates sort correctly) */
            'calibrationDoneDate' => $doneDates ? max($doneDates) : null,
        ];
    }

    /* prepare calibration result rows */
    private static function prepareCalibrationResultRows($rows)
    {
        $result = [];

        /* numbered (1, 2 ...) or single, decided for the whole grid so columns stay aligned */
        $useMasterNumbered = self::gridHasNumberedValue($rows, '/^masterinstrumentreadings\d+$/i');
        $useUnitNumbered = self::gridHasNumberedValue($rows, '/^unitundercalibrationreading\d+$/i');
        $useErrorNumbered = self::gridHasNumberedValue($rows, '/^errorin\d+$/i');

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $preparedRow = [];

            foreach ($row as $key => $field) {
                if ($key === 'row_id') {
                    $preparedRow['row_id'] = $field;
                    continue;
                }

                $lowerKey = strtolower((string) $key);

                if ($lowerKey === 'result') {
                    continue;
                }

                /* master instrument readings: numbered OR single */
                if ($lowerKey === 'masterinstrumentreadings' && $useMasterNumbered) {
                    continue;
                }
                if (preg_match('/^masterinstrumentreadings\d+$/i', $key) && !$useMasterNumbered) {
                    continue;
                }

                /* unit under calibration readings: numbered OR single */
                if ($lowerKey === 'unitundercalibrationreading' && $useUnitNumbered) {
                    continue;
                }
                if (preg_match('/^unitundercalibrationreading\d+$/i', $key) && !$useUnitNumbered) {
                    continue;
                }

                /* error in: numbered OR single */
                if ($lowerKey === 'errorin' && $useErrorNumbered) {
                    continue;
                }
                if (preg_match('/^errorin\d+$/i', $key) && !$useErrorNumbered) {
                    continue;
                }

                $fieldValue = is_array($field) ? ($field['value'] ?? null) : $field;
                $fieldLabel = self::formatGridColumnLabel($key, 'calibrationResults', is_array($field) ? ($field['label'] ?? null) : null);

                if (str_starts_with($lowerKey, 'masterinstrumentreadings') || str_starts_with($lowerKey, 'reading')) {
                    $group = 'Master Instrument Readings in';
                } elseif (str_starts_with($lowerKey, 'unitundercalibrationreading') || str_starts_with($lowerKey, 'result')) {
                    $group = 'Unit Under Calibration Readings in';
                } elseif ($lowerKey === 'error' || str_starts_with($lowerKey, 'errorin')) {
                    $group = 'Error in';
                } else {
                    $group = null;
                }

                $preparedRow[$key] = [
                    'key' => $key,
                    'label' => $fieldLabel,
                    'value' => $fieldValue,
                    'group' => $group,
                ];
            }

            if (!empty($preparedRow)) {
                $result[] = $preparedRow;
            }
        }

        return $result;
    }

    /* check if any row in the grid has a numbered value */
    private static function gridHasNumberedValue($rows, $pattern)
    {
        foreach ($rows as $row) {
            if (is_array($row) && self::rowHasNumberedValue($row, $pattern)) {
                return true;
            }
        }

        return false;
    }

    /* check if any numbered field (e.g. masterInstrumentReadings1) has a value */
    private static function rowHasNumberedValue($row, $pattern)
    {
        foreach ($row as $key => $field) {
            if (!is_string($key) || !preg_match($pattern, $key)) {
                continue;
            }

            $value = is_array($field) ? ($field['value'] ?? null) : $field;

            if ($value !== null && trim((string) $value) !== '') {
                return true;
            }
        }

        return false;
    }

    /* get a grid row field value */
    private static function getRowFieldValue($row, $key)
    {
        if (!array_key_exists($key, $row)) {
            return null;
        }

        $field = $row[$key];

        return is_array($field) ? ($field['value'] ?? null) : $field;
    }

    /* prepare master instrument detail rows */
    private static function prepareMasterInstrumentRows($rows)
    {
        $result = [];

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $preparedRow = [];

            /* hide numbered columns when the main field has data */
            $accuracyValue = self::getRowFieldValue($row, 'accuracy');
            $rangeValue = self::getRowFieldValue($row, 'range');

            foreach ($row as $key => $field) {
                if ($key === 'row_id') {
                    $preparedRow['row_id'] = $field;
                    continue;
                }

                if ($accuracyValue !== null && $accuracyValue !== '' && preg_match('/^accuracy\d+$/i', $key)) {
                    continue;
                }

                if ($rangeValue !== null && $rangeValue !== '' && preg_match('/^range\d+$/i', $key)) {
                    continue;
                }

                $fieldValue = is_array($field) ? ($field['value'] ?? null) : $field;

                /* name column stores instrument id */
                if (strtolower((string) $key) === 'name') {
                    $fieldValue = self::resolveInstrumentName($fieldValue);
                }

                $preparedRow[$key] = [
                    'key' => $key,
                    'label' => self::formatGridColumnLabel($key, 'masterInstrumentsDetails', is_array($field) ? ($field['label'] ?? null) : null),
                    'value' => $fieldValue,
                ];
            }

            if (!empty($preparedRow)) {
                $result[] = $preparedRow;
            }
        }

        return $result;
    }

    /* grid title */
    private static function getGridTitle($gridName)
    {
        $titles = [
            'calibrationResults' => 'Calibration Results',
            'masterInstrumentsDetails' => 'Master Instruments Details',
            'testResults' => 'Master Instruments Details',
        ];

        return $titles[$gridName] ?? self::formatFieldLabel($gridName);
    }

    /* grid column label */
    private static function formatGridColumnLabel($key, $gridName = null, $storedLabel = null)
    {
        $lowerKey = strtolower((string) $key);

        if ($gridName === 'calibrationResults') {
            $labels = [
                'masterinstrumentreadings' => 'Master Instrument Readings in',
                'masterinstrumentreadings1' => 'Master Instrument Readings 1',
                'masterinstrumentreadings2' => 'Master Instrument Readings 2',
                'unitundercalibrationreading' => 'Unit Under Calibration Readings in',
                'unitundercalibrationreading1' => 'Unit Under Calibration Readings 1',
                'unitundercalibrationreading2' => 'Unit Under Calibration Readings 2',
                'errorin' => 'Error in',
                'error' => 'Error',
                'errorin1' => 'Error in 1',
                'errorin2' => 'Error in 2',
            ];

            if (isset($labels[$lowerKey])) {
                return $labels[$lowerKey];
            }

            if (preg_match('/^reading(\d+)$/i', $key, $matches)) {
                return 'Reading ' . $matches[1];
            }

            if (preg_match('/^result(\d+)$/i', $key, $matches)) {
                return 'Result ' . $matches[1];
            }
        }

        if ($gridName === 'masterInstrumentsDetails' || $gridName === 'testResults') {
            $labels = [
                'name' => 'Name',
                'idno' => 'ID No.',
                'accuracy' => 'Accuracy',
                'accuracy1' => 'Accuracy 1',
                'accuracy2' => 'Accuracy 2',
                'range' => 'Range',
                'range1' => 'Range 1',
                'range2' => 'Range 2',
                'calibrationdonedate' => 'Calibration Done Date',
                'calibrationnewduedate' => 'Calibration New Due Date',
                'parameter' => 'Parameter',
                'result' => 'Result',
                'error' => 'Error',
            ];

            if (isset($labels[$lowerKey])) {
                return $labels[$lowerKey];
            }
        }

        /* prefer actual stored UI label when it is meaningful */
        if ($storedLabel !== null && trim((string) $storedLabel) !== '' && strtolower(trim((string) $storedLabel)) !== strtolower((string) $key)) {
            return $storedLabel;
        }

        return self::formatFieldLabel($key);
    }

    /* attachments by field */
    private static function getAttachmentsByField($attachments, $attachmentField)
    {
        if (!is_array($attachments)) {
            return [];
        }

        $result = [];

        foreach ($attachments as $attachment) {
            if (!is_array($attachment)) {
                continue;
            }

            if (($attachment['attachment_field'] ?? null) !== $attachmentField) {
                continue;
            }

            $result[] = [
                'attachment_field' => $attachmentField,
                'name' => $attachment['name'] ?? $attachment['file_name'] ?? 'Attachment',
                'file_name' => $attachment['file_name'] ?? null,
                'path' => $attachment['path'] ?? null,
                'url' => $attachment['url'] ?? null,
                'mime_type' => $attachment['mime_type'] ?? null,
                'size' => $attachment['size'] ?? null,
            ];
        }

        return $result;
    }

    /* process field value */
    private static function getProcessFieldValue($fields, $key)
    {
        return $fields[$key]['value'] ?? null;
    }

    /* get fields by keys */
    private static function getFieldsByKeys($fields, array $keys)
    {
        $result = [];

        foreach ($keys as $key) {
            if (isset($fields[$key])) {
                $result[] = $fields[$key];
            }
        }

        return $result;
    }

    /* prepare report fields */
    private static function prepareReportFields($fields)
    {
        $result = [];

        foreach ($fields as $field) {
            if (!is_array($field)) {
                continue;
            }

            $value = $field['value'] ?? null;
            $key = $field['key'] ?? '';

            /* date fields -> DD/MM/YYYY (+ time when present) */
            if (stripos((string) $key, 'date') !== false) {
                $value = self::formatReportDate($value);
            }

            /* attachments are rendered by Blade */
            if ($key === 'attachment' || str_contains(strtolower($key), 'attachment')) {
                if (!is_array($value) || empty($value)) {
                    $value = '-';
                }
            } elseif ($key === 'instrumentName') {
                $value = self::resolveInstrumentName($value);
            } elseif (is_array($value)) {
                if (isset($value['name'])) {
                    $value = $value['name'];
                } elseif (empty($value)) {
                    $value = '-';
                } else {
                    $value = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                }
            }

            if ($value === null || $value === '') {
                $value = '-';
            }

            $result[] = [
                'key' => $key,
                'label' => $field['label'] ?? '-',
                'value' => $value,
            ];
        }

        return $result;
    }

    /* instrument id to instrument name */
    private static function resolveInstrumentName($value)
    {
        if (!is_numeric($value)) {
            return $value;
        }

        static $cache = [];

        if (!array_key_exists($value, $cache)) {
            $instrument = \App\Support\RequestCache::remember('report.instrument_master.' . (int) $value, fn() => InstrumentMaster::find((int) $value));

            $cache[$value] = $instrument
                ? ($instrument->instrument_name ?? $instrument->name ?? $value)
                : $value;
        }

        return $cache[$value];
    }

    /* any date/datetime -> DD/MM/YYYY, plus HH:mm[:ss] when the value carries a time */
    private static function formatReportDate($value)
    {
        if ($value === null || $value === '') {
            return $value;
        }

        if ($value instanceof \DateTimeInterface) {
            $value = $value->format('Y-m-d H:i:s');
        }

        if (!is_string($value)) {
            return $value;
        }

        $text = trim($value);
        $time = '(?:[ T](\d{2}):(\d{2})(?::(\d{2}))?(?:\.\d+)?)?';

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})' . $time . '$/', $text, $m)) {
            [$year, $month, $day] = [$m[1], $m[2], $m[3]];
        } elseif (preg_match('/^(\d{1,2})[\/-](\d{1,2})[\/-](\d{4})' . $time . '$/', $text, $m)) {
            [$day, $month, $year] = [$m[1], $m[2], $m[3]];
        } elseif (preg_match('/^(\d{1,2})-([A-Za-z]{3})-(\d{4})' . $time . '$/', $text, $m)) {
            [$day, $year] = [$m[1], $m[3]];
            $month = Carbon::parse('1 ' . $m[2] . ' 2000')->month;
        } else {
            return $value;
        }

        if (!checkdate((int) $month, (int) $day, (int) $year)) {
            return $value;
        }

        $result = sprintf('%02d/%02d/%04d', $day, $month, $year);

        $hour = $m[4] ?? null;
        $minute = $m[5] ?? null;
        $second = $m[6] ?? null;

        $hasTime = $hour !== null && ((int) $hour + (int) $minute + (int) ($second ?? 0)) > 0;

        if ($hasTime) {
            $result .= ' ' . $hour . ':' . $minute . ($second !== null ? ':' . $second : '');
        }

        return $result;
    }

    /* month map of {schedulerDate, calibrationDate} -> formatted */
    private static function formatMonthlyDates(array $months): array
    {
        foreach ($months as $month => $data) {
            if (!is_array($data)) {
                continue;
            }

            foreach (['schedulerDate', 'calibrationDate'] as $key) {
                if (isset($data[$key])) {
                    $months[$month][$key] = self::formatReportDate($data[$key]);
                }
            }
        }

        return $months;
    }

    /* format field label */
    private static function formatFieldLabel($key)
    {
        $key = str_replace(['_', '-'], ' ', (string) $key);

        $key = preg_replace('/([a-z])([A-Z])/', '$1 $2', $key);

        $key = str_replace('/', ' / ', $key);

        return ucwords(strtolower(trim($key)));
    }
}