<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pelayanan Farmasi Klinis: Konseling Pasien (Permenkes RI No. 73/2016)
     */
    public function up(): void
    {
        Schema::create('patient_counselings', function (Blueprint $table) {
            $table->id();
            $table->date('counseling_date');
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->foreignId('prescription_id')->nullable()->constrained('prescriptions')->nullOnDelete();
            $table->string('diagnosis')->nullable();
            $table->text('medicines_summary');
            $table->text('counseling_material');
            $table->text('follow_up')->nullable();
            $table->foreignId('pharmacist_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('counseling_date', 'patient_counselings_date_idx');
            $table->index('patient_id', 'patient_counselings_patient_idx');
            $table->index('prescription_id', 'patient_counselings_prescription_idx');
            $table->index('pharmacist_id', 'patient_counselings_pharmacist_idx');
            $table->index(['counseling_date', 'patient_id'], 'patient_counselings_date_patient_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_counselings');
    }
};

