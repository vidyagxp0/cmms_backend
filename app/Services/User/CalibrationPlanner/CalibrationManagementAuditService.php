<?php

namespace App\Services\User\CalibrationPlanner;

use App\Helpers\FieldLabelHelper;
use App\Helpers\UserAuditHelper;
use App\Models\InstrumentMaster;
use Illuminate\Http\Request;
use App\Helpers\ResponseHelper;
use App\Models\Audit;
use App\Models\GridRecord;
use App\Models\ChecklistRecord;
use App\Models\ProcessRecord;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;

class CalibrationManagementAuditService
{
    /* get paginated, filtered audit trail for a process record */
    public static function getProcessRecordAudits($id, Request $request)
    {
        try {
            $perPage = 10;
            $page = max((int) $request->input('page', 1), 1);
            $search = trim((string) $request->input('search', ''));
            $fromDate = $request->input('from_date');
            $toDate = $request->input('to_date');

            $processRecord = ProcessRecord::with(['process', 'stage', 'department', 'initiator'])->findOrFail($id);

            /* child record ids used to pull grid/checklist audits */
            $gridRecordIds = GridRecord::where('process_record_id', $id)->pluck('id')->values();
            $checklistRecordIds = ChecklistRecord::where('process_record_id', $id)->pluck('id')->values();

            $processAuditQuery = Audit::with('user')
                ->where('record_id', $id)
                ->where('model', ProcessRecord::class);

            /* also match grid audits by stored process_record_id, in case the GridRecord id changed */
            $gridAuditQuery = Audit::with('user')
                ->where('model', GridRecord::class)
                ->where(function ($query) use ($gridRecordIds, $id) {
                    if ($gridRecordIds->isNotEmpty()) {
                        $query->whereIn('record_id', $gridRecordIds);
                    }

                    $query->orWhereRaw(
                        "JSON_EXTRACT(new_value, '$.process_record_id') = ?",
                        [$id]
                    )->orWhereRaw(
                            "JSON_EXTRACT(old_value, '$.process_record_id') = ?",
                            [$id]
                        );
                });

            $checklistAuditQuery = Audit::with('user')
                ->where('model', ChecklistRecord::class)
                ->whereIn('record_id', $checklistRecordIds);

            /* apply shared date range filter */
            if (!empty($fromDate)) {
                $from = Carbon::parse($fromDate)->startOfDay();
                $processAuditQuery->where('created_at', '>=', $from);
                $gridAuditQuery->where('created_at', '>=', $from);
                $checklistAuditQuery->where('created_at', '>=', $from);
            }
            if (!empty($toDate)) {
                $to = Carbon::parse($toDate)->endOfDay();
                $processAuditQuery->where('created_at', '<=', $to);
                $gridAuditQuery->where('created_at', '<=', $to);
                $checklistAuditQuery->where('created_at', '<=', $to);
            }

            $processAudits = $processAuditQuery->get();
            $gridAudits = $gridAuditQuery->get();
            $checklistAudits = $checklistAuditQuery->get();

            /* merge all audits, newest id first */
            $audits = $processAudits
                ->concat($gridAudits)
                ->concat($checklistAudits)
                ->sortByDesc(fn($audit) => (int) $audit->id)
                ->values();

            $auditRows = [];

            /* convert each raw audit into display rows */
            foreach ($audits as $audit) {
                $oldValue = UserAuditHelper::prepareAuditHistoryValue($audit->old_value);
                $newValue = UserAuditHelper::prepareAuditHistoryValue($audit->new_value);

                if (strtolower(trim($audit->action)) === 'activity performed') {
                    $activityRow = UserAuditHelper::prepareActivityAudit($audit, $oldValue, $newValue);
                    if ($activityRow)
                        $auditRows[] = $activityRow;
                    continue;
                }

                if ($audit->model === ProcessRecord::class) {
                    foreach (self::prepareProcessAudit($audit, $oldValue, $newValue) as $row)
                        $auditRows[] = $row;
                    continue;
                }

                if ($audit->model === GridRecord::class) {
                    foreach (self::prepareGridAudit($audit, $oldValue, $newValue) as $row)
                        $auditRows[] = $row;
                    continue;
                }

                if ($audit->model === ChecklistRecord::class) {
                    foreach (self::prepareChecklistAudit($audit, $oldValue, $newValue) as $row)
                        $auditRows[] = $row;
                    continue;
                }
            }

            /* drop phantom rows where the field/value is just the grid name itself */
            $auditRows = array_values(array_filter($auditRows, function ($row) {
                return !self::isBogusGridNameRow($row);
            }));

            /* free-text search across module/user/field */
            if ($search !== '') {
                $searchLower = strtolower($search);
                $auditRows = array_values(array_filter($auditRows, function ($row) use ($searchLower) {
                    return str_contains(strtolower((string) ($row['module'] ?? '')), $searchLower)
                        || str_contains(strtolower((string) ($row['responsible_person'] ?? '')), $searchLower)
                        || str_contains(strtolower((string) ($row['field'] ?? '')), $searchLower);
                }));
            }

            /* newest audit id first */
            usort($auditRows, function ($a, $b) {
                return (int) ($b['id'] ?? 0) <=> (int) ($a['id'] ?? 0);
            });

            /* manual pagination over the flattened row list */
            $total = count($auditRows);
            $offset = ($page - 1) * $perPage;
            $paginatedRows = array_slice($auditRows, $offset, $perPage);

            $paginator = new LengthAwarePaginator($paginatedRows, $total, $perPage, $page, [
                'path' => $request->url(),
                'query' => $request->query(),
            ]);

            return ResponseHelper::success([
                'record' => [
                    'id' => $processRecord->id,
                    'process' => $processRecord->process?->name,
                    'stage' => $processRecord->stage?->name,
                    'department' => $processRecord->department?->name,
                    'initiator' => $processRecord->initiator?->name,
                    'initiation_date' => UserAuditHelper::formatAuditDate($processRecord->initiation_date, 'd/m/Y H:i:s'),
                ],
                'audits' => $paginator->items(),
                'pagination' => [
                    'current_page' => $paginator->currentPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                    'last_page' => $paginator->lastPage(),
                    'from' => $paginator->firstItem(),
                    'to' => $paginator->lastItem(),
                    'has_more_pages' => $paginator->hasMorePages(),
                ],
                'filters' => [
                    'search' => $search !== '' ? $search : null,
                    'from_date' => $fromDate ?: null,
                    'to_date' => $toDate ?: null,
                ],
            ], 'Process record audits fetched successfully.');
        } catch (\Exception $e) {
            return ResponseHelper::error($e->getMessage() . ' | Line: ' . $e->getLine(), 500);
        }
    }

