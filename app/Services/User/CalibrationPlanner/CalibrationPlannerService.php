<?php

namespace App\Services\User\CalibrationPlanner;

use App\Helpers\ResponseHelper;
use App\Helpers\StageMoveLogHelper;
use App\Services\Notification\ActivityNotificationService;
use App\Services\User\StageValidation\StageValidationService;
use App\Services\User\ProcessRecordService;
use App\Http\Requests\User\RecordActivityRequest;
use App\Models\ProcessRecord;
use App\Helpers\UserAuditHelper;
use App\Models\Stage;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use App\Models\Activity;
use App\Models\RecordActivityHistory;
use Illuminate\Support\Facades\Auth;
use App\Models\GridRecord;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Carbon\Carbon;

class CalibrationPlannerService
{
    /* create a new process record */
    public static function storeCalibrationProcessData(Request $request)
    {
        DB::beginTransaction();

        try {
            $stageExists = Stage::where('id', $request->stage_id)
                ->where('process_id', $request->process_id)
                ->exists();

            if (!$stageExists) {
                DB::rollBack();

                return ResponseHelper::error(
                    'Selected stage does not belong to the selected process.',
                    422
                );
            }

            $recordNumber = ProcessRecordService::getGeneratedRecordNumber(
                $request->process_id
            );

            $processData = is_array($request->process_data)
                ? $request->process_data
                : [];

            $recordNumberFound = false;

            foreach ($processData as &$field) {
                if (
                    is_array($field) &&
                    ($field['key'] ?? null) === 'recordNumber'
                ) {
                    $field['value'] = $recordNumber;
                    $recordNumberFound = true;
                    break;
                }
            }
            unset($field);

            if (!$recordNumberFound) {
                $processData[] = [
                    'key' => 'recordNumber',
                    'label' => 'Record Number',
                    'value' => $recordNumber,
                ];
            }

            $processRecord = ProcessRecord::create([
                'process_id' => $request->process_id,
                'stage_id' => $request->stage_id,
                'department_id' => $request->department_id,
                'initiator_id' => $request->initiator_id,
                'short_description' => $request->short_description,
                'initiation_date' => $request->initiation_date,
                'row_id' => $request->row_id,
                'child_type' => $request->childType,
                'process_data' => $processData,
            ]);

            /* Store grid rows with row_id */
            if (
                $request->has('gridData') &&
                is_array($request->gridData) &&
                !empty($request->gridData)
            ) {
                $gridData = $request->gridData;

                $gridRecord = GridRecord::create([
                    'process_record_id' => $processRecord->id,
                    'grid_data' => $gridData,
                ]);

                UserAuditHelper::log(
                    'Grid Record',
                    'Created',
                    'Grid data created successfully.',
                    $gridRecord->id,
                    null,
                    [
                        'process_record_id' => $gridRecord->process_record_id,
                        'grid_data' => $gridRecord->grid_data,
                    ],
                    GridRecord::class
                );
            }

            UserAuditHelper::log(
                'Process Record',
                'Created',
                'Process record created successfully.',
                $processRecord->id,
                null,
                ['process_data' => $processData],
                ProcessRecord::class
            );

            DB::commit();

            $processRecord->load([
                'process',
                'stage',
                'department',
                'initiator',
            ]);

            /* Send creation email to users sharing the initiators roles */
            ActivityNotificationService::notifyCreated(
                $processRecord,
                (int) $request->initiator_id
            );

            return ResponseHelper::success(
                $processRecord,
                'Process record created successfully.',
                201
            );
        } catch (\Exception $e) {
            DB::rollBack();

            info('Error in CalibrationPlannerService@storeCalibrationProcessData', [
                'error' => $e->getMessage(),
            ]);

            return ResponseHelper::error(
                $e->getMessage(),
                500
            );
        }
    }

