<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Services\User\UnplannedPreventiveMaintenance\AuditService;
use App\Services\User\UnplannedPreventiveMaintenance\UnplannedPreventiveMaintenanceService;
use App\Services\UserReport\UnplannedPreventiveMaintenanceReport;
use Illuminate\Http\Request;
use App\Http\Requests\User\RecordActivityRequest;

class UnplannedPreventiveMaintenanceController extends Controller
{
     /* store process record */
    public function store(Request $request)
    {
        try {
            return UnplannedPreventiveMaintenanceService::storeUnplannedPreventiveMaintenanceRecord($request);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to create process record.',
            ], 500);
        }
    }

    /* process record details */
    public function show($id)
    {
        try {
            return UnplannedPreventiveMaintenanceService::getUnplannedPreventiveMaintenanceRecord($id);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve process record.',
            ], 500);
        }
    }

    /* update process record */
    public function update(Request $request,$id) 
    {
        try {
            return UnplannedPreventiveMaintenanceService::updateUnplannedPreventiveMaintenanceRecord(
                $request,
                $id
            );
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to update process record.',
            ], 500);
        }
    }

    /* move process record stage */
    public function moveStage(RecordActivityRequest $request, $id) 
    {
        try {
            return UnplannedPreventiveMaintenanceService::moveStage(
                $request,
                $id
            );
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to update process record stage.',
            ], 500);
        }
    }

    /* unplanned preventive maintenance report */
    public function unplannedPreventiveMaintenanceReport($id) 
    {
        try {
            return UnplannedPreventiveMaintenanceReport::generateReport(
                $id
            );
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to load report.',
            ], 500);
        }
    }

    /* Unplanned preventive maintenance audit code */
    public function unplannedPreventiveMaintenanceAudit(Request $request, $recordId)
    {
        try {
            return AuditService::getProcessRecordAudits(
                $recordId,
                $request
            );
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve process record audits.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}

