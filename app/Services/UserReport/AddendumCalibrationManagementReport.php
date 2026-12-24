<?php
namespace App\Services\UserReport;

use App\Helpers\ResponseHelper;
use App\Helpers\PdfHelper;
use App\Models\InstrumentMaster;
use App\Models\ProcessRecord;
use App\Models\RecordActivityHistory;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;

class AddendumCalibrationManagementReport
{
    /* Generate calibration management report */
    public static function generateReport($id)
    {
        try {
            $record = ProcessRecord::with(['process', 'stage', 'department', 'initiator', 'gridRecords'])->findOrFail($id);
            $processData = $record->process_data;
            if (is_string($processData)) {
                $processData = json_decode($processData, true);
            }
            if (!is_array($processData)) {
                $processData = [];
            }
            /* Prepare process fields */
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
            /* Prepare record attachments */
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

            /* Prepare grid data (first: the instrument details need the grid's done date) */
            $gridResult = self::prepareGridData($record->gridRecords ?? []);
            $grids = $gridResult['grids'];
            $monthlyCalibration = $gridResult['monthlyCalibration'];

            /* Previous Calibration Date is shown as Calibration Done Date, taken from the master instruments grid */
            if (!empty($gridResult['calibrationDoneDate'])) {
                $processFields['previousCalibrationDate'] = [
                    'key' => 'previousCalibrationDate',
                    'label' => 'Calibration Done Date',
                    'value' => $gridResult['calibrationDoneDate'],
                ];
            } elseif (isset($processFields['previousCalibrationDate'])) {
                $processFields['previousCalibrationDate']['label'] = 'Calibration Done Date';
            }

            /* Remarks is shown as Result in the report */
            if (isset($processFields['remarks'])) {
                $processFields['remarks']['label'] = 'Result';
            }

            /* Prepare system information */
            $recordNumber = self::getProcessFieldValue($processFields, 'recordNumber');
            $siteLocationCode = self::getProcessFieldValue($processFields, 'siteLocationCode');
            $systemInformation = self::prepareReportFields(array_merge(
                self::getFieldsByKeys($processFields, ['recordNumber']),
                [['key' => 'process', 'label' => 'Process', 'value' => $record->process?->name]],
                self::getFieldsByKeys($processFields, ['siteLocationCode', 'initiator', 'dateOfInitiation', 'shortDescription'])
            ));
            $instrumentEquipmentFields = self::prepareReportFields(self::getFieldsByKeys($processFields, [
                'instrumentName',
                'equipmentName',
                'instrumentId',
                'location',
                'make',
                'model',
                'instrumentRange',
                'leastCount',
                'accuracy',
                'calibrationTestPoints',
                'operatingRange',
                'envTemperature',
                'envHumidity',
                'previousCalibrationDate',
                'nextCalibrationDate',
                'category',
                'calibrationType',
                'certificateAttachment',
                'remarks'
            ]));

            /* Note shown below the Result field (same text as the UI) */
            $resultNote = self::getResultNote(self::getProcessFieldValue($processFields, 'remarks'));

            /* Prepare comments and review rows */
            $commentsRow = self::prepareReviewRow($processFields, 'comments', 'attachment', 'Comments', 'Attachment');
            $reviewRows = [
                self::prepareReviewRow($processFields, 'implementorComments', 'implementorAttachment', 'HOD / Designee Comments', 'HOD / Designee Attachment'),
                self::prepareReviewRow($processFields, 'qaReviewComments', 'qaReviewAttachment', 'QA Review Comments', 'QA Review Attachment'),
            ];
            $tabs = [
                [
                    'tab_title' => 'General Information',
                    'sections' => [
                        ['title' => 'System Information', 'fields' => $systemInformation],
                        ['title' => 'Instrument / Equipment Details', 'fields' => $instrumentEquipmentFields, 'note' => $resultNote],
                    ],
                ],
            ];
            /* Prepare electronic signature history */
            $esignHistory = RecordActivityHistory::with([
                'performedBy:id,username',
                'activity:id,name',
            ])
                ->where('process_record_id', $record->id)
                ->orderBy('performed_at')
                ->get()
                ->map(fn($item) => [
                    'user_name' => $item->performedBy?->username ?? '-',
                    'activity_name' => $item->activity?->name ?? '-',
                    'performed_at' => $item->performed_at
                        ? Carbon::parse($item->performed_at)->format('d/m/Y H:i:s')
                        : '-',
                ])
                ->toArray();
            /* Prepare report data */
            $data = [
                'header' => [
                    'company_name' => 'Shilpa Medicare Pvt Ltd',
                    'report_title' => 'Addendum Calibration Report',
                    'document_number' => self::getProcessFieldValue($processFields, 'documentNumber') ?? '-',
                    'document_type' => self::getProcessFieldValue($processFields, 'documentType') ?? '-',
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
                ],
                'tabs' => $tabs,
                'commentsRow' => $commentsRow,
                'reviewRows' => $reviewRows,
                'esign_history' => $esignHistory,
                'grids' => $grids,
                'monthlyCalibration' => $monthlyCalibration,
                'footer' => [
                    'generated_by' => auth()->user()?->name,
                    'generated_at' => now()->format('d/m/Y H:i:s'),
                ],
            ];
            /* Generate report using common PDF helper */
            return PdfHelper::generate(
                'Reports.User.AddendumCalibrationManagementReport',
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
                    $pdf = Pdf::loadView('Reports.User.AddendumCalibrationManagementReport', $data);
                    $pdf->setPaper('a4', 'portrait');
                    return $pdf->stream('calibration-management-' . $record->id . '.pdf');
                }
            );
        } catch (\Exception $e) {
            return ResponseHelper::error($e->getMessage(), 500);
        }
    }
    /* Prepare comments and attachment row */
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
    /* Prepare grid data */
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
                } elseif (in_array($gridName, ['masterInstrumentsDetails', 'testResults'], true)) {
                    $preparedRows = self::prepareMasterInstrumentRows($preparedRows);
                }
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
    /* Check whether a grid column contains data */
    private static function hasGridColumnValue($rows, $key)
    {
        foreach ($rows as $row) {
            $value = self::getRowFieldValue($row, $key);
            if ($value !== null && $value !== '') {
                return true;
            }
        }
        return false;
    }
    
    /* Extract measurement unit */
    private static function getMeasurementUnit($rows, $key)
    {
        foreach ($rows as $row) {
            $value = self::getRowFieldValue($row, $key);

            if (!is_string($value) || trim($value) === '') {
                continue;
            }

            if (preg_match(
                '/^\s*[+-]?(?:\d+(?:[.:]\d+)*|\.\d+)\s*(.*?)\s*$/u',
                $value,
                $matches
            )) {
                $unit = trim($matches[1]);

                if ($unit !== '') {
                    return $unit;
                }
            }
        }

        return '';
    }

    /* Prepare calibration result rows */
    private static function prepareCalibrationResultRows($rows)
    {
        $result = [];
        $columns = [];
        foreach ($rows as $row) {
            foreach ($row as $key => $field) {
                if ($key === 'row_id' || strtolower($key) === 'result') {
                    continue;
                }
                $columns[$key] = $field;
            }
        }
        $masterHasNumbered = false;
        $unitHasNumbered = false;
        $errorHasNumbered = false;
        foreach ($columns as $key => $field) {
            if (!self::hasGridColumnValue($rows, $key)) {
                continue;
            }
            if (preg_match('/^masterinstrumentreadings\d+$/i', $key)) {
                $masterHasNumbered = true;
            }
            if (preg_match('/^unitundercalibrationreading\d+$/i', $key)) {
                $unitHasNumbered = true;
            }
            if (preg_match('/^errorin\d+$/i', $key)) {
                $errorHasNumbered = true;
            }
        }
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $preparedRow = [];
            if (isset($row['row_id'])) {
                $preparedRow['row_id'] = $row['row_id'];
            }
            foreach ($columns as $key => $field) {
                $lowerKey = strtolower($key);
                $hasValue = self::hasGridColumnValue($rows, $key);
                if (!$hasValue) {
                    if ($lowerKey === 'masterinstrumentreadings' && $masterHasNumbered) {
                        continue;
                    }
                    if ($lowerKey === 'unitundercalibrationreading' && $unitHasNumbered) {
                        continue;
                    }
                    if (in_array($lowerKey, ['error', 'errorin'], true) && $errorHasNumbered) {
                        continue;
                    }
                    if (preg_match('/^(masterinstrumentreadings|unitundercalibrationreading|errorin)\d+$/i', $key)) {
                        continue;
                    }
                }
                $fieldValue = self::getRowFieldValue($row, $key);
                $fieldLabel = self::formatGridColumnLabel($key, 'calibrationResults', $field['label'] ?? null);
                $unit = self::getMeasurementUnit($rows, $key);
                $group = null;
                if (str_starts_with($lowerKey, 'masterinstrumentreadings') || str_starts_with($lowerKey, 'reading')) {
                    $group = 'Master Instrument Readings in';
                } elseif (str_starts_with($lowerKey, 'unitundercalibrationreading') || str_starts_with($lowerKey, 'result')) {
                    $group = 'Unit under calibration Readings in';
                } elseif (preg_match('/^error(?:in)?\d*$/i', $key)) {
                    $group = 'Error in';
                    $fieldLabel = $unit !== '' ? 'Error in ' . $unit : $fieldLabel;
                }
                if ($unit !== '' && $group !== 'Error in') {
                    $fieldLabel .= ' (' . $unit . ')';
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
    /* Get grid row field value */
    private static function getRowFieldValue($row, $key)
    {
        $field = $row[$key] ?? null;
        return is_array($field) ? ($field['value'] ?? null) : $field;
    }
    /* Prepare master instrument rows */
    private static function prepareMasterInstrumentRows($rows)
    {
        $result = [];
        $instrumentIds = [];
        foreach ($rows as $row) {
            $instrumentId = self::getRowFieldValue($row, 'name');
            if (is_numeric($instrumentId)) {
                $instrumentIds[] = $instrumentId;
            }
        }
        $instruments = InstrumentMaster::whereIn('id', array_unique($instrumentIds))->get()->keyBy('id');
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $preparedRow = [];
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
                $fieldValue = self::getRowFieldValue($row, $key);
                $lowerKey = strtolower($key);
                /* Resolve master instrument name */
                if ($lowerKey === 'name' && is_numeric($fieldValue)) {
                    $instrument = $instruments->get($fieldValue);
                    if ($instrument) {
                        $instrumentName = $instrument->instrument_name;
                        $instrumentCode = self::getRowFieldValue($row, 'IdNo') ?? $instrument->id_no ?? null;
                        $fieldValue = !empty($instrumentName)
                            ? (!empty($instrumentCode) ? $instrumentName . ' (' . $instrumentCode . ')' : $instrumentName)
                            : '-';
                    } else {
                        $fieldValue = '-';
                    }
                }
                /* Format calibration dates */
                if (in_array($lowerKey, ['calibrationdonedate', 'calibrationnextduedate', 'calibrationnewduedate'], true)) {
                    $fieldValue = self::formatReportDate($fieldValue);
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
    /* Get grid title */
    private static function getGridTitle($gridName)
    {
        $titles = [
            'calibrationResults' => 'Calibration Results',
            'masterInstrumentsDetails' => 'Master Instruments Details',
            'testResults' => 'Master Instruments Details',
        ];
        return $titles[$gridName] ?? self::formatFieldLabel($gridName);
    }
    /* Format grid column label */
    private static function formatGridColumnLabel($key, $gridName = null, $storedLabel = null)
    {
        $lowerKey = strtolower((string) $key);
        if ($gridName === 'calibrationResults') {
            $labels = [
                'masterinstrumentreadings' => 'Symbol',
                'masterinstrumentreadings1' => 'Symbol 1',
                'masterinstrumentreadings2' => 'Symbol 2',
                'unitundercalibrationreading' => 'Symbol',
                'unitundercalibrationreading1' => 'Symbol 1',
                'unitundercalibrationreading2' => 'Symbol 2',
                'errorin' => 'Error in',
                'errorin1' => 'Error in 1',
                'errorin2' => 'Error in 2',
                'error' => 'Error',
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
            if (preg_match('/^errorin(\d+)$/i', $key, $matches)) {
                return 'Error in ' . $matches[1];
            }
        }
        if (in_array($gridName, ['masterInstrumentsDetails', 'testResults'], true)) {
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
                'calibrationnextduedate' => 'Calibration Next Due Date',
                'calibrationnewduedate' => 'Calibration Next Due Date',
                'parameter' => 'Parameter',
                'result' => 'Result',
                'error' => 'Error',
            ];
            if (isset($labels[$lowerKey])) {
                return $labels[$lowerKey];
            }
        }
        if ($storedLabel !== null && trim((string) $storedLabel) !== '' && strtolower(trim((string) $storedLabel)) !== $lowerKey) {
            return $storedLabel;
        }
        return self::formatFieldLabel($key);
    }
    /* Get attachments by field */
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
    /* Get process field value */
    private static function getProcessFieldValue($fields, $key)
    {
        return $fields[$key]['value'] ?? null;
    }
    /* Get fields by keys */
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
    /* Prepare report fields */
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
            if (str_contains(strtolower($key), 'attachment')) {
                if (!is_array($value) || empty($value)) {
                    $value = '-';
                }
            } elseif ($key === 'instrumentName') {
                if (is_numeric($value) && $value !== '') {
                    $equipment = \App\Support\RequestCache::remember('report.instrument_master.' . $value, fn() => InstrumentMaster::find($value));
                    if ($equipment) {
                        $value = $equipment->instrument_name ?? $equipment->name ?? '-';
                    }
                }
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
    /* Format field label */
    private static function formatFieldLabel($key)
    {
        $key = str_replace(['_', '-'], ' ', (string) $key);
        $key = preg_replace('/([a-z])([A-Z])/', '$1 $2', $key);
        $key = str_replace('/', ' / ', $key);
        return ucwords(strtolower(trim($key)));
    }
    
    /* Note displayed under the Result field */
    private static function getResultNote($result)
    {
        $notes = [
            'pass' => 'Result: The Calibration Results found within of specified accuracy and calibration of instruments',
            'fail' => 'Result: <put the Fail note text from your UI here>',
        ];

        return $notes[strtolower(trim((string) $result))] ?? null;
    }

}