    /* update an existing process record and log the diff */
    public static function updateCalibrationPlannerRecord(Request $request, $id)
    {
        DB::beginTransaction();

        try {
            $processRecord = ProcessRecord::findOrFail($id);

            $processId = $request->has('process_id')
                ? $request->process_id
                : $processRecord->process_id;

            $stageId = $processRecord->stage_id;

            $stageExists = Stage::where('id', $stageId)
                ->where('process_id', $processId)
                ->exists();

            if (!$stageExists) {
                DB::rollBack();

                return ResponseHelper::error(
                    'Current stage does not belong to the selected process.',
                    422
                );
            }

            $oldValue = [];
            $newValue = [];
            $updateData = [];

            $requestProcessData = is_array($request->process_data)
                ? $request->process_data
                : [];

            $hasShortDescriptionInProcessData = self::processDataHasKey(
                $requestProcessData,
                'short_description'
            );

            $scalarFieldsMap = [
                'process_id' => [
                    'key' => 'process_id',
                    'label' => 'Process',
                    'resolver' => fn($value) =>
                        \App\Models\Process::where('id', $value)->value('name'),
                ],
                'department_id' => [
                    'key' => 'department_id',
                    'label' => 'Department',
                    'resolver' => fn($value) =>
                        \App\Models\Department::where('id', $value)->value('name'),
                ],
                'initiator_id' => [
                    'key' => 'initiator_id',
                    'label' => 'Initiator',
                    'resolver' => fn($value) =>
                        User::where('id', $value)->value('name'),
                ],
            ];

            foreach ($scalarFieldsMap as $field => $meta) {
                if (!$request->has($field)) {
                    continue;
                }

                $oldFieldValue = $processRecord->{$field};
                $newFieldValue = $request->{$field};

                if ($oldFieldValue == $newFieldValue) {
                    continue;
                }

                $oldValue['process_data'][] = [
                    'key' => $meta['key'],
                    'label' => $meta['label'],
                    'value' => $oldFieldValue
                        ? ($meta['resolver'])($oldFieldValue)
                        : null,
                ];

                $newValue['process_data'][] = [
                    'key' => $meta['key'],
                    'label' => $meta['label'],
                    'value' => $newFieldValue
                        ? ($meta['resolver'])($newFieldValue)
                        : null,
                ];

                $updateData[$field] = $newFieldValue;
            }

            if (
                $request->has('short_description') &&
                $request->short_description != $processRecord->short_description
            ) {
                $updateData['short_description'] = $request->short_description;

                if (!$hasShortDescriptionInProcessData) {
                    $oldValue['process_data'][] = [
                        'key' => 'short_description',
                        'label' => 'Short Description',
                        'value' => $processRecord->short_description,
                    ];

                    $newValue['process_data'][] = [
                        'key' => 'short_description',
                        'label' => 'Short Description',
                        'value' => $request->short_description,
                    ];
                }
            }

            /* Process data */
            if ($request->has('process_data')) {
                $oldProcessData = is_array($processRecord->process_data)
                    ? $processRecord->process_data
                    : [];

                $newProcessData = self::preserveExistingAttachmentValues(
                    $oldProcessData,
                    $requestProcessData
                );

                [$processOldChanges, $processNewChanges] =
                    self::getProcessDataChanges(
                        $oldProcessData,
                        $newProcessData
                    );

                if (!empty($processOldChanges)) {
                    $oldValue['process_data'] = array_merge(
                        $oldValue['process_data'] ?? [],
                        $processOldChanges
                    );
                }

                if (!empty($processNewChanges)) {
                    $newValue['process_data'] = array_merge(
                        $newValue['process_data'] ?? [],
                        $processNewChanges
                    );
                }

                if ($oldProcessData != $newProcessData) {
                    $updateData['process_data'] = $newProcessData;
                }
            }

            if (!empty($updateData)) {
                $processRecord->update($updateData);
            }

            /* Process record audit */
            if (!empty($newValue) || !empty($oldValue)) {
                UserAuditHelper::log(
                    'Process Record',
                    'Updated',
                    'Process record updated successfully.',
                    $processRecord->id,
                    !empty($oldValue) ? $oldValue : null,
                    !empty($newValue) ? $newValue : null,
                    ProcessRecord::class
                );
            }

            /* Grid data */
            if ($request->has('gridData')) {
                $gridData = is_array($request->gridData)
                    ? $request->gridData
                    : [];

                $gridRecord = GridRecord::where(
                    'process_record_id',
                    $processRecord->id
                )->first();

                if ($gridRecord) {
                    $oldGridData = is_array($gridRecord->grid_data)
                        ? $gridRecord->grid_data
                        : [];

                    /* Compare grid rows before saving */
                    $oldGridDataForAudit = self::appendNextPlannedDate(
                        $oldGridData
                    );

                    $newGridDataForAudit = self::appendNextPlannedDate(
                        $gridData
                    );

                    /* Compare grid audit values */
                    $gridChanges = self::getGridDataChanges(
                        $oldGridDataForAudit,
                        $newGridDataForAudit
                    );

                    /* Deleted rows */
                    if (!empty($gridChanges['deleted'])) {
                        UserAuditHelper::log(
                            'Grid Record',
                            'Deleted',
                            'Grid row deleted successfully.',
                            $gridRecord->id,
                            [
                                'process_record_id' => $processRecord->id,
                                'grid_data' => $gridChanges['deleted'],
                            ],
                            null,
                            GridRecord::class
                        );
                    }

                    /* Updated rows */
                    if (
                        !empty($gridChanges['updated_old']) ||
                        !empty($gridChanges['updated_new'])
                    ) {
                        UserAuditHelper::log(
                            'Grid Record',
                            'Updated',
                            'Grid data updated successfully.',
                            $gridRecord->id,
                            [
                                'process_record_id' => $processRecord->id,
                                'grid_data' => $gridChanges['updated_old'],
                            ],
                            [
                                'process_record_id' => $processRecord->id,
                                'grid_data' => $gridChanges['updated_new'],
                            ],
                            GridRecord::class
                        );
                    }

                    /* Created rows */
                    if (!empty($gridChanges['created'])) {
                        UserAuditHelper::log(
                            'Grid Record',
                            'Created',
                            'Grid row created successfully.',
                            $gridRecord->id,
                            null,
                            [
                                'process_record_id' => $processRecord->id,
                                'grid_data' => $gridChanges['created'],
                            ],
                            GridRecord::class
                        );
                    }

                    /* Preserve row_id in database JSON */
                    $gridDataForSave = $gridData;

                    if ($oldGridData != $gridDataForSave) {
                        $gridRecord->update([
                            'grid_data' => $gridDataForSave,
                        ]);
                    }
                } elseif (!empty($gridData)) {
                    /* Preserve row_id for newly created grid records */
                    $gridDataForSave = $gridData;

                    $gridRecord = GridRecord::create([
                        'process_record_id' => $processRecord->id,
                        'grid_data' => $gridDataForSave,
                    ]);

                    UserAuditHelper::log(
                        'Grid Record',
                        'Created',
                        'Grid data created successfully.',
                        $gridRecord->id,
                        null,
                        [
                            'process_record_id' => $processRecord->id,
                            'grid_data' => $gridDataForSave,
                        ],
                        GridRecord::class
                    );
                }
            }

            DB::commit();

            $processRecord->load([
                'process',
                'stage',
                'department',
                'initiator',
            ]);

            return ResponseHelper::success(
                $processRecord,
                'Process record updated successfully.'
            );
        } catch (\Exception $e) {
            DB::rollBack();

            info(
                'Error in CalibrationPlannerService@updateCalibrationPlannerRecord',
                [
                    'error' => $e->getMessage(),
                ]
            );

            return ResponseHelper::error(
                'Failed to update process record.',
                500
            );
        }
    }