    /* drop rows that only contain a technical grid name */
    private static function isBogusGridNameRow(array $row): bool
    {
        $knownGridNames = [
            'calibrationresults',
            'masterinstrumentsdetails',
            'masterinstruments',
            'testresults',
            'instrumentdetails',
        ];

        $newVal = strtolower(trim((string) ($row['new_value'] ?? '')));
        $oldVal = strtolower(trim((string) ($row['old_value'] ?? '')));
        $module = strtolower(trim((string) ($row['module'] ?? '')));

        /* strip "name : " prefix if present */
        $cleanNew = trim(preg_replace('/^name\s*[:=]\s*/i', '', $newVal));
        $cleanOld = trim(preg_replace('/^name\s*[:=]\s*/i', '', $oldVal));

        $cleanNew = str_replace(['_', '-', ' '], '', $cleanNew);
        $cleanOld = str_replace(['_', '-', ' '], '', $cleanOld);

        $isNewGridName = in_array($cleanNew, $knownGridNames);
        $isOldGridName = in_array($cleanOld, $knownGridNames);

        if (
            ($isNewGridName && ($oldVal === '' || $oldVal === '-' || $isOldGridName)) ||
            ($isOldGridName && ($newVal === '' || $newVal === '-' || $isNewGridName))
        ) {
            return true;
        }

        $cleanModule = str_replace(['_', '-', ' '], '', $module);
        if (in_array($cleanModule, $knownGridNames) && ($newVal === '' || $newVal === '-' || $isNewGridName)) {
            return true;
        }

        return false;
    }

