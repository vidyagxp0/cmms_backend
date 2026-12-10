<?php

namespace App\Services\User\PreventivePlanner;

use App\Helpers\FieldLabelHelper;
use App\Helpers\UserAuditHelper;
use Illuminate\Http\Request;
use App\Helpers\ResponseHelper;
use App\Models\Audit;
use App\Models\GridRecord;
use App\Models\ChecklistRecord;
use App\Models\ProcessRecord;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;

class PreventiveMaintenanceAuditService
{
    /* Get paginated and filtered audit trail */
    public static function getProcessRecordAudits($id, Request $request)
    {
        try {
            $perPage = 10;
            $page = max((int) $request->input('page', 1), 1);
            $search = trim((string) $request->input('search', ''));
            $fromDate = $request->input('from_date');
            $toDate = $request->input('to_date');

            $processRecord = ProcessRecord::with(['process', 'stage', 'department', 'initiator'])->findOrFail($id);

            /* Fetch grid records and weekly dates */
            $gridRecords = GridRecord::where('process_record_id', $id)
                ->get(['id', 'week_dates_data']);

            $gridRecordIds = $gridRecords->pluck('id');

            $weekDatesByGridRecordId = $gridRecords->mapWithKeys(function ($gridRecord) {
                $dates = $gridRecord->week_dates_data;

                if (is_string($dates)) {
                    $decoded = json_decode($dates, true);
                    $dates = is_array($decoded) ? $decoded : [];
                }

                return [$gridRecord->id => is_array($dates) ? $dates : []];
            });

            /* Fetch checklist records */
            $checklistRecordIds = ChecklistRecord::where('process_record_id', $id)->pluck('id');

            $processAuditQuery = Audit::with('user')->where('record_id', $id)->where('model', ProcessRecord::class);
            $gridAuditQuery = Audit::with('user')->where('model', GridRecord::class)->whereIn('record_id', $gridRecordIds);
            $checklistAuditQuery = Audit::with('user')->where('model', ChecklistRecord::class)->whereIn('record_id', $checklistRecordIds);

            /* Apply date range filters */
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

            /* Merge audit records */
            $audits = $processAuditQuery->get()
                ->concat($gridAuditQuery->get())
                ->concat($checklistAuditQuery->get())
                ->sortByDesc(fn($audit) => (int) $audit->id)
                ->values();

            $auditRows = [];

            /* Prepare audit display rows */
            foreach ($audits as $audit) {
                $oldValue = UserAuditHelper::prepareAuditHistoryValue($audit->old_value);
                $newValue = UserAuditHelper::prepareAuditHistoryValue($audit->new_value);

                if (strtolower(trim($audit->action)) === 'activity performed') {
                    $activityRow = UserAuditHelper::prepareActivityAudit($audit, $oldValue, $newValue);

                    if ($activityRow) $auditRows[] = $activityRow;

                    continue;
                }

                if ($audit->model === ProcessRecord::class) {
                    foreach (self::prepareProcessAudit($audit, $oldValue, $newValue) as $row) {
                        $auditRows[] = $row;
                    }

                    continue;
                }

                if ($audit->model === GridRecord::class) {
                    $weekDatesData = $weekDatesByGridRecordId[$audit->record_id] ?? [];

                    foreach (self::prepareGridAudit($audit, $oldValue, $newValue, $weekDatesData) as $row) {
                        $auditRows[] = $row;
                    }

                    continue;
                }

                if ($audit->model === ChecklistRecord::class) {
                    foreach (self::prepareChecklistAudit($audit, $oldValue, $newValue) as $row) {
                        $auditRows[] = $row;
                    }

                    continue;
                }
            }

            /* Apply search filter */
            if ($search !== '') {
                $searchLower = strtolower($search);

                $auditRows = array_values(array_filter($auditRows, function ($row) use ($searchLower) {
                    return str_contains(strtolower((string) ($row['module'] ?? '')), $searchLower)
                        || str_contains(strtolower((string) ($row['responsible_person'] ?? '')), $searchLower)
                        || str_contains(strtolower((string) ($row['field'] ?? '')), $searchLower);
                }));
            }

            /* Sort newest audit first */
            usort($auditRows, fn($a, $b) => (int) ($b['id'] ?? 0) <=> (int) ($a['id'] ?? 0));

            /* Prepare pagination */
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
            \Log::error('AUDIT HISTORY ERROR', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);

            return ResponseHelper::error($e->getMessage() . ' | Line: ' . $e->getLine(), 500);
        }
    }

