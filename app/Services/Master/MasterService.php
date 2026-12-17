<?php

namespace App\Services\Master;

use App\Helpers\ResponseHelper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class MasterService
{
    private const TABLES = [
        'instrument_masters',
        'equipment_masters',
        'field_instrument_masters',
        'spare_instrument_masters'
    ];

    public static function updateMasterStatus(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'type' => 'required|in:' . implode(',', self::TABLES),
            'id' => 'required|integer',
            'status' => 'required|boolean'
        ]);

        if ($validator->fails()) {
            return ResponseHelper::error($validator->errors()->first(), 422);
        }

        try {
            DB::beginTransaction();

            $record = DB::table($request->type)
                ->where('id', $request->id)
                ->lockForUpdate()
                ->first();

            if (!$record) {
                DB::rollBack();
                return ResponseHelper::error('Record not found.', 404);
            }

            /* update status */
            DB::table($request->type)
                ->where('id', $request->id)
                ->update([
                    'status' => $request->boolean('status'),
                    'updated_at' => now()
                ]);

            DB::commit();

            return ResponseHelper::success([
                'id' => $request->id,
                'status' => $request->boolean('status')
            ], 'Status updated successfully.');

        } catch (\Throwable $e) {
            DB::rollBack();
            return ResponseHelper::error('Failed to update status.', 500);
        }
    }
}