    /* format grid names into clean titles, e.g. masterInstrumentsDetails -> Master Instruments Details */
    public static function formatGridTitle(?string $name, ?string $label = null): string
    {
        if (!empty($label) && !is_numeric($label)) {
            return trim($label);
        }

        if (empty($name)) {
            return 'Grid';
        }

        $known = [
            'calibrationResults' => 'Calibration Results',
            'masterInstrumentsDetails' => 'Master Instruments Details',
            'masterInstruments' => 'Master Instruments Details',
            'instrumentDetails' => 'Instrument Details',
            'testResults' => 'Test Results',
        ];

        if (isset($known[$name])) {
            return $known[$name];
        }

        $text = preg_replace('/(?<!^)[A-Z]/', ' $0', $name);
        $text = str_replace(['_', '-'], ' ', $text);

        return ucwords(strtolower(trim($text)));
    }

    /* true if this key/value pair is just a grid name marker, not a real field */
    private static function isGridNameField($key, $val): bool
    {
        if (empty($val) || !is_string($val))
            return false;

        $knownGridNames = [
            'calibrationresults',
            'masterinstrumentsdetails',
            'masterinstruments',
            'testresults',
            'instrumentdetails',
        ];

        $cleanVal = strtolower(str_replace(['_', '-', ' '], '', trim($val)));
        if (in_array($cleanVal, $knownGridNames)) {
            if (in_array(strtolower((string) $key), ['name', 'grid_name', 'grid', 'table'])) {
                return true;
            }
        }

        return false;
    }

    /* Extract actual field value without returning field metadata */
    private static function extractColumnValue($value)
    {
        if (!is_array($value)) {
            return $value;
        }

        if (array_key_exists('value', $value)) {
            return $value['value'];
        }

        if (array_key_exists('Value', $value)) {
            return $value['Value'];
        }

        /* Return null when only field metadata exists */
        if (
            array_key_exists('key', $value) ||
            array_key_exists('Key', $value) ||
            array_key_exists('label', $value) ||
            array_key_exists('Label', $value) ||
            array_key_exists('field_key', $value) ||
            array_key_exists('Field', $value)
        ) {
            return null;
        }

        return $value['name'] ?? $value['Name'] ?? $value;
    }

    /* Resolve stored field label for audit display */
    private static function getColumnLabel($column, $fallbackKey): string
    {
        if (is_array($column)) {
            $label = $column['label'] ?? $column['Label'] ?? null;

            if (!empty($label) && strcasecmp(trim($label), (string) $fallbackKey) !== 0) {
                return trim($label);
            }
        }

        $customLabel = UserAuditHelper::getGridFieldLabel($fallbackKey);

        if (!empty($customLabel)) {
            return (string) $customLabel;
        }

        return UserAuditHelper::formatAuditFieldLabel($fallbackKey);
    }

    /* Normalize grid row fields with stored labels */
    private static function normalizeRowFields($row): array
    {
        if (!is_array($row) || empty($row)) {
            return [];
        }

        $fields = [];
        $skipKeys = [
            '_rowid',
            'row_id',
            'id',
            'created_at',
            'updated_at',
            'rows',
            'grid_record_id',
            'process_record_id'
        ];

        /* Normalize list-based grid fields */
        if (array_is_list($row)) {
            foreach ($row as $field) {
                if (!is_array($field)) {
                    continue;
                }

                $key = $field['key']
                    ?? $field['Key']
                    ?? $field['field_key']
                    ?? $field['Field']
                    ?? null;

                if (!$key || in_array(strtolower($key), $skipKeys, true)) {
                    continue;
                }

                $value = self::extractColumnValue($field);

                if (UserAuditHelper::isAuditEmptyValue($value)) {
                    continue;
                }

                if (self::isGridNameField($key, $value)) {
                    continue;
                }

                $fields[$key] = [
                    'label' => self::getColumnLabel($field, $key),
                    'value' => $value,
                ];
            }

            return $fields;
        }

        /* Normalize associative grid fields */
        foreach ($row as $key => $column) {
            if (in_array(strtolower((string) $key), $skipKeys, true)) {
                continue;
            }

            $value = self::extractColumnValue($column);

            if (UserAuditHelper::isAuditEmptyValue($value)) {
                continue;
            }

            if (self::isGridNameField($key, $value)) {
                continue;
            }

            $fields[$key] = [
                'label' => self::getColumnLabel($column, $key),
                'value' => $value,
            ];
        }

        return $fields;
    }

