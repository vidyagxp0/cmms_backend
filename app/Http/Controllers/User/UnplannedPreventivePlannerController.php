<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Services\User\UnplannedPreventivePlanner\UnplannedPreventivePlannerAuditService;
use App\Services\User\UnplannedPreventivePlanner\UnplannedPreventivePlannerService;
use App\Services\UserReport\UnplannedPreventivePlannerReportService;
use Illuminate\Http\Request;
use App\Http\Requests\User\RecordActivityRequest;

class UnplannedPreventivePlannerController extends Controller
{
     /* store process record */
    public function store(Request $request)
    {
        try {
            return UnplannedPreventivePlannerService::storeUnplannedPreventivePlannerRecord($request);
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
            return UnplannedPreventivePlannerService::getUnplannedPreventivePlannerRecord($id);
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
            return UnplannedPreventivePlannerService::updateUnplannedPreventivePlannerRecord(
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
            return UnplannedPreventivePlannerService::moveStage(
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

    /* Unplanned preventive planner single report */
    public function unplannedPreventivePlannerSingleReport($id) 
    {
        try {
            return UnplannedPreventivePlannerReportService::generateReport(
                $id
            );
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to load report.',
            ], 500);
        }
    }

    /* Unplanned preventive planner audit code */
    public function unplannedPreventivePlannerAudit(Request $request, $recordId)
    {
        try {
            return UnplannedPreventivePlannerAuditService::getProcessRecordAudits(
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

