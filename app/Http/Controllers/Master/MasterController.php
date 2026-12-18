<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Services\Master\MasterService;
use Illuminate\Http\Request;

class MasterController extends Controller
{
    /* upload master attachments */
    public function uploadAttachments(Request $request)
    {
        try {
            return MasterService::uploadAttachments($request);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to upload attachment.',
            ], 500);
        }
    }

    /* update master status */
    public function updateMasterStatus(Request $request)
    {
        try {
            return MasterService::updateMasterStatus($request);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to update status.',
            ], 500);
        }
    }

    /* delete master attachment */
    public function deleteAttachment(Request $request)
    {
        try {
            return MasterService::deleteAttachment($request);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete attachment.',
            ], 500);
        }
    }
}
