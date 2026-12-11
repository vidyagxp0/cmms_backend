<?php

namespace App\Services\UserReport;

use App\Helpers\ResponseHelper;
use App\Helpers\PdfHelper;
use App\Models\InstrumentMaster;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use DB;
use Illuminate\Support\Str;

class InstrumentReportService
{
    /* shown in the header row under the title (the instrument record has no document number / type of its own) */
    private const DEFAULT_DOCUMENT_NUMBER = '-';
    private const DEFAULT_DOCUMENT_TYPE = '-';

    /* generate instrument master report */
    public static function generateReport($id)
    {
        try {
            $instrument = InstrumentMaster::find($id);

            if (!$instrument) {
                return ResponseHelper::error('Instrument not found.', 404);
            }

            /* general information */
            $recordFields = self::prepareReportFields([
                [
                    'label' => 'Process Name',
                    'value' => $instrument->process?->name ?? '-',
                ],
                ...(
                    (int) $instrument->is_imported === 0
                    ? [
                        [
                            'label' => 'Initiator',
                            'value' => self::getInitiatorName($instrument),
                        ],
                        [
                            'label' => 'Stage',
                            'value' => $instrument->stage?->name ?? '-',
                        ],
                    ]
                    : []
                ),
                [
                    'label' => 'Created On',
                    'value' => $instrument->created_at
                        ? Carbon::parse($instrument->created_at)->format('d-m-Y H:i:s')
                        : null,
                ],
            ]);

            /* instrument details */
            $specFields = self::prepareReportFields([
                ['label' => 'Instrument Name', 'value' => $instrument->instrument_name],
                ['label' => 'Instrument ID No.', 'value' => $instrument->instrument_id_no],
                ['label' => 'Make', 'value' => $instrument->make],
                ['label' => 'Sr. No. / Model No.', 'value' => $instrument->sr_no_model_no],
                ['label' => 'Location', 'value' => $instrument->location],
                ['label' => 'Least Count', 'value' => $instrument->least_count],
                ['label' => 'Accuracy', 'value' => $instrument->accuracy],
                ['label' => 'Instrument Range', 'value' => $instrument->instrument_range],
                ['label' => 'Operating Range', 'value' => $instrument->operating_range],
                ['label' => 'Calibration Test Points', 'value' => $instrument->calibration_test_points],
                // ['label' => 'Asset Code', 'value' => $instrument->asset_code],
                // ['label' => 'Capacity', 'value' => $instrument->capacity],
                ['label' => 'Category', 'value' => $instrument->category],
            ]);

            /* HOD and QA review: only for non-imported instruments */
            $hodFields = [];
            $qaFields = [];

            if ((int) $instrument->is_imported === 0) {
                $hodFields = self::prepareReportFields([
                    [
                        'label' => 'HOD Review Comments',
                        'value' => $instrument->hod_review_comments,
                    ],
                    [
                        'label' => 'HOD Review Attachment',
                        'value' => self::attachmentLabel($instrument->hod_review_attachment),
                    ],
                ]);

                $qaFields = self::prepareReportFields([
                    [
                        'label' => 'QA Review Comments',
                        'value' => $instrument->qa_review_comments,
                    ],
                    [
                        'label' => 'QA Review Attachment',
                        'value' => self::attachmentLabel($instrument->qa_review_attachment),
                    ],
                ]);
            }

            /* report sections, printed in this order (a section without a title has no heading) */
            $sections = [
                [
                    'type' => 'fields',
                    'title' => 'General Information',
                    'fields' => $recordFields,
                ],
                [
                    'type' => 'fields',
                    'title' => 'Instrument Details',
                    'fields' => $specFields,
                ],
                [
                    'type' => 'fields',
                    'title' => null,
                    'fields' => array_merge($hodFields, $qaFields),
                ],
            ];

            /* report data */
            $data = [
                'header' => [
                    'company_name' => 'Shilpa Medicare Pvt Ltd',
                    'report_title' => 'Instrument Master',
                    'document_number' => self::DEFAULT_DOCUMENT_NUMBER,
                    'document_type' => self::DEFAULT_DOCUMENT_TYPE,
                ],
                'instrument' => [
                    'id' => $instrument->id,
                    'id_no' => $instrument->instrument_id_no,
                ],
                'sections' => $sections,
                'footer' => [
                    'generated_by' => auth()->user()?->name ?? 'System',
                    'generated_at' => now()->format('d-m-Y H:i:s'),
                ],
            ];

            /* Generate report using the common PDF helper */
            return PdfHelper::generate(
                'Reports.User.InstrumentMasterReport',
                $data,
                'instrument-master-' . $instrument->id . '.pdf',
                [
                    'recordNumber' => $instrument->instrument_id_no ?? $instrument->equipment_id_no ?? $instrument->id,
                    'reportTitle' => $instrument->department?->name ?? '',
                    'heading' => $data['header']['report_title'] ?? '',
                    'orientation' => 'landscape',
                    'master' => true,
                ],
                static function () use ($data, $instrument) {
                    $pdf = Pdf::loadView('Reports.User.InstrumentMasterReport', $data);
                    $pdf->setPaper('a4', 'landscape');

                    $pdf->render();

                    $dompdf   = $pdf->getDomPDF();
                    $canvas   = $dompdf->getCanvas();
                    $font     = $dompdf->getFontMetrics()->get_font('DejaVu Sans', 'normal');
                    $fontBold = $dompdf->getFontMetrics()->get_font('DejaVu Sans', 'bold');
                    $w = $canvas->get_width();
                    $h = $canvas->get_height();

                    $printedBy   = auth()->user()?->name ?? 'System';
                    $printedOn   = now()->format('d-m-Y H:i:s');
                    $processName = $instrument->process?->name ?? '-';

                    $canvas->page_script(function ($pageNumber, $pageCount, $canvas, $fontMetrics) use ($font, $fontBold, $w, $h, $printedBy, $printedOn, $processName) {
                        $canvas->line(16, $h - 40, $w - 16, $h - 40, [0.83, 0.87, 0.92], 0.8);

                        /* process details */
                        $canvas->text(16, $h - 32, $processName, $fontBold, 7.5, [0.12, 0.25, 0.4]);
                        $canvas->text(16, $h - 22, 'Shilpa Medicare Pvt Ltd | Instrument Master | Controlled Document', $font, 7, [0.36, 0.42, 0.49]);

                        /* printing details */
                        $canvas->text($w - 190, $h - 32, 'Printed By: ' . $printedBy, $font, 7, [0.36, 0.42, 0.49]);
                        $canvas->text($w - 190, $h - 22, 'Printed On: ' . $printedOn, $font, 7, [0.36, 0.42, 0.49]);
                        $canvas->text($w - 190, $h - 12, "Page $pageNumber of $pageCount", $font, 7, [0.36, 0.42, 0.49]);
                    });

                    return $pdf->stream('instrument-master-' . $instrument->id . '.pdf');
                }
            );
        } catch (\Throwable $e) {
            \Log::error('INSTRUMENT REPORT ERROR', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);

            return ResponseHelper::error('Failed to generate instrument report.', 500);
        }
    }

