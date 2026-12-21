<?php

namespace App\Helpers;

use App\Models\ProcessRecord;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MasterHelper
{
    /* Map master tables and columns */
    private const MASTER_CONFIG = [
        'field instrument' => [
            'table' => 'field_instrument_masters',
            'columns' => [
                'instrument_id_no',
            ],
        ],
        'master instrument' => [
            'table' => 'instrument_masters',
            'columns' => [
                'instrument_id_no',
            ],
        ],
        'spare instrument' => [
            'table' => 'spare_instrument_masters',
            'columns' => [
                'instrument_id_no',
            ],
        ],
    ];

    /* Fetch selected disabled instruments */
    public static function getDisabledInstruments(
        ProcessRecord $record
    ): array {
        $processData = self::decodeData($record->process_data);

        $instrumentType = null;

        /* Resolve selected instrument type */
        foreach ($processData as $field) {
            if (($field['key'] ?? null) === 'instrumentType') {
                $instrumentType = $field['value'] ?? null;
                break;
            }
        }

        if (!is_string($instrumentType)) {
            return [];
        }

        $config = self::MASTER_CONFIG[
            strtolower(trim($instrumentType))
        ] ?? null;

        if (!$config) {
            return [];
        }

        $table = $config['table'];

        $record->loadMissing('gridRecords');

        $instrumentIds = [];

        /* Collect selected instrument IDs */
        foreach ($record->gridRecords as $gridRecord) {
            $gridData = self::decodeData($gridRecord->grid_data);

            foreach ($gridData as $row) {
                if (!is_array($row)) {
                    continue;
                }

                $instrumentId = $row['equipmentInstrumentId']
                    ?? $row['instrumentId']
                    ?? null;

                while (is_array($instrumentId)) {
                    $instrumentId = $instrumentId['value'] ?? null;
                }

                if (
                    is_scalar($instrumentId) &&
                    trim((string) $instrumentId) !== ''
                ) {
                    $instrumentIds[] = trim((string) $instrumentId);
                }
            }
        }

        $instrumentIds = array_values(
            array_unique($instrumentIds)
        );

        if (empty($instrumentIds)) {
            return [];
        }

        /* Resolve master identification column */
        $column = null;

        foreach ($config['columns'] as $candidate) {
            if (Schema::hasColumn($table, $candidate)) {
                $column = $candidate;
                break;
            }
        }

        if (!$column) {
            throw new \RuntimeException(
                "Instrument identification column not found in {$table}."
            );
        }

        /* Fetch matching disabled instruments */
        return DB::table($table)
            ->whereIn($column, $instrumentIds)
            ->where('disabled_status', 1)
            ->select('id', $column . ' as instrument_id_no')
            ->get()
            ->toArray();
    }

    /* Decode stored JSON data */
    private static function decodeData($value): array
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }

        return is_array($value) ? $value : [];
    }

    /* Fetch selected disabled equipment */
    public static function getDisabledEquipments(
        ProcessRecord $processRecord
    ): array {
        $equipmentIds = [];

        $processRecord->loadMissing('gridRecords');

        /* Collect selected equipment IDs */
        foreach ($processRecord->gridRecords as $gridRecord) {
            $gridData = $gridRecord->grid_data ?? [];

            if (is_string($gridData)) {
                $gridData = json_decode($gridData, true) ?? [];
            }

            if (!is_array($gridData)) {
                continue;
            }

            foreach ($gridData as $row) {
                $equipmentId = $row['equipmentInstrumentId']['value'] ?? null;

                if (!empty($equipmentId)) {
                    $equipmentIds[] = $equipmentId;
                }
            }
        }

        /* Remove duplicate equipment IDs */
        $equipmentIds = array_values(array_unique($equipmentIds));

        if (empty($equipmentIds)) {
            return [];
        }

        /* Fetch matching disabled equipment */
        return DB::table('equipment_masters')
            ->whereIn('equipment_id_no', $equipmentIds)
            ->where('disabled_status', 1)
            ->select('id', 'equipment_id_no')
            ->get()
            ->toArray();
    }
}