    /* check if a process_data key already exists */
    private static function processDataHasKey(array $processData, string $key): bool
    {
        foreach ($processData as $field) {
            if (is_array($field) && ($field['key'] ?? null) === $key)
                return true;
        }
        return false;
    }

    /* preserve attachment values already stored on the record */
    private static function preserveExistingAttachmentValues(array $oldData, array $newData): array
    {
        $oldFields = self::indexProcessData($oldData);
        $newFields = self::indexProcessData($newData);

        foreach ($oldFields as $key => $oldItem) {
            if (!self::isAttachmentField($key))
                continue;

            if (!isset($newFields[$key])) {
                $newData[] = $oldItem;
                continue;
            }

            $newValue = $newFields[$key]['value'] ?? null;

            if ($newValue === null || $newValue === '' || $newValue === []) {
                foreach ($newData as &$newItem) {
                    if (is_array($newItem) && ($newItem['key'] ?? null) === $key) {
                        $newItem['value'] = $oldItem['value'] ?? null;
                        if (empty($newItem['label']))
                            $newItem['label'] = $oldItem['label'] ?? $key;
                        break;
                    }
                }
                unset($newItem);
            }
        }

        return $newData;
    }

    private static function isAttachmentField($key): bool
    {
        return str_contains(strtolower((string) $key), 'attachment');
    }