    /* resolve the user who created the instrument */
    private static function getInitiatorName($instrument): string
    {
        $audit = DB::table('audits')
            ->where('model', InstrumentMaster::class)
            ->where('record_id', $instrument->id)
            ->whereRaw('LOWER(action) = ?', ['created'])
            ->orderBy('id')
            ->first();

        if ($audit && $audit->user_id) {
            $name = User::where('id', $audit->user_id)->value('name');

            if ($name) {
                return $name;
            }
        }

        return '-';
    }

    /* display stored attachment filename */
    private static function attachmentLabel($attachment): string
    {
        if (!is_string($attachment) || trim($attachment) === '') {
            return '-';
        }

        return basename(trim($attachment));
    }

    /* keep only columns that have a header */
    private static function cleanColumns($columns): array
    {
        if (!is_array($columns)) {
            return [];
        }

        $result = [];

        foreach ($columns as $column) {
            if (!is_array($column)) {
                continue;
            }

            $header = trim((string) ($column['column_header'] ?? ''));

            if ($header === '') {
                continue;
            }

            $result[] = [
                'id' => $column['id'] ?? null,
                'column_header' => $header,
            ];
        }

        return $result;
    }

    /* describe checklist field configuration */
    private static function describeCell($cell): string
    {
        if (!is_array($cell)) {
            return '-';
        }

        $type = $cell['field_type'] ?? 'text';

        $labels = [
            'text' => 'Text',
            'textarea' => 'Text Area',
            'number' => 'Number',
            'date' => 'Date',
            'single_select' => 'Single Select',
            'multi_select' => 'Multi Select',
            'single_select_checkbox' => 'Single Select (Checkbox)',
            'multi_select_checkbox' => 'Multi Select (Checkbox)',
            'checkbox' => 'Checkbox',
        ];

        $label = $labels[$type] ?? Str::headline((string) $type);

        if ($type === 'checkbox' && ($cell['checkbox_variant'] ?? 'normal') === 'esign') {
            $esign = $cell['esign_type'] ?? null;

            $label = 'E-Sign' . ($esign ? ' (' . Str::headline($esign) . ')' : '');
        }

        $options = [];

        foreach (($cell['options'] ?? []) as $option) {
            $text = is_array($option)
                ? trim((string) ($option['value'] ?? ''))
                : (is_scalar($option) ? trim((string) $option) : '');

            if ($text !== '') {
                $options[] = $text;
            }
        }

        if (!empty($options)) {
            $label .= ': ' . implode(', ', $options);
        }

        if (($cell['required'] ?? false) === true) {
            $label .= ' *';
        }

        return $label;
    }

    /* prepare report fields */
    private static function prepareReportFields(array $fields): array
    {
        $result = [];

        foreach ($fields as $field) {
            $value = $field['value'] ?? null;

            if (is_array($value)) {
                $value = implode(', ', array_filter(array_map(
                    fn ($item) => is_scalar($item) ? trim((string) $item) : '',
                    $value
                )));
            }

            if ($value === null || trim((string) $value) === '') {
                $value = '-';
            }

            $result[] = [
                'label' => $field['label'] ?? '-',
                'value' => $value,
            ];
        }

        return $result;
    }
}