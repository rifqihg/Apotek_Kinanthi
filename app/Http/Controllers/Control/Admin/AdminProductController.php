<?php

namespace App\Http\Controllers\Control\Admin;

use App\Http\Controllers\Controller;
use App\Models\Control\AuditTrail;
use App\Models\Control\Category;
use App\Models\Control\Medicine;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class AdminProductController extends Controller
{
    /**
     * Display a listing of products/medicines with category sorting and assignment.
     */
    public function index(Request $request)
    {
        $search = $request->query('search');
        $tab = $request->query('tab', 'all'); // 'all' | 'uncategorized' | 'categorized'
        $categoryId = $request->query('category_id');
        $classification = $request->query('classification');

        // 1. Single Ultra-Fast Aggregate for Statistics
        $statsRaw = DB::table('medicines')
            ->selectRaw('
                COUNT(*) as total,
                COUNT(CASE WHEN category_id IS NULL THEN 1 END) as uncategorized,
                COUNT(CASE WHEN category_id IS NOT NULL THEN 1 END) as categorized
            ')
            ->first();

        $stats = [
            'total' => (int) ($statsRaw->total ?? 0),
            'uncategorized' => (int) ($statsRaw->uncategorized ?? 0),
            'categorized' => (int) ($statsRaw->categorized ?? 0),
        ];

        // 2. Optimized Medicine Query (only 10 lightweight columns)
        $query = Medicine::select([
            'id',
            'nama_obat',
            'kode_obat',
            'barcode',
            'satuan_stok',
            'classification',
            'category_id',
            'kategori',
            'threshold_min',
            'status',
            'created_at'
        ])->with(['category:id,name']);

        // Search Filter
        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('nama_obat', 'like', "%{$search}%")
                  ->orWhere('kode_obat', 'like', "%{$search}%")
                  ->orWhere('barcode', 'like', "%{$search}%")
                  ->orWhere('kategori', 'like', "%{$search}%");
            });
        }

        // Tab Filter
        if ($tab === 'uncategorized') {
            $query->whereNull('category_id');
        } elseif ($tab === 'categorized') {
            $query->whereNotNull('category_id');
        }

        // Specific Category Filter
        if ($categoryId && $categoryId !== 'all') {
            $query->where('category_id', (int) $categoryId);
        }

        // Specific Classification (Golongan) Filter
        if ($classification && $classification !== 'all') {
            $query->where('classification', $classification);
        }

        $medicines = $query->orderBy('nama_obat', 'asc')
            ->paginate(10)
            ->withQueryString();

        return Inertia::render('Control/Admin/Products', [
            'medicines' => $medicines,
            'categories' => fn () => Cache::remember('categories_dropdown_list', 86400, fn() => Category::select(['id', 'name', 'type'])->orderBy('name', 'asc')->get()),
            'stats' => fn () => $stats,
            'filters' => [
                'search' => $search ?? '',
                'tab' => $tab,
                'category_id' => $categoryId ?? '',
                'classification' => $classification ?? '',
            ]
        ]);
    }

    /**
     * Update category and classification for a specific medicine.
     */
    public function updateCategory(Request $request, Medicine $medicine)
    {
        $validated = $request->validate([
            'category_id' => 'nullable|exists:categories,id',
            'classification' => 'required|in:narkotika,psikotropika,prekursor,obat_keras,bebas_terbatas,bebas',
            'threshold_min' => 'nullable|integer|min:0',
        ]);

        $categoryName = null;
        if (!empty($validated['category_id'])) {
            $cat = Category::find($validated['category_id']);
            if ($cat) {
                $categoryName = $cat->name;
            }
        }

        $medicine->update([
            'category_id' => $validated['category_id'] ?? null,
            'kategori' => $categoryName,
            'classification' => $validated['classification'],
            'threshold_min' => $validated['threshold_min'] ?? $medicine->threshold_min,
        ]);

        AuditTrail::log(
            $request->user()->id,
            'ASSIGN_MEDICINE_CATEGORY',
            "Memperbarui kategori obat '{$medicine->nama_obat}' menjadi '" . ($categoryName ?: 'Belum Ada Kategori') . "' ({$medicine->classification})",
            Medicine::class,
            $medicine->id
        );

        return redirect()->back()->with('success', "Kategori dan golongan obat '{$medicine->nama_obat}' berhasil diperbarui.");
    }

    /**
     * Bulk assign multiple medicines to a category.
     */
    public function bulkAssignCategory(Request $request)
    {
        $validated = $request->validate([
            'medicine_ids' => 'required|array|min:1',
            'medicine_ids.*' => 'exists:medicines,id',
            'category_id' => 'required|exists:categories,id',
        ]);

        $category = Category::findOrFail($validated['category_id']);

        Medicine::whereIn('id', $validated['medicine_ids'])->update([
            'category_id' => $category->id,
            'kategori' => $category->name,
        ]);

        AuditTrail::log(
            $request->user()->id,
            'BULK_ASSIGN_CATEGORY',
            "Memasukkan " . count($validated['medicine_ids']) . " obat ke kategori '{$category->name}'",
            Category::class,
            $category->id
        );

        return redirect()->back()->with('success', count($validated['medicine_ids']) . " obat berhasil dimasukkan ke kategori '{$category->name}'.");
    }
}