    /* build old/new audit pairs for changed process_data fields */
    private static function getProcessDataChanges(array $oldData, array $newData): array
    {
        $old = [];
        $new = [];
        $oldFields = self::indexProcessData($oldData);
        $newFields = self::indexProcessData($newData);

        foreach (array_unique(array_merge(array_keys($oldFields), array_keys($newFields))) as $key) {
            /* attachments are managed separately and never enter process_data audit */
            if (self::isAttachmentField($key))
                continue;

            $oldItem = $oldFields[$key] ?? null;
            $newItem = $newFields[$key] ?? null;
            $oldVal = self::extractProcessFieldValue($oldItem['value'] ?? null);
            $newVal = self::extractProcessFieldValue($newItem['value'] ?? null);

            if (self::processValuesAreSame($oldVal, $newVal))
                continue;

            $old[] = ['key' => $oldItem['key'] ?? $key, 'label' => $oldItem['label'] ?? $newItem['label'] ?? $key, 'value' => $oldVal];
            $new[] = ['key' => $newItem['key'] ?? $key, 'label' => $newItem['label'] ?? $oldItem['label'] ?? $key, 'value' => $newVal];
        }

        return [$old, $new];
    }

    /* pull a plain scalar out of an object/array field value */
    private static function extractProcessFieldValue($value)
    {
        if (is_object($value)) {
            $value = method_exists($value, 'toArray') ? $value->toArray() : (array) $value;
        }
        if (is_array($value) && isset($value['name']))
            return $value['name'];
        if (is_array($value) && empty($value))
            return null;

        return $value;
    }

    /* treat null/''/[] as equivalent "empty" values when comparing */
    private static function processValuesAreSame($old, $new): bool
    {
        $oldEmpty = $old === null || $old === '' || $old === [];
        $newEmpty = $new === null || $new === '' || $new === [];

        if ($oldEmpty && $newEmpty)
            return true;

        return $old == $new;
    }

    /* index process_data rows by their key */
    private static function indexProcessData(array $data): array
    {
        $result = [];
        foreach ($data as $item) {
            if (!is_array($item))
                continue;
            $key = $item['key'] ?? null;
            if ($key)
                $result[$key] = $item;
        }
        return $result;
    }

