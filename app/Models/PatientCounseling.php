<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PatientCounseling extends Model
{
    protected $table = 'patient_counselings';

    protected $fillable = [
        'counseling_date',
        'patient_id',
        'prescription_id',
        'diagnosis',
        'medicines_summary',
        'counseling_material',
        'follow_up',
        'pharmacist_id',
    ];

    protected $casts = [
        'counseling_date' => 'date',
    ];

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function prescription(): BelongsTo
    {
        return $this->belongsTo(Prescription::class);
    }

    public function pharmacist(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pharmacist_id');
    }
}