    /* Normalize process data with stored field labels */
    private static function normalizeProcessDataFields($processData): array
    {
        if (is_string($processData)) {
            $processData = json_decode($processData, true);
        }

        if (!is_array($processData)) {
            return [];
        }

        $fields = [];

        foreach ($processData as $index => $field) {
            if (is_array($field)) {
                $key = $field['key']
                    ?? $field['Key']
                    ?? $field['field_key']
                    ?? $field['Field']
                    ?? (is_string($index) ? $index : null);

                if (!$key) {
                    continue;
                }

                $label = $field['label'] ?? $field['Label'] ?? null;
                $value = array_key_exists('value', $field)
                    ? $field['value']
                    : ($field['Value'] ?? null);
            } else {
                if (!is_string($index)) {
                    continue;
                }

                $key = $index;
                $label = null;
                $value = $field;
            }

            if (empty($label) || strcasecmp(trim($label), (string) $key) === 0) {
                $label = self::formatProcessAuditFieldLabel($key);
            }

            $fields[$key] = [
                'label' => $label,
                'value' => $value,
            ];
        }

        return $fields;
    }

    /* Resolve master instrument names in grid audit */
    private static function resolveMasterInstrumentGridFields(array $fields, string $gridLabel): array
    {
        $normalized = preg_replace('/[^a-z0-9]/', '', strtolower($gridLabel));

        if (
            !in_array($normalized, [
                'masterinstrumentsdetails',
                'masterinstruments',
            ], true)
        ) {
            return $fields;
        }

        foreach ($fields as $key => &$field) {
            $fieldKey = preg_replace('/[^a-z0-9]/', '', strtolower((string) $key));

            if (
                in_array($fieldKey, [
                    'name',
                    'instrumentname',
                    'masterinstrumentname',
                    'equipmentinstrumentname',
                ], true)
            ) {
                $field['value'] = self::resolveEquipmentInstrumentName(
                    $field['value'] ?? null
                );
            }
        }

        unset($field);

        return $fields;
    }

    /* normalize grid data into grid_name => rows */
    private static function normalizeGridRows($rows)
    {
        $result = [];

        if (!is_array($rows)) {
            return $result;
        }

        foreach ($rows as $gridIndex => $grid) {
            if (!is_array($grid)) {
                continue;
            }

            /* prepared audit format: {grid_label, row, fields} */
            if (
                isset($grid['grid_label']) &&
                isset($grid['row']) &&
                array_key_exists('fields', $grid)
            ) {
                $gridLabel = self::formatGridTitle(null, $grid['grid_label']);
                $rowNumber = (int) $grid['row'];
                $fields = self::normalizeRowFields($grid['fields']);

                if (empty($fields) || $rowNumber < 1) {
                    continue;
                }

                $gridKey = $gridLabel ?: ('grid_' . $gridIndex);

                $result[$gridKey]['grid_name'] = null;
                $result[$gridKey]['grid_label'] = $gridLabel;
                $result[$gridKey]['rows'][$rowNumber] = [
                    'row_number' => $rowNumber,
                    'fields' => $fields,
                ];

                continue;
            }

            /* stored as flat [{key,value}, ...] wrapping grid_label/row/fields */
            if (isset($grid[0]) && is_array($grid[0]) && isset($grid[0]['key'])) {
                $unwrapped = [];

                foreach ($grid as $item) {
                    if (!is_array($item)) {
                        continue;
                    }

                    $key = $item['key'] ?? null;
                    if ($key !== null) {
                        $unwrapped[$key] = $item['value'] ?? null;
                    }
                }

                if (isset($unwrapped['grid_label'], $unwrapped['row'], $unwrapped['fields'])) {
                    $gridLabel = self::formatGridTitle(null, $unwrapped['grid_label']);
                    $rowNumber = (int) $unwrapped['row'];
                    $fields = self::normalizeRowFields($unwrapped['fields']);

                    if (!empty($fields) && $rowNumber > 0) {
                        $result[$gridLabel]['grid_name'] = null;
                        $result[$gridLabel]['grid_label'] = $gridLabel;
                        $result[$gridLabel]['rows'][$rowNumber] = [
                            'row_number' => $rowNumber,
                            'fields' => $fields,
                        ];
                    }

                    continue;
                }
            }

            $gridName = null;
            $gridLabel = null;
            $gridRows = [];

            /* legacy audit format: {name/grid_name, grid_label, rows} */
            foreach ($grid as $item) {
                if (!is_array($item)) {
                    continue;
                }

                $key = $item['key'] ?? null;
                $value = $item['value'] ?? null;

                if ($key === 'name' || $key === 'grid_name') {
                    $gridName = $value;
                    continue;
                }

                if ($key === 'grid_label') {
                    $gridLabel = $value;
                    continue;
                }

                if ($key !== 'rows' || !is_array($value)) {
                    continue;
                }

                foreach ($value as $rowIndex => $row) {
                    if (!is_array($row)) {
                        continue;
                    }

                    $fields = self::normalizeRowFields($row);

                    if (empty($fields)) {
                        continue;
                    }

                    $gridRows[$rowIndex + 1] = [
                        'row_number' => $rowIndex + 1,
                        'fields' => $fields,
                    ];
                }
            }

            if (empty($gridRows)) {
                continue;
            }

            $gridLabel = self::formatGridTitle($gridName, $gridLabel);
            $gridKey = $gridName ?: $gridLabel ?: ('grid_' . $gridIndex);

            $result[$gridKey] = [
                'grid_name' => $gridName,
                'grid_label' => $gridLabel,
                'rows' => $gridRows,
            ];
        }

        return $result;
    }

