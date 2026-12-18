<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SpareInstrumentMaster extends Model
{
    use \App\Models\Concerns\FastDateSerialization;

    protected $table = 'spare_instrument_masters';

    protected $fillable = [
        'instrument_name',
        'instrument_id_no',
        'make',
        'sr_no_model_no',
        'location',
        'least_count',
        'accuracy',
        'instrument_range',
        'operating_range',
        'calibration_test_points',
        'stage_id',
        'process_id',        
        'hod_review_comments',
        'hod_review_attachment',
        'qa_review_attachment',
        'qa_review_comments',
        'initiator_id',
        'is_imported',
        'category',
        'department_id',
        'asset_code',
        'disabled_status',
        'instrument_attachment',
        'status_attachment',
        'status_remark',
        'is_workflow_required',
    ];

    protected $casts = [
        'hod_review_attachment' => 'array',
        'qa_review_attachment' => 'array',
        'instrument_attachment' => 'array',
        'status_attachment' => 'array',
    ];

    public function process()
    {
        return $this->belongsTo(Process::class);
    }

    public function stage()
    {
        return $this->belongsTo(Stage::class);
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function initiator()
    {
        return $this->belongsTo(User::class, 'initiator_id');
    }
}
