<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EquipmentMaster extends Model
{
    use \App\Models\Concerns\FastDateSerialization;

    protected $fillable = [
        'name',
        'equipment_id',
        'make',
        'model',
        'equipment_type',
        'equipment_name',
        'equipment_id_no',
        'equipment_make',
        'equipment_model',
        'equipment_location',
        'asset_code',
        'capacity',
        'checklist_config',
        'stage_id',
        'process_id',
        'initiator_id',
        'department_id',
        'is_imported',
        'hod_review_comments',
        'qa_review_comments',
        'cancellation_remark',
        'cancellation_attachment',
        'disabled_status',
        'instrument_attachment',
        'status_attachment',
        'status_remark',
        'is_workflow_required',
    ];

    protected $casts = [
        'checklist_config' => 'array',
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