    /* Prepare process record audit */
    private static function prepareProcessAudit($audit, $oldValue, $newValue)
    {
        $oldValue = is_array($oldValue) ? $oldValue : [];
        $newValue = is_array($newValue) ? $newValue : [];

        $oldData = UserAuditHelper::getProcessDataValues($oldValue['process_data'] ?? []);
        $newData = UserAuditHelper::getProcessDataValues($newValue['process_data'] ?? []);

        $oldData = is_array($oldData) ? $oldData : [];
        $newData = is_array($newData) ? $newData : [];

        $rows = [];

        /* Compare dynamic process fields */
        foreach (array_unique(array_merge(array_keys($oldData), array_keys($newData))) as $label) {
            $old = $oldData[$label] ?? null;
            $new = $newData[$label] ?? null;

            if (UserAuditHelper::auditValuesAreSame($old, $new)) continue;
            if (UserAuditHelper::isAuditEmptyValue($old) && UserAuditHelper::isAuditEmptyValue($new)) continue;

            $rows[] = UserAuditHelper::makeAuditRow($audit, $label, $old, $new);
        }

        /* Compare remaining process fields */
        foreach (array_unique(array_merge(array_keys($oldValue), array_keys($newValue))) as $field) {
            if (in_array($field, ['process_data', 'record_number', 'short_description'])) continue;

            $old = $oldValue[$field] ?? null;
            $new = $newValue[$field] ?? null;

            if (UserAuditHelper::auditValuesAreSame($old, $new)) continue;
            if (UserAuditHelper::isAuditEmptyValue($old) && UserAuditHelper::isAuditEmptyValue($new)) continue;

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

    /* Prepare attachment audit rows */
    private static function prepareAttachmentAuditRows($audit, $oldAttachments, $newAttachments): array
    {
        $oldAttachments = self::normalizeAttachmentList($oldAttachments);
        $newAttachments = self::normalizeAttachmentList($newAttachments);

        $oldByField = self::groupAttachmentsByField($oldAttachments);
        $newByField = self::groupAttachmentsByField($newAttachments);

        $oldByField = is_array($oldByField) ? $oldByField : [];
        $newByField = is_array($newByField) ? $newByField : [];

        $fields = array_unique(array_merge(array_keys($oldByField), array_keys($newByField)));
        $rows = [];

        foreach ($fields as $field) {
            $old = $oldByField[$field] ?? [];
            $new = $newByField[$field] ?? [];

            if (empty($old) && empty($new)) continue;

            $oldDisplay = self::formatAttachmentAuditValue($old);
            $newDisplay = self::formatAttachmentAuditValue($new);

            if (UserAuditHelper::isAuditEmptyValue($oldDisplay) && UserAuditHelper::isAuditEmptyValue($newDisplay)) continue;

            $rows[] = UserAuditHelper::makeAuditRow(
                $audit,
                self::getAttachmentFieldLabel($field),
                $oldDisplay,
                $newDisplay
            );
        }

        return $rows;
    }

    /* Normalize attachment list */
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
            isset($attachments['Url']) ||
            isset($attachments['Field']) ||
            isset($attachments['field'])
        ) {
            $attachments = [$attachments];
        }

        return array_values(array_filter($attachments, 'is_array'));
    }

    /* Group attachments by field */
    private static function groupAttachmentsByField(array $attachments): array
    {
        $grouped = [];

        foreach ($attachments as $attachment) {
            $field = $attachment['attachment_field']
                ?? $attachment['Attachment Field']
                ?? $attachment['field']
                ?? $attachment['Field']
                ?? null;

            $field = $field ?: 'attachment';

            $grouped[$field][] = $attachment;
        }

        return $grouped;
    }

