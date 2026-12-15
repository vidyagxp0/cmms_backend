<?php

namespace App\Services\UserReport;

use App\Helpers\ResponseHelper;
use App\Helpers\PdfHelper;
use App\Models\ChecklistRecord;
use App\Models\Department;
use App\Models\EquipmentMaster;
use App\Models\ProcessRecord;
use App\Models\RecordActivityHistory;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Throwable;

class UnplannedPreventiveMaintenanceReport
{

    private const REVIEW_LINES = [
        [
            ['User Department', ['user_dept_selected_department'], '/^user.*dep.*select|select.*user.*dep/i', true],
        ],
        [
            ['User Department Review Comments', ['user_dept_review_comments', 'user_department_review_comments'], '/^user.*comment/i', false],
            ['User Department Review Attachment', ['user_dept_review_attachment', 'user_department_review_attachment'], '/^user.*attachment/i', false],
        ],
        [
            ['Engineer Review Comments', ['engineer_review_comments'], '/^eng.*comment/i', false],
            ['Engineer Review Attachment', ['engineer_review_attachment'], '/^eng.*attachment/i', false],
        ],
        [
            ['QA Review Comments', ['qa_approval_comments', 'qa_review_comments'], '/^qa.*comment/i', false],
            ['QA Review Attachment', ['qa_approval_attachment', 'qa_review_attachment'], '/^qa.*attachment/i', false],
        ],
    ];

    /* checklist column widths (weights) by column name */
    private const CHECKLIST_WEIGHTS = ['Check point' => 40, 'Frequency' => 10, 'Remarks' => 20, 'Executed By (Sign & Date)' => 20];

    /* Generate preventive maintenance report */
    public static function generateReport($id)
    {
        try {
            $record = ProcessRecord::with(['process', 'department', 'initiator'])->findOrFail($id);

            $fields = self::mapProcessFields($record);

            $recordNumber = $fields['recordNumber']['value'] ?? null ?: $record->id;
            $initiationDate = $fields['dateOfInitiation']['value'] ?? null;

            if (!$initiationDate && $record->initiation_date) {
                $initiationDate = Carbon::parse($record->initiation_date)->format('d-m-Y H:i:s');
            }

            $generalFields = self::prepareFields([
                self::makeField('recordNumber', 'Record Number', $recordNumber),
                self::makeField('process', 'Process', $record->process?->name),
                self::makeField('initiator', 'Initiator', $record->initiator?->name ?: ($fields['initiator']['value'] ?? null)),
                self::makeField('dateOfInitiation', 'Date of Initiation', $initiationDate),
                self::makeField('short_description', 'Short Description', $record->short_description ?: ($fields['short_description']['value'] ?? null)),
            ]);

            /* equipment details in screen order; previous / next dates only when they have a value */
            $equipmentKeys = ['equipmentInstrumentName', 'equipmentInstrumentId', 'block', 'department', 'location'];
            foreach (['previousPreventiveDate', 'nextPreventiveDate'] as $dateKey) {
                if (!empty($fields[$dateKey]['value'])) $equipmentKeys[] = $dateKey;
            }
            $equipmentKeys = array_merge($equipmentKeys, ['preventive_frequency', 'preventiveFrequency', 'remark', 'attachment']);

            /* equipment level frequency: only a fallback when a checklist question has no frequency of its own */
            $frequency = $fields['preventive_frequency']['value'] ?? $fields['preventiveFrequency']['value'] ?? null;
            $frequency = is_string($frequency) ? $frequency : null;

            /* order: general information, equipment details, checklist(s), comments, reviews, cancellation */
            $sections = array_merge(
                [['type' => 'fields', 'title' => 'General Information', 'fields' => $generalFields]],
                [['type' => 'fields', 'title' => 'Equipment Details', 'fields' => self::prepareFields(self::selectFields($fields, $equipmentKeys))]],
                self::prepareChecklists($record, $frequency),
                [['type' => 'fields', 'title' => 'Comments', 'fields' => self::prepareFields(self::selectFields($fields, ['comment', 'comments']))]],
            );

            foreach (self::REVIEW_LINES as $slots) {
                $sections[] = ['type' => 'fields', 'title' => null, 'fields' => self::prepareFields(self::pickReviewFields($fields, $slots))];
            }

            $sections[] = [
                'type' => 'fields',
                'title' => 'Cancellation Details',
                'fields' => self::prepareFields(self::selectFields($fields, ['cancellation_remark', 'cancellation_attachment'])),
            ];

            $esignHistory = RecordActivityHistory::with(['performedBy:id,username', 'activity:id,name', 'stage:id,name', 'targetStage:id,name'])
                ->where('process_record_id', $record->id)
                ->orderBy('performed_at')
                ->get()
                ->map(fn ($item) => [
                    'user_name' => $item->performedBy?->username ?? '-',
                    'activity_name' => $item->activity?->name ?? '-',
                    'performed_at' => $item->performed_at ? Carbon::parse($item->performed_at)->format('d-m-Y H:i:s') : '-',
                ])
                ->toArray();

            $data = [
                'header' => [
                    'company_name' => 'Shilpa Medicare Limited',
                    'report_title' => 'Unplanned Preventive Maintenance Report',
                ],
                /* sections without any field / row are dropped here, not in the view */
                'sections' => array_values(array_filter($sections, fn ($s) => !empty($s['fields']) || !empty($s['rows']))),
                'esign_history' => $esignHistory,
                'footer' => [
                    'generated_by' => auth()->user()?->name ?? 'System',
                    'generated_at' => now()->format('d-m-Y H:i:s'),
                ],
            ];

            /* Generate report using the common PDF helper */
            return PdfHelper::generate(
                'Reports.User.UnplannedPreventiveMaintenanceReport',
                $data,
                'preventive-maintenance-' . preg_replace('/[^A-Za-z0-9._-]/', '-', (string) $recordNumber) . '.pdf',
                [
                    'recordNumber' => $recordNumber ?? $record->id,
                    'reportTitle' => $record->department?->name ?? '',
                    'heading' => $data['header']['report_title'] ?? '',
                    'orientation' => 'portrait',
                    'master' => false,
                ],
                static function () use ($data, $record, $recordNumber) {
                    $pdf = Pdf::loadView('Reports.User.UnplannedPreventiveMaintenanceReport', $data);

                    $pdf->setPaper('a4', 'portrait');
                    $pdf->setOption('defaultFont', 'DejaVu Sans');

                    return $pdf->stream('preventive-maintenance-' . preg_replace('/[^A-Za-z0-9._-]/', '-', (string) $recordNumber) . '.pdf');
                }
            );
        } catch (Throwable $e) {
            report($e);

            return ResponseHelper::error('Failed to generate preventive maintenance report.', 500);
        }
    }

