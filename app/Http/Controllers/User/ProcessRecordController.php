<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\ProcessRecordRequest;
use App\Services\User\ProcessRecordService;
use Illuminate\Http\Request;

class ProcessRecordController extends Controller
{
    /* all process records */
    public function getCalibrationPlannerRecords(Request $request)
    {
        try {
            return ProcessRecordService::getCalibrationPlannerRecords($request);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve Records.',
            ], 500);
        }
    }

    public function getCalibrationManagementRecords(Request $request)
    {
        try {
            return ProcessRecordService::getCalibrationManagementRecords($request);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve Records.',
            ], 500);
        }
    }

    public function getPreventiveMaintenancePlannerRecords(Request $request)
    {
        try {
            return ProcessRecordService::getPreventiveMaintenancePlannerRecords($request);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve Records.',
            ], 500);
        }
    }

    /* Unplanned Preventive Planner */
    public function getUnplannedPreventivePlannerRecords(Request $request)
    {
        try {
            return ProcessRecordService::getUnplannedPreventivePlannerRecords($request);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve Records.',
            ], 500);
        }
    }

    public function getPreventiveMaintenanceRecords(Request $request)
    {
        try {
            return ProcessRecordService::getPreventiveMaintenanceRecords($request);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve Records.',
            ], 500);
        }
    }

    /* Addendum Field Instrument Planner Record */
    public function getAddendumFieldInstrumentRecords(Request $request)
    {
        try {
            return ProcessRecordService::getAddendumFieldInstrumentRecords($request);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve Records.',
            ], 500);
        }
    }

    /* Addendum Field Instrument Planner Record */
    public function getPrevetineAddendumRecords(Request $request)
    {
        try {
            return ProcessRecordService::getPrevetineAddendumRecords($request);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve Records.',
            ], 500);
        }
    }


    /* unplanned calibration */
    public function getUnplannedCalibrationRecords(Request $request)
    {
        try {
            return ProcessRecordService::getUnplannedCalibrationRecords($request);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve Records.',
            ], 500);
        }
    }

    
    /* generate record number for a process */
    public function generateRecordNumber($processId)
    {
        try {
            return ProcessRecordService::generateRecordNumber($processId);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate record number.',
            ], 500);
        }
    }

    /* user permission */
    public function checkRecordPermission($id) 
    {
        try {
            return ProcessRecordService::checkRecordPermission(
                $id
            );
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to load report.',
            ], 500);
        }
    }

    /* upload attachment */
    public function uploadAttachments(Request $request, $recordId) 
    {
        try {
            return ProcessRecordService::uploadAttachments(
                $request,
                $recordId
            );
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to upload attachment.',
            ], 500);
        }
    }

    /* delete attachment */
    public function deleteAttachment(Request $request) 
    {
        try {
            return ProcessRecordService::deleteAttachment(
                $request
            );
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete attachment.',
            ], 500);
        }
    }

}