    /* Resolve attachment field label */
    private static function getAttachmentFieldLabel($field): string
    {
        $labels = [
            'attachment' => 'Attachment',
            'hod_review_attachment' => 'HOD / Designee Review Attachment',
            'user_dept_review_attachment' => 'User Department Review Attachment',
            'qa_review_attachment' => 'QA Review Attachment',
        ];

        if (isset($labels[$field])) {
            return $labels[$field];
        }

        return UserAuditHelper::formatAuditFieldLabel($field);
    }

    /* Format attachment audit value */
    private static function formatAttachmentAuditValue($attachments)
    {
        if ($attachments === null || $attachments === '') {
            return null;
        }

        if (is_string($attachments)) {
            $decoded = json_decode($attachments, true);
            $attachments = is_array($decoded) ? $decoded : [];
        }

        if (!is_array($attachments)) {
            return null;
        }

        $result = [];

        foreach ($attachments as $attachment) {
            if (!is_array($attachment)) continue;

            $name = $attachment['name'] ?? $attachment['Name'] ?? null;

            if (!$name) continue;

            $result[] = [
                'name' => $name,
                'url' => $attachment['url'] ?? $attachment['Url'] ?? null,
            ];
        }

        return empty($result) ? null : $result;
    }

    /* Prepare grid record audit */
    private static function prepareGridAudit($audit, $oldValue, $newValue, array $weekDatesData = [])
    {
        $oldGrid = self::normalizeGridRows(
            UserAuditHelper::extractGridRows($oldValue),
            $weekDatesData
        );

        $newGrid = self::normalizeGridRows(
            UserAuditHelper::extractGridRows($newValue),
            $weekDatesData
        );

        $oldGrid = is_array($oldGrid) ? $oldGrid : [];
        $newGrid = is_array($newGrid) ? $newGrid : [];

        $rowNumbers = array_unique(array_merge(array_keys($oldGrid), array_keys($newGrid)));

        sort($rowNumbers, SORT_NUMERIC);

        $rows = [];

        foreach ($rowNumbers as $rowNumber) {
            $oldRow = $oldGrid[$rowNumber] ?? null;
            $newRow = $newGrid[$rowNumber] ?? null;

            $oldFields = is_array($oldRow) && is_array($oldRow['fields'] ?? null)
                ? $oldRow['fields']
                : [];

            $newFields = is_array($newRow) && is_array($newRow['fields'] ?? null)
                ? $newRow['fields']
                : [];

            /* Handle deleted grid row */
            if ($oldRow !== null && $newRow === null) {
                $oldDisplay = UserAuditHelper::formatGridFieldsForAudit($oldFields);

                if ($oldDisplay === null) continue;

                $rows[] = UserAuditHelper::makeAuditRow(
                    $audit,
                    'Row ' . $rowNumber,
                    $oldDisplay,
                    null,
                    'Deleted'
                );

                continue;
            }

            /* Handle created grid row */
            if ($oldRow === null && $newRow !== null) {
                $newDisplay = UserAuditHelper::formatGridFieldsForAudit($newFields);

                if ($newDisplay === null) continue;

                $rows[] = UserAuditHelper::makeAuditRow(
                    $audit,
                    'Row ' . $rowNumber,
                    null,
                    $newDisplay,
                    'Created'
                );

                continue;
            }

            /* Collect changed grid fields */
            $changedOldFields = [];
            $changedNewFields = [];

            foreach (array_unique(array_merge(array_keys($oldFields), array_keys($newFields))) as $fieldKey) {
                $oldField = $oldFields[$fieldKey] ?? null;
                $newField = $newFields[$fieldKey] ?? null;

                $oldField = is_array($oldField) ? $oldField : [];
                $newField = is_array($newField) ? $newField : [];

                $oldFieldValue = $oldField['value'] ?? null;
                $newFieldValue = $newField['value'] ?? null;

                if (UserAuditHelper::isAuditEmptyValue($oldFieldValue) && UserAuditHelper::isAuditEmptyValue($newFieldValue)) continue;
                if (UserAuditHelper::auditValuesAreSame($oldFieldValue, $newFieldValue)) continue;

                $label = $newField['label']
                    ?? $oldField['label']
                    ?? UserAuditHelper::formatAuditFieldLabel($fieldKey);

                if (!UserAuditHelper::isAuditEmptyValue($oldFieldValue)) {
                    $changedOldFields[] = [
                        'label' => $label,
                        'value' => $oldFieldValue,
                    ];
                }

                if (!UserAuditHelper::isAuditEmptyValue($newFieldValue)) {
                    $changedNewFields[] = [
                        'label' => $label,
                        'value' => $newFieldValue,
                    ];
                }
            }

            if (empty($changedOldFields) && empty($changedNewFields)) continue;

            $rows[] = UserAuditHelper::makeAuditRow(
                $audit,
                'Row ' . $rowNumber,
                UserAuditHelper::formatGridFieldListForAudit($changedOldFields),
                UserAuditHelper::formatGridFieldListForAudit($changedNewFields),
                'Updated'
            );
        }

        return $rows;
    }