    /* process_data indexed by key; attachment fields get their files from the record attachments */
    private static function mapProcessFields(ProcessRecord $record): array
    {
        $attachments = self::decodeArray($record->attachments);
        $result = [];

        foreach (self::decodeArray($record->process_data) as $item) {
            if (!is_array($item) || empty($item['key'])) continue;

            $key = (string) $item['key'];
            $value = $item['value'] ?? null;

            if (str_contains(strtolower($key), 'attachment')) {
                $value = self::attachmentList($attachments, $key, $value);
            } elseif (in_array($key, ['preventive_frequency', 'preventiveFrequency'], true) && is_string($value)) {
                $value = ucfirst($value);
            }

            $result[$key] = ['key' => $key, 'label' => $item['label'] ?? $key, 'value' => $value];
        }

        return $result;
    }

    /* Checklist sections: one per checklist record, built from checklist_data.questions[].values[] */
    private static function prepareChecklists(ProcessRecord $record, ?string $frequency): array
    {
        $sections = [];

        foreach (ChecklistRecord::where('process_record_id', $record->id)->get() as $checklist) {
            $data = self::decodeArray($checklist->getAttribute('checklist_data'));
            $rows = [];

            /* per question frequency, taken from equipment_masters.checklist_config (same source as the screen) */
            $frequencyMap = self::questionFrequencyMap(
                $checklist,
                $record,
                (string) ($data['checklist_name'] ?? ''),
                is_array($data['questions'] ?? null) ? $data['questions'] : []
            );

            foreach ($data['questions'] ?? [] as $question) {
                $cells = ['Check point' => self::cellText($question['question'] ?? null)];

                /* the question's own frequency first, the equipment frequency only as a fallback */
                $questionFrequency = self::resolveQuestionFrequency($question, $frequencyMap) ?? $frequency;
                if ($questionFrequency) $cells['Frequency'] = $questionFrequency;

                foreach ($question['values'] ?? [] as $value) {
                    $cells[$value['column_name'] ?? 'Column ' . ($value['column_id'] ?? '')] = self::cellText($value['value'] ?? null);
                }

                $rows[] = $cells;
            }

            if (!$rows) continue;

            $labels = array_values(array_unique(array_merge(...array_map('array_keys', $rows))));
            $showSr = $data['include_serial_number'] ?? true;
            $srWeight = $showSr ? 4 : 0;
            $total = $srWeight + array_sum(array_map(fn ($label) => self::CHECKLIST_WEIGHTS[$label] ?? 12, $labels));

            $sections[] = [
                'type' => 'checklist',
                'title' => $data['checklist_name'] ?? 'Checklist',
                'show_sr' => $showSr,
                'sr_width' => round($srWeight / $total * 100, 2),
                'columns' => array_map(fn ($label) => [
                    'label' => $label,
                    'width' => round((self::CHECKLIST_WEIGHTS[$label] ?? 12) / $total * 100, 2),
                ], $labels),
                'rows' => $rows,
            ];
        }

        return $sections;
    }