    /* grid record audit - one row per created/updated/deleted grid row, grouped by grid */
    private static function prepareGridAudit($audit, $oldValue, $newValue)
    {
        $oldGrid = self::normalizeGridRows(UserAuditHelper::extractGridRows($oldValue));
        $newGrid = self::normalizeGridRows(UserAuditHelper::extractGridRows($newValue));

        $gridKeys = array_unique(array_merge(array_keys($oldGrid), array_keys($newGrid)));

        $rows = [];

        foreach ($gridKeys as $gridKey) {
            $oldGridRows = $oldGrid[$gridKey]['rows'] ?? [];
            $newGridRows = $newGrid[$gridKey]['rows'] ?? [];

            $gridLabel =
                $newGrid[$gridKey]['grid_label']
                ?? $oldGrid[$gridKey]['grid_label']
                ?? UserAuditHelper::formatAuditFieldLabel($gridKey);

            $rowNumbers = array_unique(array_merge(array_keys($oldGridRows), array_keys($newGridRows)));
            sort($rowNumbers, SORT_NUMERIC);

            foreach ($rowNumbers as $rowNumber) {
                $oldRow = $oldGridRows[$rowNumber] ?? null;
                $newRow = $newGridRows[$rowNumber] ?? null;

                /* Resolve master instrument names for audit display */
                $oldFields = self::resolveMasterInstrumentGridFields(
                    $oldRow['fields'] ?? [],
                    $gridLabel
                );

                $newFields = self::resolveMasterInstrumentGridFields(
                    $newRow['fields'] ?? [],
                    $gridLabel
                );

                /* row deleted */
                if ($oldRow !== null && $newRow === null) {
                    $oldDisplay = UserAuditHelper::formatGridFieldsForAudit($oldFields);
                    if ($oldDisplay === null)
                        continue;

                    $rows[] = UserAuditHelper::makeAuditRow(
                        $audit,
                        $gridLabel . ' (Row ' . $rowNumber . ')',
                        $oldDisplay,
                        null,
                        'Deleted'
                    );

                    continue;
                }

                /* row created */
                if ($oldRow === null && $newRow !== null) {
                    $newDisplay = UserAuditHelper::formatGridFieldsForAudit($newFields);
                    if ($newDisplay === null)
                        continue;

                    $rows[] = UserAuditHelper::makeAuditRow(
                        $audit,
                        $gridLabel . ' (Row ' . $rowNumber . ')',
                        null,
                        $newDisplay,
                        'Created'
                    );

                    continue;
                }

                /* existing row - collect changed fields only */
                $changedOldFields = [];
                $changedNewFields = [];

                $fieldKeys = array_unique(array_merge(array_keys($oldFields), array_keys($newFields)));

                foreach ($fieldKeys as $fieldKey) {
                    $oldField = $oldFields[$fieldKey] ?? null;
                    $newField = $newFields[$fieldKey] ?? null;

                    $oldFieldValue = $oldField['value'] ?? null;
                    $newFieldValue = $newField['value'] ?? null;

                    if (
                        UserAuditHelper::isAuditEmptyValue($oldFieldValue) &&
                        UserAuditHelper::isAuditEmptyValue($newFieldValue)
                    ) {
                        continue;
                    }

                    if (UserAuditHelper::auditValuesAreSame($oldFieldValue, $newFieldValue)) {
                        continue;
                    }

                    $label = $newField['label'] ?? $oldField['label'] ?? UserAuditHelper::formatAuditFieldLabel($fieldKey);

                    if (!UserAuditHelper::isAuditEmptyValue($oldFieldValue)) {
                        $changedOldFields[] = ['label' => $label, 'value' => $oldFieldValue];
                    }

                    if (!UserAuditHelper::isAuditEmptyValue($newFieldValue)) {
                        $changedNewFields[] = ['label' => $label, 'value' => $newFieldValue];
                    }
                }

                if (empty($changedOldFields) && empty($changedNewFields)) {
                    continue;
                }

                $rows[] = UserAuditHelper::makeAuditRow(
                    $audit,
                    $gridLabel . ' (Row ' . $rowNumber . ')',
                    UserAuditHelper::formatGridFieldListForAudit($changedOldFields),
                    UserAuditHelper::formatGridFieldListForAudit($changedNewFields),
                    'Updated'
                );
            }
        }

        return $rows;
    }
    /* Prepare process record audit with stored field labels */
    private static function prepareProcessAudit($audit, $oldValue, $newValue)
    {
        $oldValue = is_array($oldValue) ? $oldValue : [];
        $newValue = is_array($newValue) ? $newValue : [];

        $oldData = self::normalizeProcessDataFields($oldValue['process_data'] ?? []);
        $newData = self::normalizeProcessDataFields($newValue['process_data'] ?? []);

        $rows = [];

        /* Compare dynamic process fields using technical keys */
        $fieldKeys = array_unique(array_merge(
            array_keys($oldData),
            array_keys($newData)
        ));

        foreach ($fieldKeys as $key) {
            $old = $oldData[$key]['value'] ?? null;
            $new = $newData[$key]['value'] ?? null;

            $label = $newData[$key]['label']
                ?? $oldData[$key]['label']
                ?? self::formatProcessAuditFieldLabel($key);

            /* Resolve instrument name instead of ID */
            if (self::isEquipmentInstrumentNameField($key)) {
                $old = self::resolveEquipmentInstrumentName($old);
                $new = self::resolveEquipmentInstrumentName($new);
            }

            if (UserAuditHelper::auditValuesAreSame($old, $new)) {
                continue;
            }

            if (
                UserAuditHelper::isAuditEmptyValue($old) &&
                UserAuditHelper::isAuditEmptyValue($new)
            ) {
                continue;
            }

            $rows[] = UserAuditHelper::makeAuditRow(
                $audit,
                $label,
                $old,
                $new
            );
        }

        /* Compare remaining top-level fields */
        $topLevelFields = array_unique(array_merge(
            array_keys($oldValue),
            array_keys($newValue)
        ));

        foreach ($topLevelFields as $field) {
            if (in_array($field, ['process_data', 'record_number', 'short_description'])) {
                continue;
            }

            $old = $oldValue[$field] ?? null;
            $new = $newValue[$field] ?? null;

            if (UserAuditHelper::auditValuesAreSame($old, $new)) {
                continue;
            }

            if (
                UserAuditHelper::isAuditEmptyValue($old) &&
                UserAuditHelper::isAuditEmptyValue($new)
            ) {
                continue;
            }

            /* Prepare attachment audit rows */
            if ($field === 'attachments') {
                foreach (self::prepareAttachmentAuditRows($audit, $old, $new) as $attachmentRow) {
                    $rows[] = $attachmentRow;
                }

                continue;
            }

            $rows[] = UserAuditHelper::makeAuditRow(
                $audit,
                FieldLabelHelper::getLabel('Process Record', $field),
                $old,
                $new
            );
        }

        return $rows;
    }