    /* Prepare checklist audit question-wise */
    private static function prepareChecklistAudit($audit, $oldValue, $newValue): array
    {
        $oldRows = UserAuditHelper::extractChecklistRows($oldValue);
        $newRows = UserAuditHelper::extractChecklistRows($newValue);

        $oldQuestions = self::normalizeChecklistAuditRows($oldRows);
        $newQuestions = self::normalizeChecklistAuditRows($newRows);

        /* Fetch checklist details */
        $checklist = ChecklistRecord::find($audit->record_id);
        $checklistData = $checklist?->checklist_data ?? [];

        if (is_string($checklistData)) {
            $checklistData = json_decode($checklistData, true) ?? [];
        }

        $checklistData = is_array($checklistData) ? $checklistData : [];

        $checklistName = $checklistData['checklist_name'] ?? 'Checklist';
        $checklistQuestions = self::normalizeChecklistAuditRows($checklistData);

        $rows = [];

        /* Compare checklist questions */
        foreach (array_unique(array_merge(array_keys($oldQuestions), array_keys($newQuestions))) as $questionId) {
            $oldQuestion = $oldQuestions[$questionId] ?? [];
            $newQuestion = $newQuestions[$questionId] ?? [];

            $question = $newQuestion['question']
                ?? $oldQuestion['question']
                ?? $checklistQuestions[$questionId]['question']
                ?? 'Question ' . $questionId;

            $oldColumns = $oldQuestion['values'] ?? [];
            $newColumns = $newQuestion['values'] ?? [];

            $oldValues = [];
            $newValues = [];

            /* Collect changed checklist columns */
            foreach (array_unique(array_merge(array_keys($oldColumns), array_keys($newColumns))) as $columnId) {
                $oldColumn = $oldColumns[$columnId] ?? [];
                $newColumn = $newColumns[$columnId] ?? [];

                $old = $oldColumn['value'] ?? null;
                $new = $newColumn['value'] ?? null;

                if (UserAuditHelper::auditValuesAreSame($old, $new)) continue;

                $columnName = $newColumn['column_name']
                    ?? $oldColumn['column_name']
                    ?? 'Column ' . $columnId;

                $oldDisplay = self::formatChecklistAuditValue($old);
                $newDisplay = self::formatChecklistAuditValue($new);

                /* Skip unchanged display values */
                if ($oldDisplay === $newDisplay) continue;

                if ($oldDisplay !== null) {
                    $oldValues[] = $columnName . ': ' . $oldDisplay;
                }

                if ($newDisplay !== null) {
                    $newValues[] = $columnName . ': ' . $newDisplay;
                }
            }

            if (empty($oldValues) && empty($newValues)) continue;

            /* Prepare one audit row per question */
            $rows[] = UserAuditHelper::makeAuditRow(
                $audit,
                $checklistName . ' - ' . $question,
                !empty($oldValues) ? implode(' | ', $oldValues) : null,
                !empty($newValues) ? implode(' | ', $newValues) : null
            );
        }

        return $rows;
    }