    /*
     * Frequencies of the questions of one checklist, read from equipment_masters.checklist_config.
     * Config question shape: {"id": 1, "values": {"1": "<question text>"}, "frequency_enabled": true, "frequency": "Monthly"}
     * Returns ['id' => [question id => frequency], 'text' => [normalized question text => frequency]].
     */
    private static function questionFrequencyMap(ChecklistRecord $checklist, ProcessRecord $record, string $checklistName, array $recordQuestions): array
    {
        $empty = ['id' => [], 'text' => []];

        try {
            $candidates = collect();

            /* direct link when the tables have one */
            foreach ([$checklist, $record] as $model) {
                foreach (['equipment_master_id', 'equipment_id'] as $attribute) {
                    $equipmentId = $model->getAttribute($attribute);

                    if ($equipmentId && ($equipment = EquipmentMaster::find($equipmentId))) {
                        $candidates->push($equipment);
                        break 2;
                    }
                }
            }

            /* otherwise every equipment whose config holds this checklist name */
            if ($candidates->isEmpty() && $checklistName !== '') {
                $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $checklistName) . '%';
                $candidates = EquipmentMaster::where('checklist_config', 'like', $like)->get();
            }

            /* normalized question texts of this record, used to pick the right equipment when several share the checklist name */
            $recordTexts = [];
            foreach ($recordQuestions as $question) {
                if (is_array($question) && isset($question['question']) && is_string($question['question'])) {
                    $recordTexts[] = self::normalizeText($question['question']);
                }
            }

            $firstMap = null;

            foreach ($candidates as $equipment) {
                $config = self::findChecklistConfig(self::decodeArray($equipment->getAttribute('checklist_config')), $checklistName);
                if (!$config) continue;

                $map = self::buildFrequencyMap($config);
                if (!$map['id'] && !$map['text']) continue;

                $firstMap ??= $map;

                if ($recordTexts && array_intersect($recordTexts, array_keys($map['text']))) {
                    return $map;
                }
            }

            return $firstMap ?? $empty;
        } catch (Throwable $e) {
            report($e);

            return $empty;
        }
    }

    /* frequency per question of one checklist config block */
    private static function buildFrequencyMap(array $config): array
    {
        $map = ['id' => [], 'text' => []];

        foreach ($config['questions'] ?? [] as $question) {
            if (!is_array($question)) continue;

            /* a question with frequency switched off has no frequency */
            if (array_key_exists('frequency_enabled', $question) && !$question['frequency_enabled']) continue;

            $frequency = self::formatFrequency($question['frequency'] ?? null);
            if ($frequency === null) continue;

            $id = $question['id'] ?? $question['question_id'] ?? null;
            if ($id !== null) $map['id'][(string) $id] = $frequency;

            $text = self::configQuestionText($question);
            if ($text !== null) $map['text'][self::normalizeText($text)] = $frequency;
        }

        return $map;
    }

    /* question text of a config question: "question" or the first entry of "values" */
    private static function configQuestionText(array $question): ?string
    {
        if (isset($question['question']) && is_string($question['question'])) return $question['question'];

        $values = $question['values'] ?? null;

        if (is_array($values)) {
            $first = reset($values);

            return is_string($first) && trim($first) !== '' ? $first : null;
        }

        return is_string($values) && trim($values) !== '' ? $values : null;
    }

    /* finds the config block with the given checklist_name, wherever it is nested */
    private static function findChecklistConfig(array $config, string $checklistName): array
    {
        if (($config['checklist_name'] ?? null) === $checklistName && isset($config['questions'])) {
            return $config;
        }

        foreach ($config as $item) {
            if (!is_array($item)) continue;

            $found = self::findChecklistConfig($item, $checklistName);
            if ($found) return $found;
        }

        return [];
    }

    /* frequency of one record question: by question text first, then by question id */
    private static function resolveQuestionFrequency(array $question, array $map): ?string
    {
        if (isset($question['question']) && is_string($question['question'])) {
            $byText = $map['text'][self::normalizeText($question['question'])] ?? null;
            if ($byText !== null) return $byText;
        }

        $id = $question['question_id'] ?? $question['id'] ?? null;

        if ($id !== null && isset($map['id'][(string) $id])) {
            return $map['id'][(string) $id];
        }

        return null;
    }

    private static function formatFrequency($value): ?string
    {
        if (is_array($value)) $value = $value['name'] ?? $value['label'] ?? $value['value'] ?? null;

        if (!is_scalar($value) || trim((string) $value) === '') return null;

        return ucwords(trim(str_replace(['_', '-'], ' ', (string) $value)));
    }

    private static function normalizeText(string $text): string
    {
        return strtolower(trim(preg_replace('/\s+/', ' ', $text)));
    }

    /* checklist cell text: signature block -> Signed / name / date, everything else as plain text */
    private static function cellText($value): string
    {
        if (is_array($value)) {
            if (array_key_exists('checked', $value)) {
                return !empty($value['checked'])
                    ? implode("\n", array_filter(['Signed', $value['signed_by'] ?? null, $value['signed_at'] ?? null]))
                    : '-';
            }

            $lines = [];
            foreach ($value as $key => $item) {
                if (is_scalar($item) && $item !== '') $lines[] = (is_string($key) ? $key . ' : ' : '• ') . $item;
            }

            return $lines ? implode("\n", $lines) : '-';
        }

        return $value === null || $value === '' ? '-' : (string) $value;
    }

    /* Fields of one review line; a department id is shown as the department name */
    private static function pickReviewFields(array $fields, array $slots): array
    {
        $result = [];

        foreach ($slots as [$label, $candidates, $pattern, $isDepartment]) {
            $key = collect($candidates)->first(fn ($candidate) => isset($fields[$candidate]))
                ?? collect(array_keys($fields))->first(fn ($fieldKey) => preg_match($pattern, (string) $fieldKey));

            if ($key === null) continue;

            $value = $fields[$key]['value'] ?? null;

            if ($isDepartment && is_numeric($value)) {
                $value = Department::whereKey((int) $value)->value('name') ?? $value;
            }

            $result[] = self::makeField((string) $key, $label, $value);
        }

        return $result;
    }

    /* attachments of one attachment field (record attachments first, then the field's own value) */
    private static function attachmentList(array $recordAttachments, string $key, $fallback): array
    {
        $items = array_filter($recordAttachments, fn ($item) => is_array($item) && ($item['attachment_field'] ?? null) === $key);

        if (!$items) $items = array_filter(is_array($fallback) ? $fallback : [], 'is_array');

        return array_values(array_map(fn ($item) => [
            'name' => $item['name'] ?? $item['file_name'] ?? 'Attachment',
            'url' => self::resolveUrl($item['url'] ?? null),
        ], $items));
    }

    /* relative paths become absolute urls so the links work from the PDF */
    private static function resolveUrl($url): ?string
    {
        if (!is_string($url) || trim($url) === '') return null;

        $url = trim($url);

        return preg_match('#^https?://#i', $url) ? $url : url($url);
    }

    private static function selectFields(array $fields, array $keys): array
    {
        return array_values(array_filter(array_map(fn ($key) => $fields[$key] ?? null, $keys)));
    }

    /* printable fields: attachment fields keep their file list, everything else becomes text */
    private static function prepareFields(array $fields): array
    {
        return array_map(function ($field) {
            $value = $field['value'] ?? null;

            if (!str_contains(strtolower((string) $field['key']), 'attachment')) {
                $value = is_array($value)
                    ? ($value['name'] ?? ($value ? json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '-'))
                    : ($value !== null && $value !== '' ? $value : '-');
            }

            return self::makeField($field['key'], $field['label'] ?? '-', $value);
        }, $fields);
    }

    private static function makeField(string $key, string $label, $value): array
    {
        return ['key' => $key, 'label' => $label, 'value' => $value];
    }

    /* decode JSON values safely */
    private static function decodeArray($value): array
    {
        if (is_string($value)) $value = json_decode($value, true);

        return is_array($value) ? $value : [];
    }
}