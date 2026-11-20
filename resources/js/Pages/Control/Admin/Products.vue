<script setup>
import { ref, computed } from 'vue';
import { Head, useForm, router, Link } from '@inertiajs/vue3';
import ControlLayout from '@/Layouts/ControlLayout.vue';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { 
    Dialog, 
    DialogContent, 
    DialogDescription, 
    DialogFooter, 
    DialogHeader, 
    DialogTitle 
} from '@/Components/ui/dialog';

defineOptions({ layout: ControlLayout });

const props = defineProps({
    medicines: {
        type: Object,
        default: () => ({ data: [], total: 0 }),
    },
    categories: {
        type: Array,
        default: () => [],
    },
    stats: {
        type: Object,
        default: () => ({ total: 0, uncategorized: 0, categorized: 0 }),
    },
    filters: {
        type: Object,
        default: () => ({ search: '', tab: 'all', category_id: '', classification: '' }),
    },
});

const search = ref(props.filters?.search || '');
const activeTab = ref(props.filters?.tab || 'all');
const selectedCategoryFilter = ref(props.filters?.category_id || '');
const selectedClassificationFilter = ref(props.filters?.classification || '');

const applyFilters = () => {
    router.get(
        route('control.admin.products'),
        {
            search: search.value,
            tab: activeTab.value,
            category_id: selectedCategoryFilter.value,
            classification: selectedClassificationFilter.value,
        },
        { 
            only: ['medicines', 'stats', 'filters'],
            preserveState: true, 
            preserveScroll: true,
            replace: true 
        }
    );
};

const switchTab = (tab) => {
    activeTab.value = tab;
    applyFilters();
};

const clearSearch = () => {
    search.value = '';
    applyFilters();
};

// Modal Edit Kategori Single Medicine
const isEditModalOpen = ref(false);
const editingMedicine = ref(null);

const editForm = useForm({
    category_id: '',
    classification: 'bebas',
    threshold_min: 10,
});

const openEditModal = (medicine) => {
    editingMedicine.value = medicine;
    editForm.category_id = medicine.category_id || '';
    editForm.classification = medicine.classification || 'bebas';
    editForm.threshold_min = medicine.threshold_min ?? 10;
    isEditModalOpen.value = true;
};

const submitEdit = () => {
    if (!editingMedicine.value) return;
    editForm.put(route('control.admin.products.update-category', editingMedicine.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            isEditModalOpen.value = false;
            editingMedicine.value = null;
        },
    });
};

// Bulk Assign Multi-Selection
const selectedIds = ref([]);
const isBulkModalOpen = ref(false);
const bulkCategory = ref('');

const isAllSelected = computed(() => {
    const list = props.medicines?.data || [];
    return list.length > 0 && selectedIds.value.length === list.length;
});

const toggleSelectAll = (e) => {
    const list = props.medicines?.data || [];
    if (e.target.checked) {
        selectedIds.value = list.map(m => m.id);
    } else {
        selectedIds.value = [];
    }
};

const toggleSelectOne = (id) => {
    const idx = selectedIds.value.indexOf(id);
    if (idx > -1) {
        selectedIds.value.splice(idx, 1);
    } else {
        selectedIds.value.push(id);
    }
};

const openBulkModal = () => {
    if (selectedIds.value.length === 0) return;
    bulkCategory.value = props.categories[0]?.id || '';
    isBulkModalOpen.value = true;
};

const submitBulkAssign = () => {
    if (!bulkCategory.value || selectedIds.value.length === 0) return;
    router.post(
        route('control.admin.products.bulk-assign'),
        {
            medicine_ids: selectedIds.value,
            category_id: bulkCategory.value,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                isBulkModalOpen.value = false;
                selectedIds.value = [];
            },
        }
    );
};

// Golongan styling helper
const getClassificationBadge = (c) => {
    switch (c) {
        case 'narkotika':
            return 'bg-red-100 text-red-800 dark:bg-red-950/40 dark:text-red-400 border-red-300';
        case 'psikotropika':
            return 'bg-purple-100 text-purple-800 dark:bg-purple-950/40 dark:text-purple-400 border-purple-300';
        case 'prekursor':
            return 'bg-blue-100 text-blue-800 dark:bg-blue-950/40 dark:text-blue-400 border-blue-300';
        case 'obat_keras':
            return 'bg-rose-50 text-rose-700 dark:bg-rose-950/40 dark:text-rose-400 border-rose-200';
        case 'bebas_terbatas':
            return 'bg-amber-50 text-amber-700 dark:bg-amber-950/40 dark:text-amber-400 border-amber-200';
        default:
            return 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-400 border-emerald-200';
    }
};