    /* Normalize checklist questions and values */
    private static function normalizeChecklistAuditRows($rows): array
    {
        if (is_string($rows)) {
            $rows = json_decode($rows, true);
        }

        if (!is_array($rows)) {
            return [];
        }

        $rows = $rows['questions'] ?? $rows['Questions'] ?? $rows;

        if (
            isset($rows['question_id']) ||
            isset($rows['Question Id']) ||
            isset($rows['Question ID'])
        ) {
            $rows = [$rows];
        }

        $result = [];

        foreach ($rows as $index => $row) {
            if (!is_array($row)) continue;

            $questionId = $row['question_id']
                ?? $row['Question Id']
                ?? $row['Question ID']
                ?? ($index + 1);

            $question = $row['question']
                ?? $row['Question']
                ?? null;

            $values = $row['values']
                ?? $row['Values']
                ?? [];

            if (is_string($values)) {
                $values = json_decode($values, true);
            }

            if (!is_array($values)) continue;

            $columns = [];

            /* Normalize checklist columns */
            foreach ($values as $columnIndex => $column) {
                if (!is_array($column)) continue;

                $columnId = $column['column_id']
                    ?? $column['Column Id']
                    ?? $column['Column ID']
                    ?? ($columnIndex + 1);

                $columns[$columnId] = [
                    'column_name' => $column['column_name']
                        ?? $column['Column Name']
                        ?? 'Column ' . $columnId,
                    'value' => $column['value']
                        ?? $column['Value']
                        ?? null,
                ];
            }

            $result[$questionId] = [
                'question' => $question,
                'values' => $columns,
            ];
        }

        return $result;
    }