    /* grid data diff */
    private static function getGridDataChanges(
        array $oldData,
        array $newData
    ): array {
        $oldRows = [];
        $newRows = [];

        foreach ($oldData as $row) {
            if (is_array($row)) {
                $oldRows[] = self::removeGridTechnicalFields($row);
            }
        }

        foreach ($newData as $row) {
            if (is_array($row)) {
                $newRows[] = self::removeGridTechnicalFields($row);
            }
        }

        /* index rows by stable identity */
        $oldIndexed = self::indexGridRowsForAudit($oldRows);
        $newIndexed = self::indexGridRowsForAudit($newRows);

        $created = [];
        $updatedOld = [];
        $updatedNew = [];
        $deleted = [];

        /* check existing and deleted rows */
        foreach ($oldIndexed as $identity => $oldRowData) {
            $oldRow = $oldRowData['row'];
            $oldRowNumber = $oldRowData['row_number'];

            /* row deleted */
            if (!isset($newIndexed[$identity])) {
                if (!empty($oldRow)) {
                    $deleted[] = [
                        'row' => $oldRowNumber,
                        'fields' => self::convertGridRowToAuditFields(
                            $oldRow
                        ),
                    ];
                }

                continue;
            }

            $newRow = $newIndexed[$identity]['row'];
            $newRowNumber = $newIndexed[$identity]['row_number'];

            $columns = array_unique(
                array_merge(
                    array_keys($oldRow),
                    array_keys($newRow)
                )
            );

            $oldChangedFields = [];
            $newChangedFields = [];

            foreach ($columns as $column) {
                /* never audit this internal calibration field */
                if (self::isExcludedGridAuditField($column)) {
                    continue;
                }

                $oldColumn = self::extractGridColumnValue(
                    $oldRow[$column] ?? null
                );

                $newColumn = self::extractGridColumnValue(
                    $newRow[$column] ?? null
                );

                /*
                 * Compare dates using normalized format.
                 *
                 * 13/09/2026 == 2026-09-13
                 *
                 * Therefore a date format conversion alone
                 * will not create an audit change.
                 */
                $oldCompareValue = self::normalizeGridDateValue(
                    $oldColumn
                );

                $newCompareValue = self::normalizeGridDateValue(
                    $newColumn
                );

                if (
                    self::processValuesAreSame(
                        $oldCompareValue,
                        $newCompareValue
                    )
                ) {
                    continue;
                }

                $label = self::getGridColumnLabel(
                    $oldRow[$column] ?? null,
                    $newRow[$column] ?? null,
                    $column
                );

                $oldChangedFields[] = [
                    'key' => $column,
                    'label' => $label,
                    'value' => $oldColumn,
                ];

                $newChangedFields[] = [
                    'key' => $column,
                    'label' => $label,
                    'value' => $newColumn,
                ];
            }

            /* row updated */
            if (
                !empty($oldChangedFields) ||
                !empty($newChangedFields)
            ) {
                $updatedOld[] = [
                    'row' => $newRowNumber,
                    'fields' => $oldChangedFields,
                ];

                $updatedNew[] = [
                    'row' => $newRowNumber,
                    'fields' => $newChangedFields,
                ];
            }
        }

        /* check newly created rows */
        foreach ($newIndexed as $identity => $newRowData) {
            if (isset($oldIndexed[$identity])) {
                continue;
            }

            $newRow = $newRowData['row'];
            $newRowNumber = $newRowData['row_number'];

            if (!empty($newRow)) {
                $created[] = [
                    'row' => $newRowNumber,
                    'fields' => self::convertGridRowToAuditFields(
                        $newRow
                    ),
                ];
            }
        }

        return [
            'created' => $created,
            'updated_old' => $updatedOld,
            'updated_new' => $updatedNew,
            'deleted' => $deleted,
        ];
    }


    /* normalize grid date value for comparison */
    private static function normalizeGridDateValue($value)
    {
        if (!is_string($value)) {
            return $value;
        }

        $value = trim($value);

        /* dd/mm/yyyy -> yyyy-mm-dd */
        if (
            preg_match(
                '/^\d{2}\/\d{2}\/\d{4}$/',
                $value
            )
        ) {
            $date = \DateTime::createFromFormat(
                'd/m/Y',
                $value
            );

            if ($date) {
                return $date->format('Y-m-d');
            }
        }

        /* yyyy-mm-dd remains yyyy-mm-dd */
        if (
            preg_match(
                '/^\d{4}-\d{2}-\d{2}$/',
                $value
            )
        ) {
            return $value;
        }

        return $value;
    }

    /* Index grid rows for audit comparison */
    private static function indexGridRowsForAudit(array $rows): array
    {
        $result = [];

        foreach ($rows as $index => $row) {
            if (!is_array($row))
                continue;

            $identity = self::getGridRowIdentity($row)
                ?? 'position_' . ($index + 1);

            $result[$identity] = [
                'row' => $row,
                'row_number' => $index + 1,
            ];
        }

        return $result;
    }