    /* identify equipment instrument name fields */
    private static function isEquipmentInstrumentNameField($label): bool
    {
        $normalized = strtolower(
            preg_replace('/[^a-z0-9]/', '', (string) $label)
        );

        return in_array($normalized, [
            'equipmentinstrumentname',
            'instrumentname',
        ], true);
    }

    /* resolve equipment instrument id to its actual name */
    private static function resolveEquipmentInstrumentName($value)
    {
        if ($value === null || $value === '') {
            return $value;
        }

        if (is_array($value)) {
            if (isset($value['value'])) {
                $value = $value['value'];
            } elseif (isset($value['id'])) {
                $value = $value['id'];
            } elseif (isset($value['name'])) {
                return $value['name'];
            }
        }

        if (is_object($value)) {
            if (isset($value->value)) {
                $value = $value->value;
            } elseif (isset($value->id)) {
                $value = $value->id;
            } elseif (isset($value->name)) {
                return $value->name;
            }
        }

        if (!is_numeric($value)) {
            return $value;
        }

        /* Resolve instrument name with ID number */
        /* memoized per request: the same instrument id repeats across audit rows and grid fields */
        $instrument = \App\Support\RequestCache::remember(
            'audit.instrument_master.' . $value,
            fn() => InstrumentMaster::where('id', $value)->first(['instrument_name', 'instrument_id_no'])
        );

        if (!$instrument) {
            return $value;
        }

        return $instrument->instrument_name
            . (!empty($instrument->instrument_id_no) ? ' (' . $instrument->instrument_id_no . ')' : '');
    }