    /* Format checklist audit values */
    private static function formatChecklistAuditValue($value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_string($value)) {
            $decoded = json_decode($value, true);

            if (is_array($decoded)) {
                $value = $decoded;
            }
        }

        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }

        if (is_scalar($value)) {
            return (string) $value;
        }

        if (!is_array($value)) {
            return null;
        }

        $details = [];

        /* Format nested values and exclude internal flags */
        foreach ($value as $key => $item) {
            $normalizedKey = strtolower(str_replace(['_', ' '], '', (string) $key));

            if (in_array($normalizedKey, ['checked', 'authenticated'], true)) {
                continue;
            }

            $formattedValue = self::formatChecklistAuditValue($item);

            if ($formattedValue === null) continue;

            if (is_int($key)) {
                $details[] = $formattedValue;
                continue;
            }

            $label = match ($normalizedKey) {
                'signedby' => 'Signed By',
                'signedat' => 'Signed At',
                default => UserAuditHelper::formatAuditFieldLabel($key),
            };

            $details[] = $label . ': ' . $formattedValue;
        }

        return !empty($details) ? implode(' | ', $details) : null;
    }

    /* Format weekly preventive schedule */
    private static function formatWeeklyPreventiveForAudit($weeklyValue, array $weekDatesData): ?string
    {
        if (is_string($weeklyValue)) {
            $decoded = json_decode($weeklyValue, true);
            $weeklyValue = is_array($decoded) ? $decoded : [];
        }

        if (!is_array($weeklyValue)) {
            return null;
        }

        if (isset($weeklyValue['value']) && is_array($weeklyValue['value'])) {
            $weeklyValue = $weeklyValue['value'];
        }

        $months = [
            'Jan' => 'January',
            'Feb' => 'February',
            'Mar' => 'March',
            'Apr' => 'April',
            'May' => 'May',
            'Jun' => 'June',
            'Jul' => 'July',
            'Aug' => 'August',
            'Sep' => 'September',
            'Oct' => 'October',
            'Nov' => 'November',
            'Dec' => 'December',
        ];

        $lines = [];

        foreach ($months as $monthKey => $monthName) {
            $weeks = $weeklyValue[$monthKey] ?? $weeklyValue[$monthName] ?? [];

            if (is_array($weeks) && isset($weeks['value']) && is_array($weeks['value'])) {
                $weeks = $weeks['value'];
            }

            if (!is_array($weeks)) continue;

            $dates = $weekDatesData[$monthKey] ?? $weekDatesData[$monthName] ?? [];

            if (is_string($dates)) {
                $decodedDates = json_decode($dates, true);
                $dates = is_array($decodedDates) ? $decodedDates : [];
            }

            if (!is_array($dates)) {
                $dates = [];
            }

            for ($weekIndex = 0; $weekIndex < 5; $weekIndex++) {
                $week = $weeks[$weekIndex] ?? $weeks[(string) $weekIndex] ?? [];

                if (is_string($week)) {
                    $decodedWeek = json_decode($week, true);
                    $week = is_array($decodedWeek) ? $decodedWeek : [];
                }

                if (!is_array($week)) continue;

                if (isset($week['value']) && is_array($week['value'])) {
                    $week = $week['value'];
                }

                $planned = $week['planned']
                    ?? $week['Planned']
                    ?? $week['P']
                    ?? null;

                $actual = $week['actual']
                    ?? $week['Actual']
                    ?? $week['executed']
                    ?? $week['Executed']
                    ?? $week['A']
                    ?? null;

                if (is_array($planned) && array_key_exists('value', $planned)) {
                    $planned = $planned['value'];
                }

                if (is_array($actual) && array_key_exists('value', $actual)) {
                    $actual = $actual['value'];
                }

                if (UserAuditHelper::isAuditEmptyValue($planned) && UserAuditHelper::isAuditEmptyValue($actual)) {
                    continue;
                }

                $date = $dates[$weekIndex] ?? null;
                $dateLabel = '-';

                if (is_string($date) && trim($date) !== '') {
                    try {
                        $dateLabel = Carbon::parse($date)->format('d/m/Y');
                    } catch (\Exception $e) {
                        $dateLabel = $date;
                    }
                }

                $plannedLabel = UserAuditHelper::isAuditEmptyValue($planned)
                    ? '-'
                    : UserAuditHelper::formatAuditNestedValue($planned);

                $actualLabel = UserAuditHelper::isAuditEmptyValue($actual)
                    ? '-'
                    : UserAuditHelper::formatAuditNestedValue($actual);

                $lines[] = $monthName . ' — Week ' . ($weekIndex + 1)
                    . ' — Date: ' . $dateLabel
                    . ' — Planned (P): ' . $plannedLabel
                    . ' — Actual (A): ' . $actualLabel;
            }
        }

        return empty($lines) ? null : implode("\n", $lines);
    }

    /* Normalize grid rows and field labels */
    private static function normalizeGridRows($rows, array $weekDatesData = [])
    {
        $result = [];

        if (!is_array($rows)) return $result;

        foreach ($rows as $index => $row) {
            if (!is_array($row)) continue;

            $rowNumber = $index + 1;
            $fields = [];

            foreach ($row as $item) {
                if (!is_array($item)) continue;

                $key = $item['key'] ?? null;
                $value = $item['value'] ?? null;

                /* Resolve grid row number */
                if ($key === 'row') {
                    if ($value !== null && $value !== '') {
                        $rowNumber = (int) $value;
                    }

                    continue;
                }

                /* Normalize nested grid fields */
                if ($key === 'fields') {
                    if (!is_array($value)) continue;

                    foreach ($value as $field) {
                        if (!is_array($field)) continue;

                        $fieldKey = $field['key'] ?? $field['Key'] ?? null;

                        if (!$fieldKey) continue;

                        $fieldValue = array_key_exists('value', $field)
                            ? $field['value']
                            : ($field['Value'] ?? null);

                        if (strtolower((string) $fieldKey) === 'weeklypreventive') {
                            $fieldValue = self::formatWeeklyPreventiveForAudit(
                                $fieldValue,
                                $weekDatesData
                            );
                        }

                        $fields[$fieldKey] = [
                            'label' => strtolower((string) $fieldKey) === 'weeklypreventive'
                                ? 'Weekly Preventive Schedule'
                                : UserAuditHelper::getGridFieldLabel($fieldKey),
                            'value' => $fieldValue,
                        ];
                    }

                    continue;
                }

                /* Normalize flat grid fields */
                if ($key) {
                    if (strtolower((string) $key) === 'weeklypreventive') {
                        $value = self::formatWeeklyPreventiveForAudit(
                            $value,
                            $weekDatesData
                        );
                    }

                    $fields[$key] = [
                        'label' => strtolower((string) $key) === 'weeklypreventive'
                            ? 'Weekly Preventive Schedule'
                            : UserAuditHelper::getGridFieldLabel($key),
                        'value' => $value,
                    ];
                }
            }

            $result[$rowNumber] = [
                'row_number' => $rowNumber,
                'fields' => $fields,
            ];
        }

        return $result;
    }

    /* Fetch equipment master audit trail */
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