    /* Resolve stable equipment identity */
    private static function getGridRowIdentity(array $row): ?string
    {
        $equipmentId = self::extractGridColumnValue(
            $row['equipmentDbId'] ?? null
        );

        if ($equipmentId !== null && $equipmentId !== '') {
            return 'equipment_db_' . (string) $equipmentId;
        }

        $instrumentId = self::extractGridColumnValue(
            $row['equipmentInstrumentId'] ?? null
        );

        if ($instrumentId !== null && $instrumentId !== '') {
            return 'equipment_' . (string) $instrumentId;
        }

        return null;
    }

    /* Exclude internal grid fields from audit display */
    private static function isExcludedGridAuditField($key): bool
    {
        return in_array(strtolower((string) $key), [
            'id',
            'row_id',
            '_rowid',
            'grid_record_id',
            'process_record_id',
            'created_at',
            'updated_at',
            'calibrationfrequencystartdate',
        ], true);
    }

    /* turn a full grid row into audit-log field entries */
    private static function convertGridRowToAuditFields(array $row): array
    {
        $fields = [];
        foreach ($row as $key => $column) {
            if (self::isExcludedGridAuditField($key))
                continue;

            $value = self::extractGridColumnValue($column);
            if (self::processValuesAreSame(null, $value))
                continue;

            $fields[] = ['key' => $key, 'label' => self::getGridColumnLabel($column, null, $key), 'value' => $value];
        }
        return $fields;
    }

    /* pick a human label for a grid column, falling back to a formatted key */
    private static function getGridColumnLabel($oldColumn, $newColumn, $fallback): string
    {
        if (is_array($newColumn) && isset($newColumn['label']))
            return $newColumn['label'];
        if (is_array($oldColumn) && isset($oldColumn['label']))
            return $oldColumn['label'];

        return self::formatFieldLabel($fallback);
    }

    /* Extract actual grid column value */
    private static function extractGridColumnValue($value)
    {
        if (is_array($value)) {
            if (array_key_exists('value', $value)) {
                return $value['value'];
            }

            if (array_key_exists('Value', $value)) {
                return $value['Value'];
            }

            if (isset($value['name'])) {
                return $value['name'];
            }

            if (empty($value)) {
                return null;
            }
        }

        return $value;
    }

    /* Remove internal grid fields */
    private static function removeGridTechnicalFields(array $row): array
    {
        foreach ([
            'id',
            'grid_record_id',
            'process_record_id',
            'created_at',
            'updated_at'
        ] as $field) {
            unset($row[$field]);
        }

        return $row;
    }

    /* turn a raw key like "some_field" into "Some Field" */
    private static function formatFieldLabel($key)
    {
        $key = str_replace(['_', '-'], ' ', (string) $key);
        $key = str_replace('/', ' / ', $key);

        return ucwords(strtolower(trim($key)));
    }

