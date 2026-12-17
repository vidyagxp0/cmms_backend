<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Services\Master\MasterService;
use Illuminate\Http\Request;

class MasterController extends Controller
{
    /* change status function */
    public function updateMasterStatus(Request $request)
    {
        try {
            return MasterService::updateMasterStatus($request);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to Change Status.',
            ], 500);
        }
    }
}