const getClassificationLabel = (c) => {
    switch (c) {
        case 'narkotika': return 'Narkotika';
        case 'psikotropika': return 'Psikotropika';
        case 'prekursor': return 'Prekursor';
        case 'obat_keras': return 'Obat Keras (K)';
        case 'bebas_terbatas': return 'Bebas Terbatas';
        default: return 'Obat Bebas';
    }
};
</script>

<template>
    <Head title="Master Produk Obat" />

    <div class="space-y-4">
        <!-- ═══ BENTO COCKPIT HEADER ═══ -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-3.5 items-stretch">
            <!-- SISI KIRI: KONSOL OPERASIONAL (lg:col-span-8) -->
            <div class="lg:col-span-8 bg-white dark:bg-card border border-slate-200/80 dark:border-border rounded-xl p-3 sm:p-3.5 shadow-2xs flex flex-col justify-between gap-2.5">
                <!-- Baris 1: Filter Tabs (Pills) & Tombol Bulk Aksi -->
                <div class="flex items-center justify-between gap-2 w-full">
                    <div class="flex items-center gap-1.5 overflow-x-auto no-scrollbar w-full sm:w-auto">
                        <button
                            type="button"
                            @click="switchTab('all')"
                            class="h-9 px-2.5 sm:px-3 rounded-lg text-xs font-semibold transition-all flex items-center justify-center gap-1.5 flex-auto sm:flex-none sm:w-auto whitespace-nowrap cursor-pointer"
                            :class="activeTab === 'all' 
                                ? 'bg-slate-900 dark:bg-slate-100 text-white dark:text-slate-900 shadow-xs' 
                                : 'bg-slate-100 dark:bg-muted text-slate-600 dark:text-muted-foreground hover:bg-slate-200/70 dark:hover:bg-muted/80'"
                        >
                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
                            </svg>
                            <span>Semua Produk</span>
                            <span 
                                v-if="stats.total" 
                                class="px-1.5 py-0.5 rounded-full text-[10px] font-bold"
                                :class="activeTab === 'all' ? 'bg-white/20 dark:bg-slate-900/20 text-white dark:text-slate-900' : 'bg-slate-200 dark:bg-card text-slate-700 dark:text-foreground'"
                            >{{ stats.total }}</span>
                        </button>

                        <button
                            type="button"
                            @click="switchTab('uncategorized')"
                            class="h-9 px-2.5 sm:px-3 rounded-lg text-xs font-semibold transition-all flex items-center justify-center gap-1.5 flex-auto sm:flex-none sm:w-auto whitespace-nowrap cursor-pointer"
                            :class="activeTab === 'uncategorized' 
                                ? 'bg-amber-600 text-white shadow-xs' 
                                : 'bg-slate-100 dark:bg-muted text-slate-600 dark:text-muted-foreground hover:bg-slate-200/70 dark:hover:bg-muted/80'"
                        >
                            <svg class="w-3.5 h-3.5" :class="activeTab === 'uncategorized' ? 'text-white' : 'text-amber-500'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                            </svg>
                            <span>Belum Berkategori</span>
                            <span 
                                v-if="stats.uncategorized" 
                                class="px-1.5 py-0.5 rounded-full text-[10px] font-bold"
                                :class="activeTab === 'uncategorized' ? 'bg-white/20 text-white' : 'bg-amber-100 dark:bg-amber-950/60 text-amber-800 dark:text-amber-300'"
                            >{{ stats.uncategorized }}</span>
                        </button>

                        <button
                            type="button"
                            @click="switchTab('categorized')"
                            class="h-9 px-2.5 sm:px-3 rounded-lg text-xs font-semibold transition-all flex items-center justify-center gap-1.5 flex-auto sm:flex-none sm:w-auto whitespace-nowrap cursor-pointer"
                            :class="activeTab === 'categorized' 
                                ? 'bg-emerald-600 text-white shadow-xs' 
                                : 'bg-slate-100 dark:bg-muted text-slate-600 dark:text-muted-foreground hover:bg-slate-200/70 dark:hover:bg-muted/80'"
                        >
                            <svg class="w-3.5 h-3.5" :class="activeTab === 'categorized' ? 'text-white' : 'text-emerald-500'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <span>Sudah Berkategori</span>
                            <span 
                                v-if="stats.categorized" 
                                class="px-1.5 py-0.5 rounded-full text-[10px] font-bold"
                                :class="activeTab === 'categorized' ? 'bg-white/20 text-white' : 'bg-emerald-100 dark:bg-emerald-950/60 text-emerald-800 dark:text-emerald-200'"
                            >{{ stats.categorized }}</span>
                        </button>
                    </div>

                    <!-- Tombol Bulk Assign (Desktop & Mobile jika item terpilih) -->
                    <div v-if="selectedIds.length > 0" class="flex items-center gap-2">
                        <Button 
                            type="button" 
                            size="sm" 
                            @click="openBulkModal"
                            class="h-9 px-3 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold rounded-lg shadow-xs transition-all active:scale-[0.98] shrink-0 inline-flex items-center gap-1.5 cursor-pointer"
                        >
                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z" />
                            </svg>
                            <span>Atur Kategori ({{ selectedIds.length }})</span>
                        </Button>
                    </div>
                </div>

                <!-- Baris 2: Search, Filter Kategori & Filter Golongan Sebaris -->
                <div class="grid grid-cols-1 sm:grid-cols-12 gap-2 w-full">
                    <!-- Search Input -->
                    <div class="sm:col-span-6 relative">
                        <svg class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-muted-foreground pointer-events-none" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                        <input 
                            type="text" 
                            v-model="search" 
                            @keydown.enter.prevent="applyFilters"
                            placeholder="Cari nama obat, barcode, kode..." 
                            class="w-full h-9 pl-9 pr-9 bg-slate-50 dark:bg-background border border-slate-200 dark:border-input rounded-lg text-xs font-medium text-foreground placeholder-muted-foreground focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-emerald-500 transition-all"
                        />
                        <div class="absolute right-2 top-1/2 -translate-y-1/2 flex items-center">
                            <button 
                                v-if="search" 
                                type="button" 
                                @click="clearSearch" 
                                class="p-1 text-muted-foreground hover:text-foreground rounded-full hover:bg-muted transition-colors cursor-pointer"
                                title="Hapus pencarian"
                            >
                                <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                                </svg>
                            </button>
                        </div>
                    </div>

                    <!-- Dropdown Kategori -->
                    <div class="sm:col-span-3">
                        <select 
                            v-model="selectedCategoryFilter" 
                            @change="applyFilters"
                            class="w-full h-9 bg-slate-50 dark:bg-background border border-slate-200 dark:border-input rounded-lg px-2.5 text-xs font-medium text-foreground focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-emerald-500 cursor-pointer transition-all"
                        >
                            <option value="">Semua Kategori</option>
                            <option v-for="c in categories" :key="c.id" :value="c.id">
                                {{ c.name }}
                            </option>
                        </select>
                    </div>

                    <!-- Dropdown Golongan -->
                    <div class="sm:col-span-3">
                        <select 
                            v-model="selectedClassificationFilter" 
                            @change="applyFilters"
                            class="w-full h-9 bg-slate-50 dark:bg-background border border-slate-200 dark:border-input rounded-lg px-2.5 text-xs font-medium text-foreground focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-emerald-500 cursor-pointer transition-all"
                        >
                            <option value="">Semua Golongan</option>
                            <option value="bebas">Obat Bebas</option>
                            <option value="bebas_terbatas">Bebas Terbatas</option>
                            <option value="obat_keras">Obat Keras</option>
                            <option value="prekursor">Prekursor</option>
                            <option value="psikotropika">Psikotropika</option>
                            <option value="narkotika">Narkotika</option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- SISI KANAN: 2 STAT CARDS (lg:col-span-4) -->
            <div class="lg:col-span-4 grid grid-cols-2 gap-2.5">
                <!-- Card 1: Belum Berkategori -->
                <div 
                    @click="switchTab('uncategorized')"
                    class="bg-white dark:bg-card border rounded-xl p-3 sm:p-3.5 shadow-2xs flex flex-col justify-between h-full cursor-pointer transition-all hover:border-amber-400"
                    :class="stats.uncategorized > 0 ? 'border-amber-300 dark:border-amber-800/60 bg-amber-50/20' : 'border-slate-200/80 dark:border-border'"
                >
                    <div class="flex items-center justify-between gap-1">
                        <span class="text-[9.5px] sm:text-[10px] font-bold uppercase tracking-wider text-amber-700 dark:text-amber-400 truncate">
                            BELUM DI RAK
                        </span>
                        <div class="w-6 h-6 rounded-full flex items-center justify-center shrink-0" :class="stats.uncategorized > 0 ? 'bg-amber-100 dark:bg-amber-950/60 text-amber-700 dark:text-amber-300 animate-pulse' : 'bg-slate-100 dark:bg-muted text-slate-500'">
                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                            </svg>
                        </div>
                    </div>
                    <div class="my-1 truncate">
                        <span class="text-2xl sm:text-3xl font-bold tracking-tight leading-none tabular-nums" :class="stats.uncategorized > 0 ? 'text-amber-700 dark:text-amber-400' : 'text-slate-900 dark:text-foreground'">
                            {{ stats.uncategorized }}
                        </span>
                    </div>
                    <p class="text-[11px] font-medium text-slate-400 dark:text-muted-foreground truncate">
                        {{ stats.uncategorized > 0 ? 'Perlu disortir ke rak' : 'Semua tertata di rak' }}
                    </p>
                </div>

                <!-- Card 2: Sudah Berkategori -->
                <div 
                    @click="switchTab('categorized')"
                    class="bg-white dark:bg-card border border-slate-200/80 dark:border-border rounded-xl p-3 sm:p-3.5 shadow-2xs flex flex-col justify-between h-full cursor-pointer transition-all hover:border-emerald-400"
                >
                    <div class="flex items-center justify-between gap-1">
                        <span class="text-[9.5px] sm:text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:text-muted-foreground truncate">
                            SUDAH DI RAK
                        </span>
                        <div class="w-6 h-6 rounded-full bg-emerald-50 dark:bg-emerald-950/50 flex items-center justify-center text-emerald-600 dark:text-emerald-400 shrink-0">
                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                        </div>
                    </div>
                    <div class="my-1 truncate">
                        <span class="text-2xl sm:text-3xl font-bold tracking-tight leading-none text-emerald-600 dark:text-emerald-400 tabular-nums">
                            {{ stats.categorized }}
                        </span>
                    </div>
                    <p class="text-[11px] font-medium text-slate-400 dark:text-muted-foreground truncate">
                        Dari {{ stats.total }} total produk
                    </p>
                </div>
            </div>
        </div>

        <!-- ═══ TABEL MASTER PRODUK OBAT ═══ -->
        <div class="bg-white dark:bg-card border border-slate-200/80 dark:border-border rounded-xl shadow-2xs overflow-hidden">
            <div class="w-full overflow-x-auto">
                <Table class="w-full min-w-[800px] text-left border-collapse">
                    <TableHeader class="bg-muted/50 border-b border-border">
                        <TableRow class="hover:bg-transparent">
                            <TableHead class="w-[4%] min-w-[40px] text-center py-2.5 px-2">
                                <input 
                                    type="checkbox" 
                                    :checked="isAllSelected" 
                                    @change="toggleSelectAll"
                                    class="rounded border-input text-emerald-600 focus:ring-emerald-500 cursor-pointer"
                                />
                            </TableHead>
                            <TableHead class="w-[34%] min-w-[240px] text-left text-xs font-semibold text-muted-foreground uppercase tracking-wider py-2.5 px-3 whitespace-nowrap">
                                Nama Obat & Identitas
                            </TableHead>
                            <TableHead class="w-[18%] min-w-[140px] text-center text-xs font-semibold text-muted-foreground uppercase tracking-wider py-2.5 px-3 whitespace-nowrap">
                                Golongan (Hukum)
                            </TableHead>
                            <TableHead class="w-[22%] min-w-[170px] text-center text-xs font-semibold text-muted-foreground uppercase tracking-wider py-2.5 px-3 whitespace-nowrap">
                                Kategori / Rak
                            </TableHead>
                            <TableHead class="w-[11%] min-w-[90px] text-center text-xs font-semibold text-muted-foreground uppercase tracking-wider py-2.5 px-3 whitespace-nowrap">
                                Satuan Stok
                            </TableHead>
                            <TableHead class="w-[11%] min-w-[90px] text-center text-xs font-semibold text-muted-foreground uppercase tracking-wider py-2.5 px-3 whitespace-nowrap">
                                Aksi
                            </TableHead>
                        </TableRow>
                    </TableHeader>

                    <TableBody>
                        <TableRow v-if="medicines.data.length === 0">
                            <TableCell colspan="6" class="p-8 text-center text-xs text-muted-foreground">
                                Tidak ada produk obat yang sesuai dengan filter pencarian.
                            </TableCell>
                        </TableRow>

                        <TableRow 
                            v-for="med in medicines.data" 
                            :key="med.id"
                            class="h-10 border-b border-border/40 hover:bg-muted/30 transition-colors"
                            :class="selectedIds.includes(med.id) ? 'bg-emerald-50/30 dark:bg-emerald-950/20' : ''"
                        >
                            <!-- Checkbox -->
                            <TableCell class="py-2.5 px-2 align-middle text-center">
                                <input 
                                    type="checkbox" 
                                    :checked="selectedIds.includes(med.id)"
                                    @change="toggleSelectOne(med.id)"
                                    class="rounded border-input text-emerald-600 focus:ring-emerald-500 cursor-pointer"
                                />
                            </TableCell>

                            <!-- Nama Obat & Identitas -->
                            <TableCell class="py-2.5 px-3 align-middle">
                                <div class="font-medium text-sm text-foreground leading-tight">{{ med.nama_obat }}</div>
                                <div class="text-[11px] text-muted-foreground flex items-center gap-2 mt-0.5">
                                    <span v-if="med.barcode" class="font-mono">Barcode: {{ med.barcode }}</span>
                                    <span v-if="med.kode_obat" class="font-mono">SKU: {{ med.kode_obat }}</span>
                                </div>
                            </TableCell>

                            <!-- Golongan -->
                            <TableCell class="py-2.5 px-3 align-middle text-center whitespace-nowrap">
                                <div class="flex items-center justify-center">
                                    <span 
                                        class="inline-flex items-center px-2 py-0.5 rounded text-[10.5px] font-medium border uppercase tracking-wider"
                                        :class="getClassificationBadge(med.classification)"
                                    >
                                        {{ getClassificationLabel(med.classification) }}
                                    </span>
                                </div>
                            </TableCell>

                            <!-- Kategori / Rak -->
                            <TableCell class="py-2.5 px-3 align-middle text-center whitespace-nowrap">
                                <div v-if="med.category" class="flex items-center justify-center gap-1.5">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-medium bg-slate-100 text-slate-800 dark:bg-muted dark:text-muted-foreground border border-border">
                                        {{ med.category.name }}
                                    </span>
                                </div>
                                <div v-else class="flex items-center justify-center gap-1.5">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded text-[10.5px] font-semibold bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300 border border-amber-300">
                                        ⚠️ Belum Ada Kategori
                                    </span>
                                </div>
                            </TableCell>

                            <!-- Satuan Stok -->
                            <TableCell class="py-2.5 px-3 align-middle text-center text-sm font-normal text-foreground whitespace-nowrap">
                                {{ med.satuan_stok || 'Pcs' }}
                            </TableCell>

                            <!-- Aksi -->
                            <TableCell class="py-2.5 px-3 align-middle text-center whitespace-nowrap">
                                <Button 
                                    type="button" 
                                    variant="outline" 
                                    size="sm" 
                                    @click="openEditModal(med)"
                                    class="h-7 px-2.5 text-xs font-normal gap-1 hover:border-emerald-500 hover:text-emerald-600 cursor-pointer"
                                >
                                    <span>Atur Kategori</span>
                                </Button>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </div>

            <!-- Pagination -->
            <div v-if="medicines.links?.length > 3" class="p-3 border-t border-border flex items-center justify-between">
                <span class="text-xs text-muted-foreground">
                    Menampilkan {{ medicines.from || 0 }} - {{ medicines.to || 0 }} dari {{ medicines.total }} obat
                </span>
                <div class="flex items-center gap-1">
                    <template v-for="(link, i) in medicines.links" :key="i">
                        <Link 
                            v-if="link.url"
                            :href="link.url"
                            :only="['medicines', 'filters']"
                            preserve-state
                            preserve-scroll
                            v-html="link.label"
                            class="px-2.5 py-1 text-xs rounded border transition-colors"
                            :class="link.active ? 'bg-emerald-600 text-white border-emerald-600 font-bold' : 'bg-background border-border text-foreground hover:bg-muted'"
                        />
                        <span v-else v-html="link.label" class="px-2.5 py-1 text-xs text-muted-foreground opacity-50" />
                    </template>
                </div>
            </div>
        </div>

        <!-- ═══ MODAL ATUR KATEGORI & GOLONGAN OBAT ═══ -->
        <Dialog v-model:open="isEditModalOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Atur Kategori & Golongan Obat</DialogTitle>
                    <DialogDescription>
                        Tetapkan kelompok rak penyimpanan dan golongan hukum untuk produk ini.
                    </DialogDescription>
                </DialogHeader>

                <form @submit.prevent="submitEdit" class="space-y-3.5 py-2">
                    <div>
                        <label class="block text-xs font-semibold text-muted-foreground uppercase tracking-wider mb-1">
                            Nama Obat
                        </label>
                        <input 
                            type="text" 
                            :value="editingMedicine?.nama_obat" 
                            disabled 
                            class="w-full h-9 bg-muted border border-input rounded-md px-3 text-xs font-bold text-foreground cursor-not-allowed"
                        />
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-foreground uppercase tracking-wider mb-1">
                            Golongan Regulasi (Hukum BPOM/Kemenkes) <span class="text-rose-500">*</span>
                        </label>
                        <select 
                            v-model="editForm.classification" 
                            class="w-full h-9 bg-background border border-input rounded-md px-3 text-xs font-medium text-foreground focus:outline-none focus:ring-1 focus:ring-emerald-500 cursor-pointer"
                            required
                        >
                            <option value="bebas">Obat Bebas (Lingkaran Hijau)</option>
                            <option value="bebas_terbatas">Bebas Terbatas (Lingkaran Biru)</option>
                            <option value="obat_keras">Obat Keras (Lingkaran Merah K)</option>
                            <option value="prekursor">Prekursor Farmasi</option>
                            <option value="psikotropika">Psikotropika (Wajib Lapor SIPNAP)</option>
                            <option value="narkotika">Narkotika (Wajib Lapor SIPNAP & Lemari Kunci Ganda)</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-foreground uppercase tracking-wider mb-1">
                            Kategori Produk / Rak Apotek <span class="text-rose-500">*</span>
                        </label>
                        <select 
                            v-model="editForm.category_id" 
                            class="w-full h-9 bg-background border border-input rounded-md px-3 text-xs font-medium text-foreground focus:outline-none focus:ring-1 focus:ring-emerald-500 cursor-pointer"
                            required
                        >
                            <option value="" disabled>-- Pilih Kategori / Rak --</option>
                            <option v-for="c in categories" :key="c.id" :value="c.id">
                                {{ c.name }}
                            </option>
                        </select>
                        <p class="text-[10.5px] text-muted-foreground mt-1">
                            Kelompok rak tempat obat ini disimpan di apotek (misal: Sirup, Saluran Cerna, Vitamin, dll).
                        </p>
                    </div>

                    <DialogFooter class="pt-2">
                        <Button 
                            type="button" 
                            variant="outline" 
                            size="sm" 
                            @click="isEditModalOpen = false"
                        >
                            Batal
                        </Button>
                        <Button 
                            type="submit" 
                            size="sm"
                            :disabled="editForm.processing"
                            class="bg-emerald-600 hover:bg-emerald-700 text-white font-semibold"
                        >
                            {{ editForm.processing ? 'Menyimpan...' : 'Simpan Kategori' }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <!-- ═══ MODAL BULK ASSIGN KATEGORI ═══ -->
        <Dialog v-model:open="isBulkModalOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Masukkan Obat Terpilih ke Kategori</DialogTitle>
                    <DialogDescription>
                        Anda memilih <strong>{{ selectedIds.length }} obat</strong> untuk dimasukkan sekaligus ke dalam kategori rak.
                    </DialogDescription>
                </DialogHeader>

                <div class="space-y-3 py-2">
                    <div>
                        <label class="block text-xs font-semibold text-foreground uppercase tracking-wider mb-1">
                            Pilih Kategori Tujuan
                        </label>
                        <select 
                            v-model="bulkCategory" 
                            class="w-full h-9 bg-background border border-input rounded-md px-3 text-xs font-medium text-foreground focus:outline-none focus:ring-1 focus:ring-emerald-500 cursor-pointer"
                        >
                            <option v-for="c in categories" :key="c.id" :value="c.id">
                                {{ c.name }}
                            </option>
                        </select>
                    </div>
                </div>

                <DialogFooter class="pt-2">
                    <Button 
                        type="button" 
                        variant="outline" 
                        size="sm" 
                        @click="isBulkModalOpen = false"
                    >
                        Batal
                    </Button>
                    <Button 
                        type="button" 
                        size="sm"
                        @click="submitBulkAssign"
                        class="bg-emerald-600 hover:bg-emerald-700 text-white font-semibold"
                    >
                        Terapkan ke {{ selectedIds.length }} Obat
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>