    /* move a process record from its current stage to the next via an activity */
    public static function moveStage(RecordActivityRequest $request, $id)
    {
        DB::beginTransaction();
        try {
            $processRecord = ProcessRecord::with(['process', 'stage', 'department', 'initiator'])->lockForUpdate()->findOrFail($id);

            /* activity must be active and valid for the record's current stage */
            $activity = Activity::with(['fromStage', 'toStage'])
                ->where('id', $request->activity_id)
                ->where('is_active', true)
                ->where('from_stage', $processRecord->stage_id)
                ->first();

            if (!$activity) {
                DB::rollBack();
                StageMoveLogHelper::activityUnavailable($processRecord, $request->activity_id);
                return ResponseHelper::error('Selected activity is not available for the current stage.', 422);
            }

            /* activity's source stage must belong to this process */
            if (!$activity->fromStage || $activity->fromStage->process_id != $processRecord->process_id) {
                DB::rollBack();
                return ResponseHelper::error('Selected activity does not belong to this process.', 422);
            }

            /* activity's target stage must belong to this process */
            if (!$activity->toStage || $activity->toStage->process_id != $processRecord->process_id) {
                DB::rollBack();
                return ResponseHelper::error('Invalid target stage for this process.', 422);
            }

            $currentStage = $processRecord->stage;
            $targetStage = $activity->toStage;

            /* validate required fields before moving stage */
            $validationError = StageValidationService::validateActivity(
                $processRecord,
                (int) $activity->id
            );

            if ($validationError !== null) {
                DB::rollBack();

                return ResponseHelper::error($validationError, 422);
            }

            $user = User::find($request->user_id);

            /* re-verify the acting user's credentials before moving stage */
            if (
                !$user ||
                mb_strtolower(trim($user->username)) !== mb_strtolower(trim($request->username)) ||
                !Hash::check($request->password, $user->password)
            ) {
                DB::rollBack();

                return ResponseHelper::error(
                    'Invalid username or password.',
                    422
                );
            }

            /* record the activity performed */
            RecordActivityHistory::create([
                'process_record_id' => $processRecord->id,
                'activity_id' => $activity->id,
                'performed_by' => Auth::id(),
                'stage_id' => $currentStage->id,
                'target_stage' => $targetStage->id,
                'comment' => $request->comment,
                'performed_at' => now(),
            ]);

            $processRecord->stage_id = $targetStage->id;
            $processRecord->save();

            /* audit code */
            $oldValue = [
                'activity' => $activity->name,
                'stage' => $currentStage?->name,
            ];

            $newValue = [
                'activity' => $activity->name,
                'stage' => $targetStage?->name,
            ];
            $description = $request->filled('comment') ? $request->comment : 'Process record stage updated successfully.';

            /* audit: stage change */
            UserAuditHelper::log(
                'Process Record',
                'Activity Performed',
                $description,
                $processRecord->id,
                $oldValue,
                $newValue,
                ProcessRecord::class
            );

            DB::commit();

            /* complete notification for the stage being left */
            StageMoveLogHelper::completeNotifications(
                $processRecord,
                (int) $currentStage->id,
                (int) $targetStage->id,
                Auth::id()
            );

            ActivityNotificationService::notify($processRecord, $activity, $request->comment);
            ActivityNotificationService::syncCompletedStage($processRecord, $activity);

            $processRecord->load(['process', 'stage', 'department', 'initiator']);

            return ResponseHelper::success([
                'record' => $processRecord,
                'activity' => [
                    'id' => $activity->id,
                    'name' => $activity->name,
                    'from_stage' => $currentStage->name,
                    'to_stage' => $targetStage->name,
                ],
            ], 'Process record stage updated successfully.');
        } catch (\Exception $e) {
            DB::rollBack();
            return ResponseHelper::error($e->getMessage(), 500);
        }
    }

    /* calculate next planned date */
    private static function appendNextPlannedDate(array $gridData): array
    {
        foreach ($gridData as $index => $row) {
            if (!is_array($row)) {
                continue;
            }

            $plannedDate = self::extractGridColumnValue(
                $row['plannedDate'] ?? null
            );

            $category = self::extractGridColumnValue(
                $row['category'] ?? null
            );

            $category = strtoupper(trim((string) $category));

            $months = match ($category) {
                'C', 'CRITICAL' => 6,
                'NC', 'NON CRITICAL', 'NON-CRITICAL' => 12,
                'I', 'INDICATIVE' => 24,
                default => null,
            };

            $nextPlannedDate = self::extractGridColumnValue(
                $row['nextPlannedDate'] ?? null
            );

            /* Calculate missing next date */
            if (empty($nextPlannedDate) && !empty($plannedDate) && $months !== null) {
                try {
                    $normalizedDate = self::normalizeGridDateValue(
                        $plannedDate
                    );

                    $date = Carbon::createFromFormat(
                        '!Y-m-d',
                        $normalizedDate,
                        'Asia/Kolkata'
                    );

                    if ($date && $date->format('Y-m-d') === $normalizedDate) {
                        $nextPlannedDate = $date
                            ->addMonthsNoOverflow($months)
                            ->format('d/m/Y');
                    }
                } catch (\Exception $e) {
                    $nextPlannedDate = null;
                }
            }

            $gridData[$index]['nextPlannedDate'] = [
                'key' => 'nextPlannedDate',
                'label' => 'Next Planned Date',
                'value' => $nextPlannedDate,
            ];
        }

        return $gridData;
    }
}