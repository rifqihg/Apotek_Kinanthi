<?php

namespace App\Http\Controllers\Control\Apoteker;

use App\Http\Controllers\Controller;
use App\Models\Patient;
use App\Models\PatientCounseling;
use App\Models\Prescription;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class ApotekerCounselingController extends Controller
{
    /**
     * Buku Register Konseling Pasien (Digitalisasi Pelayanan Farmasi Klinis)
     */
    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        $startDate = $request->query('start_date');
        $endDate = $request->query('end_date');

        // 1. KPI Stats Singkat (1 Query Ringan)
        $now = Carbon::now();
        $startOfMonth = $now->copy()->startOfMonth()->toDateString();
        $endOfMonth = $now->copy()->endOfMonth()->toDateString();

        $statsRaw = DB::table('patient_counselings')
            ->selectRaw("
                COUNT(*) as total_counselings,
                COUNT(CASE WHEN counseling_date BETWEEN ? AND ? THEN 1 END) as this_month,
                COUNT(DISTINCT patient_id) as unique_patients
            ", [$startOfMonth, $endOfMonth])
            ->first();

        $stats = [
            'total' => (int) ($statsRaw->total_counselings ?? 0),
            'this_month' => (int) ($statsRaw->this_month ?? 0),
            'unique_patients' => (int) ($statsRaw->unique_patients ?? 0),
        ];

        // 2. Query Utama dengan Eager Loading Selektif (Zero N+1)
        $query = PatientCounseling::select([
            'id',
            'counseling_date',
            'patient_id',
            'prescription_id',
            'diagnosis',
            'medicines_summary',
            'counseling_material',
            'follow_up',
            'pharmacist_id',
            'created_at',
        ])->with([
            'patient:id,name,phone',
            'prescription:id,prescription_number',
            'pharmacist:id,name',
        ]);

        if ($startDate && $endDate) {
            $query->whereBetween('counseling_date', [$startDate, $endDate]);
        } elseif ($startDate) {
            $query->whereDate('counseling_date', '>=', $startDate);
        } elseif ($endDate) {
            $query->whereDate('counseling_date', '<=', $endDate);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('diagnosis', 'like', "%{$search}%")
                  ->orWhere('medicines_summary', 'like', "%{$search}%")
                  ->orWhere('counseling_material', 'like', "%{$search}%")
                  ->orWhere('follow_up', 'like', "%{$search}%")
                  ->orWhereHas('patient', function ($qp) use ($search) {
                      $qp->where('name', 'like', "%{$search}%");
                  })
                  ->orWhereHas('prescription', function ($qrx) use ($search) {
                      $qrx->where('prescription_number', 'like', "%{$search}%");
                  });
            });
        }

        $counselings = $query->orderBy('counseling_date', 'desc')
            ->orderBy('id', 'desc')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('Control/Apoteker/Counselings/Index', [
            'counselings' => $counselings,
            'stats' => fn () => $stats,
            'recentPatients' => fn () => Patient::orderBy('name')
                ->limit(30)
                ->get(['id', 'name', 'phone']),
            'filters' => [
                'search' => $search,
                'start_date' => $startDate ?? '',
                'end_date' => $endDate ?? '',
            ]
        ]);
    }

    /**
     * Simpan Konseling Baru (Bisa dipanggil dari Detail Resep maupun Menu Register)
     */
    public function store(Request $request)
    {
        $v = $request->validate([
            'counseling_date' => 'required|date',
            'patient_id' => 'required|exists:patients,id',
            'prescription_id' => 'nullable|exists:prescriptions,id',
            'diagnosis' => 'nullable|string|max:255',
            'medicines_summary' => 'required|string|max:1000',
            'counseling_material' => 'required|string|max:3000',
            'follow_up' => 'nullable|string|max:2000',
        ], [
            'patient_id.required' => 'Pasien wajib dipilih.',
            'medicines_summary.required' => 'Daftar obat yang diberikan wajib diisi.',
            'counseling_material.required' => 'Materi konseling wajib diisi sesuai standar pelayanan.',
        ]);

        PatientCounseling::create([
            'counseling_date' => $v['counseling_date'],
            'patient_id' => $v['patient_id'],
            'prescription_id' => $v['prescription_id'] ?? null,
            'diagnosis' => $v['diagnosis'] ?? null,
            'medicines_summary' => $v['medicines_summary'],
            'counseling_material' => $v['counseling_material'],
            'follow_up' => $v['follow_up'] ?? null,
            'pharmacist_id' => auth()->id(),
        ]);

        return back()->with('success', 'Catatan konseling pasien berhasil disimpan ke dalam register.');
    }

    /**
     * Hapus Catatan Konseling (Admin / Pembuat)
     */
    public function destroy($id)
    {
        $counseling = PatientCounseling::findOrFail($id);

        if (auth()->user()->role !== 'admin' && $counseling->pharmacist_id !== auth()->id()) {
            abort(403, 'Akses ditolak: Anda hanya dapat menghapus catatan konseling milik sendiri.');
        }

        $counseling->delete();

        return back()->with('success', 'Catatan konseling berhasil dihapus.');
    }
}

