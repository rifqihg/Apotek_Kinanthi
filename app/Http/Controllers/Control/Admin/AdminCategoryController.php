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

class AdminCategoryController extends Controller
{
    /**
     * Display a listing of product/medicine categories.
     */
    public function index(Request $request)
    {
        // 1. Auto-seed standard starter categories if table is completely empty
        if (Category::count() === 0) {
            $defaultCategories = [
                ['name' => 'Obat Bebas & OTC', 'type' => 'medicine', 'description' => 'Obat bebas dan bebas terbatas untuk swalayan depan'],
                ['name' => 'Analgesik & Antipiretik', 'type' => 'medicine', 'description' => 'Pereda nyeri, pusing, dan penurun demam'],
                ['name' => 'Saluran Pernapasan (Batuk & Flu)', 'type' => 'medicine', 'description' => 'Obat batuk, pilek, asma, dan dekongestan'],
                ['name' => 'Saluran Pencernaan (Maag & Diare)', 'type' => 'medicine', 'description' => 'Antasida, obat maag, anti diare, pencahar'],
                ['name' => 'Antibiotik & Antimikroba', 'type' => 'medicine', 'description' => 'Antibiotik oral, kapsul, sirup kering (Keras)'],
                ['name' => 'Vitamin, Suplemen & Herbal', 'type' => 'both', 'description' => 'Multivitamin, suplemen daya tahan, fitofarmaka'],
                ['name' => 'Obat Luar (Salep, Krim & Tetes)', 'type' => 'medicine', 'description' => 'Salep kulit, tetes mata, tetes telinga'],
                ['name' => 'Alat Kesehatan & P3K', 'type' => 'both', 'description' => 'Kasa, perban, plester, termometer, spuit'],
                ['name' => 'Perlengkapan Bayi (Baby Care)', 'type' => 'both', 'description' => 'Minyak telon, bedak bayi, perlengkapan anak'],
                ['name' => 'Bahan Baku Racikan', 'type' => 'raw_material', 'description' => 'Zat aktif, pelarut, dan bahan pengisi puyer/kapsul'],
            ];

            foreach ($defaultCategories as $cat) {
                Category::firstOrCreate(['name' => $cat['name']], $cat);
            }
        }

        $search = $request->query('search');
        $type = $request->query('type', 'all');

        // Single Ultra-Fast Aggregate for Statistics
        $statsRaw = DB::table('categories')
            ->selectRaw('
                COUNT(*) as total,
                COUNT(CASE WHEN type = "medicine" THEN 1 END) as medicine,
                COUNT(CASE WHEN type = "raw_material" THEN 1 END) as raw_material,
                COUNT(CASE WHEN type = "both" THEN 1 END) as both_types
            ')
            ->first();

        $totalLinked = (int) DB::table('medicines')->whereNotNull('category_id')->count();

        $stats = [
            'total' => (int) ($statsRaw->total ?? 0),
            'medicine' => (int) ($statsRaw->medicine ?? 0),
            'raw_material' => (int) ($statsRaw->raw_material ?? 0),
            'both' => (int) ($statsRaw->both_types ?? 0),
            'totalLinkedMedicines' => $totalLinked,
        ];

        $query = Category::select(['id', 'name', 'type', 'description', 'created_at'])
            ->withCount('medicines');

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%");
            });
        }

        if ($type && $type !== 'all') {
            $query->where('type', $type);
        }

        $categories = $query->orderBy('name', 'asc')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('Control/Admin/Categories', [
            'categories' => $categories,
            'stats' => fn () => $stats,
            'filters' => [
                'search' => $search ?? '',
                'type' => $type,
            ]
        ]);
    }

    /**
     * Store a newly created category.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:categories,name',
            'type' => 'nullable|string|in:medicine,raw_material,both',
            'description' => 'nullable|string|max:500',
        ]);

        $category = Category::create([
            'name' => trim($validated['name']),
            'type' => $validated['type'] ?? 'both',
            'description' => $validated['description'] ?? null,
        ]);

        AuditTrail::log(
            $request->user()->id,
            'CREATE_CATEGORY',
            "Menambah kategori produk baru: {$category->name}",
            Category::class,
            $category->id
        );

        Cache::forget('categories_dropdown_list');

        if ($request->expectsJson()) {
            return response()->json([
                'category' => $category->only(['id', 'name', 'type']),
                'message' => "Kategori '{$category->name}' berhasil ditambahkan.",
            ], 201);
        }

        return redirect()->back()->with('success', "Kategori '{$category->name}' berhasil ditambahkan.");
    }

    /**
     * Update an existing category.
     */
    public function update(Request $request, Category $category)
    {
        $validated = $request->validate([
            'name' => "required|string|max:255|unique:categories,name,{$category->id}",
            'type' => 'nullable|string|in:medicine,raw_material,both',
            'description' => 'nullable|string|max:500',
        ]);

        $oldName = $category->name;
        $category->update([
            'name' => trim($validated['name']),
            'type' => $validated['type'] ?? 'both',
            'description' => $validated['description'] ?? null,
        ]);

        // Keep string 'kategori' in medicines in sync
        Medicine::where('category_id', $category->id)->update([
            'kategori' => $category->name
        ]);

        AuditTrail::log(
            $request->user()->id,
            'UPDATE_CATEGORY',
            "Mengubah kategori '{$oldName}' menjadi '{$category->name}'",
            Category::class,
            $category->id
        );

        Cache::forget('categories_dropdown_list');

        return redirect()->back()->with('success', "Kategori '{$category->name}' berhasil diperbarui.");
    }

    /**
     * Delete a category.
     */
    public function destroy(Request $request, Category $category)
    {
        $medicineCount = $category->medicines()->count();
        if ($medicineCount > 0) {
            return redirect()->back()->with('error', "Kategori '{$category->name}' tidak dapat dihapus karena masih digunakan oleh {$medicineCount} produk obat.");
        }

        $categoryName = $category->name;
        $category->delete();

        AuditTrail::log(
            $request->user()->id,
            'DELETE_CATEGORY',
            "Menghapus kategori '{$categoryName}'",
            Category::class,
            $category->id
        );

        Cache::forget('categories_dropdown_list');

        return redirect()->back()->with('success', "Kategori '{$categoryName}' berhasil dihapus.");
    }
}