    /* Format process field label when stored label is unavailable */
    private static function formatProcessAuditFieldLabel($label): string
    {
        $normalized = preg_replace('/[^a-z0-9]/', '', strtolower((string) $label));

        $labels = [
            'equipmentinstrumentname' => 'Equipment / Instrument Name',
            'equipmentinstrumentid' => 'Equipment / Instrument ID',
        ];

        return $labels[$normalized]
            ?? UserAuditHelper::formatAuditFieldLabel($label);
    }

    /* one audit row per attachment field */
    private static function prepareAttachmentAuditRows($audit, $oldAttachments, $newAttachments): array
    {
        $oldAttachments = self::normalizeAttachmentList($oldAttachments);
        $newAttachments = self::normalizeAttachmentList($newAttachments);

        $oldByField = self::groupAttachmentsByField($oldAttachments);
        $newByField = self::groupAttachmentsByField($newAttachments);

        $fields = array_unique(array_merge(array_keys($oldByField), array_keys($newByField)));
        $rows = [];

        foreach ($fields as $field) {
            $old = $oldByField[$field] ?? [];
            $new = $newByField[$field] ?? [];

            if (empty($old) && empty($new)) {
                continue;
            }

            $oldDisplay = UserAuditHelper::formatAttachmentAuditValue($old);
            $newDisplay = UserAuditHelper::formatAttachmentAuditValue($new);

            if (
                UserAuditHelper::isAuditEmptyValue($oldDisplay) &&
                UserAuditHelper::isAuditEmptyValue($newDisplay)
            ) {
                continue;
            }

            $rows[] = UserAuditHelper::makeAuditRow(
                $audit,
                self::getAttachmentFieldLabel($field),
                $oldDisplay,
                $newDisplay
            );
        }

        return $rows;
    }

    /* normalize attachment payload to a simple list */
    private static function normalizeAttachmentList($attachments): array
    {
        if ($attachments === null || $attachments === '') {
            return [];
        }

        if (is_string($attachments)) {
            $decoded = json_decode($attachments, true);
            $attachments = is_array($decoded) ? $decoded : [];
        }

        if (!is_array($attachments)) {
            return [];
        }

        if (isset($attachments['attachments'])) {
            $attachments = $attachments['attachments'];
        }

        if (
            isset($attachments['name']) ||
            isset($attachments['Name']) ||
            isset($attachments['url']) ||
            isset($attachments['Url'])
        ) {
            $attachments = [$attachments];
        }

        return array_values(array_filter($attachments, 'is_array'));
    }

    /* group attachments by their field name */
    private static function groupAttachmentsByField(array $attachments): array
    {
        $grouped = [];

        foreach ($attachments as $attachment) {
            $field =
                $attachment['attachment_field']
                ?? $attachment['Attachment Field']
                ?? $attachment['field']
                ?? $attachment['Field']
                ?? null;

            $field = $field ?: 'attachment';

            $grouped[$field][] = $attachment;
        }

        return $grouped;
    }

    /* display label for an attachment field */
    private static function getAttachmentFieldLabel($field): string
    {
        $normalized = preg_replace(
            '/[^a-z0-9]/',
            '',
            strtolower((string) $field)
        );

        $labels = [
            'attachment' => 'Attachment',
            'certificateattachment' => 'Certificate Attachment',
            'implementorattachment' => 'HOD / Designee Review Attachment',
            'hodreviewattachment' => 'HOD Review Attachment',
            'userdeptreviewattachment' => 'User Department Review Attachment',
            'userdeptsecondreviewattachment' => 'User Department Second Review Attachment',
            'engineerreviewattachment' => 'Engineering Department Review Attachment',
            'qareviewattachment' => 'QA Review Attachment',
            'qaapprovalattachment' => 'QA Approval Attachment',
            'cancellationattachment' => 'Cancellation Attachment',
        ];

        if (isset($labels[$normalized])) {
            return $labels[$normalized];
        }

        /* Format remaining attachment keys */
        $label = preg_replace('/([a-z0-9])([A-Z])/', '$1 $2', (string) $field);
        $label = str_replace(['_', '-'], ' ', $label);

        return ucwords(strtolower(trim($label)));
    }

    /* checklist record audit - one row per changed field */
    private static function prepareChecklistAudit($audit, $oldValue, $newValue)
    {
        $oldRow = (UserAuditHelper::extractChecklistRows($oldValue) ?: [[]])[0];
        $newRow = (UserAuditHelper::extractChecklistRows($newValue) ?: [[]])[0];

        $rows = [];
        $skip = ['id', 'row_id', 'checklist_record_id', 'process_record_id', 'created_at', 'updated_at'];

        foreach (array_unique(array_merge(array_keys($oldRow), array_keys($newRow))) as $key) {
            if (in_array(strtolower($key), $skip))
                continue;

            $old = $oldRow[$key] ?? null;
            $new = $newRow[$key] ?? null;

            if (UserAuditHelper::isAuditEmptyValue($old) && UserAuditHelper::isAuditEmptyValue($new))
                continue;
            if (UserAuditHelper::auditValuesAreSame($old, $new))
                continue;

            $rows[] = UserAuditHelper::makeAuditRow($audit, UserAuditHelper::formatAuditFieldLabel($key), $old, $new);
        }

        return $rows;
    }

    /* equipment master audit trail */
    public static function getEquipmentMasterAudit($recordId)
    {
        try {
            $audits = Audit::with('user')
                ->where('record_id', $recordId)
                ->where('model', 'App\Models\InstrumentMaster')
                ->orderBy('id', 'desc')
                ->get();

            $audits->transform(fn($audit) => [
                'id' => $audit->id,
                'user_id' => $audit->user_id,
                'user_name' => $audit->user?->name,
                'module' => $audit->module,
                'model' => $audit->model,
                'action' => $audit->action,
                'description' => $audit->description,
                'record_id' => $audit->record_id,
                'old_value' => UserAuditHelper::prepareAuditHistoryValue($audit->old_value),
                'new_value' => UserAuditHelper::prepareAuditHistoryValue($audit->new_value),
                'created_at' => UserAuditHelper::formatAuditDate($audit->created_at, 'd/m/Y H:i:s'),
            ]);

            return ResponseHelper::success($audits, 'Equipment Master audits fetched successfully.');
        } catch (\Exception $e) {
            return ResponseHelper::error('Failed to retrieve equipment master audits.', 500);
        }
    }
}