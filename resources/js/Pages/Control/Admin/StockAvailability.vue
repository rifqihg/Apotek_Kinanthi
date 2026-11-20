<script setup>
import { ref, computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import ControlLayout from '@/Layouts/ControlLayout.vue';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';

defineOptions({ layout: ControlLayout });

const props = defineProps({
    medicines: {
        type: Object,
        default: () => ({ data: [], links: [] })
    },
    stats: {
        type: Object,
        default: () => ({ total: 0, habis: 0, menipis: 0, aman: 0 })
    },
    categories: {
        type: Array,
        default: () => []
    },
    filters: {
        type: Object,
        default: () => ({ search: '', tab: 'all', category: '', classification: '' })
    }
});

const search = ref(props.filters.search || '');
const activeTab = ref(props.filters.tab || 'all');
const selectedCategory = ref(props.filters.category || '');
const selectedClassification = ref(props.filters.classification || '');

let searchDebounceTimeout = null;

const applyFilter = (immediate = false) => {
    if (searchDebounceTimeout) clearTimeout(searchDebounceTimeout);

    const execute = () => {
        router.get(route('control.admin.reports.stock-availability'), {
            search: search.value || undefined,
            tab: activeTab.value !== 'all' ? activeTab.value : undefined,
            category: selectedCategory.value || undefined,
            classification: selectedClassification.value || undefined,
            page: 1
        }, {
            only: ['medicines', 'stats', 'filters'],
            preserveState: true,
            preserveScroll: true,
            replace: true
        });
    };

    if (immediate) {
        execute();
    } else {
        searchDebounceTimeout = setTimeout(execute, 350);
    }
};

const setTab = (tab) => {
    activeTab.value = tab;
    applyFilter(true);
};

const clearSearch = () => {
    search.value = '';
    applyFilter(true);
};

const resetAllFilters = () => {
    search.value = '';
    activeTab.value = 'all';
    selectedCategory.value = '';
    selectedClassification.value = '';
    applyFilter(true);
};

const printReport = () => {
    window.print();
};

const activeList = computed(() => props.medicines || { data: [], links: [] });
const statsData = computed(() => props.stats || { total: 0, habis: 0, menipis: 0, aman: 0 });

const currentDateFormatted = computed(() => {
    return new Intl.DateTimeFormat('id-ID', {
        day: '2-digit',
        month: 'long',
        year: 'numeric'
    }).format(new Date());
});

// Helper konversi multi-kemasan (Dual-Display Presisi)
const formatDualStock = (qty, med) => {
    const total = Number(qty) || 0;
    const ratio = Number(med?.rasio_konversi) || 1;
    const bigUnit = med?.satuan_besar;
    const smallUnit = med?.satuan_stok || 'Pcs';

    if (!bigUnit || ratio <= 1 || total < ratio) {
        return null;
    }

    const bigCount = Math.floor(total / ratio);
    const remCount = total % ratio;

    if (remCount === 0) {
        return `${bigCount} ${bigUnit}`;
    }
    return `${bigCount} ${bigUnit} + ${remCount} ${smallUnit}`;
};
</script>

<template>
    <Head title="Laporan Ketersediaan Stok" />

    <!-- PRINT ONLY HEADER (Khusus mode cetak fisik, tidak memicu margin space-y pada layar) -->
    <div class="hidden print:block mb-6 border-b border-slate-300 pb-4">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-xl font-bold text-slate-900 uppercase tracking-tight">Apotek Kinanthi</h1>
                <p class="text-xs text-slate-600">Laporan Ketersediaan Stok Fisik & Monitoring Defekta</p>
            </div>
            <div class="text-right text-xs text-slate-500">
                <p>Dicetak: {{ currentDateFormatted }}</p>
                <p>Filter Status: <span class="font-semibold uppercase">{{ activeTab }}</span></p>
            </div>
        </div>
    </div>

    <div class="space-y-4">
        <!-- BENTO COCKPIT HEADER (SCREEN ONLY) -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-3.5 items-stretch print:hidden">
            <!-- SISI KIRI: KONSOL OPERASIONAL & FILTER (lg:col-span-8) -->
            <div class="lg:col-span-8 bg-card border border-border rounded-xl p-3 sm:p-3.5 shadow-2xs flex flex-col justify-between gap-3">
                <!-- Baris 1: Filter Tabs (Pills) & Tombol Cetak Desktop -->
                <div class="flex items-center justify-between gap-2 w-full">
                    <div class="flex items-center gap-1.5 overflow-x-auto no-scrollbar w-full sm:w-auto">
                        <!-- Tab: Semua -->
                        <button
                            type="button"
                            @click="setTab('all')"
                            class="h-9 px-3 rounded-lg text-xs font-semibold transition-all flex items-center justify-center gap-1.5 flex-auto sm:flex-none whitespace-nowrap cursor-pointer"
                            :class="activeTab === 'all' 
                                ? 'bg-slate-900 dark:bg-slate-100 text-white dark:text-slate-900 shadow-xs' 
                                : 'bg-muted/70 text-muted-foreground hover:bg-muted'"
                        >
                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 10h16M4 14h16M4 18h16" />
                            </svg>
                            <span>Semua Obat</span>
                            <span 
                                class="px-1.5 py-0.5 rounded-full text-[10px] font-bold"
                                :class="activeTab === 'all' ? 'bg-white/20 dark:bg-slate-900/20 text-white dark:text-slate-900' : 'bg-background text-foreground border border-border/60'"
                            >{{ statsData.total }}</span>
                        </button>

                        <!-- Tab: Menipis -->
                        <button
                            type="button"
                            @click="setTab('menipis')"
                            class="h-9 px-3 rounded-lg text-xs font-semibold transition-all flex items-center justify-center gap-1.5 flex-auto sm:flex-none whitespace-nowrap cursor-pointer"
                            :class="activeTab === 'menipis' 
                                ? 'bg-amber-500 text-white shadow-xs' 
                                : 'bg-amber-50 dark:bg-amber-950/30 text-amber-700 dark:text-amber-400 hover:bg-amber-100/70 border border-amber-200/50 dark:border-amber-900/40'"
                        >
                            <span class="w-2 h-2 rounded-full bg-amber-500" :class="activeTab === 'menipis' ? 'bg-white' : 'animate-pulse'"></span>
                            <span>Menipis (Buffer)</span>
                            <span 
                                class="px-1.5 py-0.5 rounded-full text-[10px] font-bold"
                                :class="activeTab === 'menipis' ? 'bg-white/20 text-white' : 'bg-amber-200/70 dark:bg-amber-900/60 text-amber-900 dark:text-amber-200'"
                            >{{ statsData.menipis }}</span>
                        </button>

                        <!-- Tab: Habis -->
                        <button
                            type="button"
                            @click="setTab('habis')"
                            class="h-9 px-3 rounded-lg text-xs font-semibold transition-all flex items-center justify-center gap-1.5 flex-auto sm:flex-none whitespace-nowrap cursor-pointer"
                            :class="activeTab === 'habis' 
                                ? 'bg-rose-600 text-white shadow-xs' 
                                : 'bg-rose-50 dark:bg-rose-950/30 text-rose-700 dark:text-rose-400 hover:bg-rose-100/70 border border-rose-200/50 dark:border-rose-900/40'"
                        >
                            <span class="w-2 h-2 rounded-full bg-rose-600" :class="activeTab === 'habis' ? 'bg-white' : ''"></span>
                            <span>Habis / Kosong</span>
                            <span 
                                class="px-1.5 py-0.5 rounded-full text-[10px] font-bold"
                                :class="activeTab === 'habis' ? 'bg-white/20 text-white' : 'bg-rose-200/70 dark:bg-rose-900/60 text-rose-900 dark:text-rose-200'"
                            >{{ statsData.habis }}</span>
                        </button>

                        <!-- Tab: Aman -->
                        <button
                            type="button"
                            @click="setTab('aman')"
                            class="h-9 px-3 rounded-lg text-xs font-semibold transition-all flex items-center justify-center gap-1.5 flex-auto sm:flex-none whitespace-nowrap cursor-pointer"
                            :class="activeTab === 'aman' 
                                ? 'bg-emerald-600 text-white shadow-xs' 
                                : 'bg-muted/70 text-muted-foreground hover:bg-muted'"
                        >
                            <span class="w-2 h-2 rounded-full bg-emerald-500" :class="activeTab === 'aman' ? 'bg-white' : ''"></span>
                            <span>Aman</span>
                            <span 
                                class="px-1.5 py-0.5 rounded-full text-[10px] font-bold"
                                :class="activeTab === 'aman' ? 'bg-white/20 text-white' : 'bg-background text-foreground border border-border/60'"
                            >{{ statsData.aman }}</span>
                        </button>
                    </div>

                    <!-- Tombol Cetak / Export Desktop -->
                    <button 
                        @click="printReport"
                        type="button"
                        class="hidden sm:inline-flex h-9 px-3.5 bg-background hover:bg-muted text-foreground border border-border text-xs font-semibold rounded-lg transition-all shadow-xs items-center justify-center gap-2 shrink-0 cursor-pointer"
                        title="Cetak format fisik / defekta"
                    >
                        <svg class="w-3.5 h-3.5 text-muted-foreground" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                        </svg>
                        <span>Cetak Defekta</span>
                    </button>
                </div>

                <!-- Baris 2: Search Input & Filter Dropdowns -->
                <div class="grid grid-cols-1 sm:grid-cols-12 gap-2 w-full">
                    <!-- Search Input -->
                    <div class="relative sm:col-span-6">
                        <svg class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-muted-foreground pointer-events-none" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                        <input 
                            type="text" 
                            v-model="search" 
                            @input="applyFilter(false)"
                            @keydown.enter="applyFilter(true)"
                            placeholder="Cari nama obat, kode, barcode..." 
                            class="w-full h-9 pl-9 pr-8 bg-muted/30 border border-border rounded-lg text-xs font-medium text-foreground placeholder-muted-foreground focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-emerald-500 transition-all"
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

                    <!-- Kategori Dropdown -->
                    <div class="sm:col-span-3">
                        <select 
                            v-model="selectedCategory" 
                            @change="applyFilter(true)"
                            class="w-full h-9 px-2.5 bg-muted/30 border border-border rounded-lg text-xs font-medium text-foreground focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-emerald-500 transition-all"
                        >
                            <option value="">Semua Kategori</option>
                            <option v-for="cat in categories" :key="cat.id" :value="cat.name">
                                {{ cat.name }}
                            </option>
                        </select>
                    </div>

                    <!-- Golongan Obat Dropdown -->
                    <div class="sm:col-span-3">
                        <select 
                            v-model="selectedClassification" 
                            @change="applyFilter(true)"
                            class="w-full h-9 px-2.5 bg-muted/30 border border-border rounded-lg text-xs font-medium text-foreground focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-emerald-500 transition-all"
                        >
                            <option value="">Semua Golongan</option>
                            <option value="Bebas">Obat Bebas</option>
                            <option value="Bebas Terbatas">Bebas Terbatas</option>
                            <option value="Keras">Obat Keras</option>
                            <option value="Psikotropika">Psikotropika</option>
                            <option value="Narkotika">Narkotika</option>
                            <option value="Herbal / Jamu">Herbal / Jamu</option>
                            <option value="Alkes">Alat Kesehatan</option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- SISI KANAN: 2 STAT CARDS (lg:col-span-4) -->
            <div class="lg:col-span-4 grid grid-cols-2 gap-2.5">
                <!-- Card 1: Perlu Restock (Menipis) -->
                <div class="bg-card border border-amber-200/60 dark:border-amber-900/40 bg-amber-50/20 dark:bg-amber-950/10 rounded-xl p-3 sm:p-3.5 shadow-2xs flex flex-col justify-between">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-semibold text-amber-700 dark:text-amber-400 uppercase tracking-wider">Perlu Restock</span>
                        <span class="w-2 h-2 rounded-full bg-amber-500 animate-pulse"></span>
                    </div>
                    <div class="mt-2">
                        <p class="text-2xl sm:text-3xl font-bold tracking-tight text-amber-600 dark:text-amber-400 tabular-nums">
                            {{ statsData.menipis }}
                        </p>
                        <p class="text-[11px] text-muted-foreground mt-0.5">Stok di bawah batas buffer</p>
                    </div>
                </div>

                <!-- Card 2: Stok Habis (Kosong) -->
                <div class="bg-card border border-rose-200/60 dark:border-rose-900/40 bg-rose-50/20 dark:bg-rose-950/10 rounded-xl p-3 sm:p-3.5 shadow-2xs flex flex-col justify-between">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-semibold text-rose-700 dark:text-rose-400 uppercase tracking-wider">Stok Kosong</span>
                        <span class="w-2 h-2 rounded-full bg-rose-500"></span>
                    </div>
                    <div class="mt-2">
                        <p class="text-2xl sm:text-3xl font-bold tracking-tight text-rose-600 dark:text-rose-400 tabular-nums">
                            {{ statsData.habis }}
                        </p>
                        <p class="text-[11px] text-muted-foreground mt-0.5">Segera pesan ke PBF</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- TABLE SECTION -->
        <div class="bg-card border border-border rounded-lg shadow-sm overflow-hidden print:border-none print:shadow-none">
            <div class="overflow-x-auto">
                <Table class="w-full min-w-[940px] xl:min-w-full">
                    <TableHeader>
                        <TableRow class="h-10 border-b border-border/60 hover:bg-transparent">
                            <TableHead class="py-2.5 px-3 text-center text-xs font-semibold text-muted-foreground uppercase tracking-wider w-12 min-w-12 whitespace-nowrap">No</TableHead>
                            <TableHead class="py-2.5 px-3 text-left text-xs font-semibold text-muted-foreground uppercase tracking-wider min-w-[220px] whitespace-nowrap">Nama Produk Obat & Batch</TableHead>
                            <TableHead class="py-2.5 px-3 text-center text-xs font-semibold text-muted-foreground uppercase tracking-wider w-36 min-w-[140px] whitespace-nowrap">Kategori & Golongan</TableHead>
                            <TableHead class="py-2.5 px-3 text-center text-xs font-semibold text-muted-foreground uppercase tracking-wider w-20 min-w-[75px] whitespace-nowrap">Satuan</TableHead>
                            <TableHead class="py-2.5 px-3 text-center text-xs font-semibold text-muted-foreground uppercase tracking-wider w-24 min-w-[85px] whitespace-nowrap">Stok Gudang</TableHead>
                            <TableHead class="py-2.5 px-3 text-center text-xs font-semibold text-muted-foreground uppercase tracking-wider w-24 min-w-[85px] whitespace-nowrap">Stok Kasir</TableHead>
                            <TableHead class="py-2.5 px-3 text-center text-xs font-semibold text-muted-foreground uppercase tracking-wider w-24 min-w-[85px] whitespace-nowrap">Total Stok</TableHead>
                            <TableHead class="py-2.5 px-3 text-center text-xs font-semibold text-muted-foreground uppercase tracking-wider w-20 min-w-[75px] whitespace-nowrap">Batas Min</TableHead>
                            <TableHead class="py-2.5 px-3 text-center text-xs font-semibold text-muted-foreground uppercase tracking-wider w-24 min-w-[85px] whitespace-nowrap">Status</TableHead>
                            <TableHead class="py-2.5 px-3 text-center text-xs font-semibold text-muted-foreground uppercase tracking-wider w-16 min-w-[60px] whitespace-nowrap print:hidden">Audit</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-if="!activeList.data || !activeList.data.length">
                            <TableCell colspan="10" class="py-12 px-3 text-center">
                                <div class="max-w-xs mx-auto text-center space-y-2">
                                    <svg class="w-10 h-10 mx-auto text-muted-foreground/60" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
                                    </svg>
                                    <p class="text-sm font-medium text-foreground">Tidak ada data obat ditemukan</p>
                                    <p class="text-xs text-muted-foreground">Coba ubah kata kunci pencarian atau reset filter status ketersediaan.</p>
                                    <button 
                                        type="button" 
                                        @click="resetAllFilters"
                                        class="text-xs text-primary font-semibold hover:underline inline-block pt-1 cursor-pointer"
                                    >
                                        Reset Semua Filter
                                    </button>
                                </div>
                            </TableCell>
                        </TableRow>

                        <template v-for="(med, index) in activeList.data" :key="med.id">
                            <TableRow 
                                class="h-10 border-b border-border/40 hover:bg-muted/30 transition-colors"
                                :class="{
                                    'bg-rose-50/20 dark:bg-rose-950/5': med.status === 'Habis',
                                    'bg-amber-50/20 dark:bg-amber-950/5': med.status === 'Menipis'
                                }"
                            >
                                <!-- No -->
                                <TableCell class="py-2.5 px-3 align-middle text-center text-muted-foreground text-xs font-medium tabular-nums whitespace-nowrap">
                                    {{ (activeList.current_page - 1) * activeList.per_page + index + 1 }}
                                </TableCell>

                                <!-- Nama Produk Obat & Batch -->
                                <TableCell class="py-2.5 px-3 align-middle min-w-[220px]">
                                    <div class="flex flex-col">
                                        <span class="font-medium text-sm text-foreground leading-tight">{{ med.nama_obat }}</span>
                                        <div class="flex items-center gap-2 mt-0.5 text-[11px] text-muted-foreground">
                                            <span v-if="med.active_batches" class="font-normal text-muted-foreground">
                                                Batch: <span class="font-mono text-foreground">{{ med.active_batches }}</span>
                                            </span>
                                            <span v-else-if="med.barcode || med.kode_obat" class="font-mono">
                                                {{ med.barcode || med.kode_obat }}
                                            </span>
                                            <span v-else class="text-muted-foreground/60">-</span>
                                        </div>
                                    </div>
                                </TableCell>

                                <!-- Kategori & Golongan -->
                                <TableCell class="py-2.5 px-3 align-middle text-center whitespace-nowrap">
                                    <div class="flex flex-col items-center justify-center gap-1">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[10.5px] font-medium bg-muted text-muted-foreground border border-border/60">
                                            {{ med.kategori || 'Obat Jadi' }}
                                        </span>
                                        <span v-if="med.classification" class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-medium bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 uppercase tracking-wider">
                                            {{ med.classification }}
                                        </span>
                                    </div>
                                </TableCell>

                                <!-- Satuan -->
                                <TableCell class="py-2.5 px-3 align-middle text-center text-foreground font-normal text-sm whitespace-nowrap">
                                    {{ med.satuan_stok }}
                                </TableCell>

                                <!-- Stok Gudang -->
                                <TableCell class="py-2.5 px-3 align-middle text-center tabular-nums whitespace-nowrap">
                                    <div class="flex flex-col items-center justify-center">
                                        <span class="text-sm font-normal text-foreground">{{ Number(med.stok_gudang).toLocaleString('id-ID') }}</span>
                                        <span v-if="formatDualStock(med.stok_gudang, med)" class="text-[10px] text-muted-foreground font-normal leading-tight mt-0.5 tracking-tight">
                                            ({{ formatDualStock(med.stok_gudang, med) }})
                                        </span>
                                    </div>
                                </TableCell>

                                <!-- Stok Kasir -->
                                <TableCell class="py-2.5 px-3 align-middle text-center tabular-nums whitespace-nowrap">
                                    <div class="flex flex-col items-center justify-center">
                                        <span class="text-sm font-normal text-foreground">{{ Number(med.stok_kasir).toLocaleString('id-ID') }}</span>
                                        <span v-if="formatDualStock(med.stok_kasir, med)" class="text-[10px] text-muted-foreground font-normal leading-tight mt-0.5 tracking-tight">
                                            ({{ formatDualStock(med.stok_kasir, med) }})
                                        </span>
                                    </div>
                                </TableCell>

                                <!-- Total Stok -->
                                <TableCell class="py-2.5 px-3 align-middle text-center tabular-nums whitespace-nowrap">
                                    <div class="flex flex-col items-center justify-center">
                                        <span 
                                            class="text-sm font-medium"
                                            :class="{
                                                'text-rose-600 dark:text-rose-400 font-bold': med.status === 'Habis',
                                                'text-amber-600 dark:text-amber-400 font-semibold': med.status === 'Menipis',
                                                'text-foreground': med.status === 'Aman'
                                            }"
                                        >
                                            {{ Number(med.total_stok).toLocaleString('id-ID') }}
                                        </span>
                                        <span v-if="formatDualStock(med.total_stok, med)" class="text-[10px] text-muted-foreground font-normal leading-tight mt-0.5 tracking-tight">
                                            ({{ formatDualStock(med.total_stok, med) }})
                                        </span>
                                    </div>
                                </TableCell>

                                <!-- Batas Buffer Min -->
                                <TableCell class="py-2.5 px-3 align-middle text-center text-muted-foreground tabular-nums text-sm whitespace-nowrap">
                                    {{ Number(med.threshold_min).toLocaleString('id-ID') }}
                                </TableCell>

                                <!-- Status Badge -->
                                <TableCell class="py-2.5 px-3 align-middle text-center whitespace-nowrap">
                                    <!-- Aman -->
                                    <span 
                                        v-if="med.status === 'Aman'"
                                        class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200/60 dark:border-emerald-800/40"
                                    >
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                        Aman
                                    </span>

                                    <!-- Menipis -->
                                    <span 
                                        v-else-if="med.status === 'Menipis'"
                                        class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 border border-amber-200/60 dark:border-amber-800/40"
                                    >
                                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse"></span>
                                        Menipis
                                    </span>

                                    <!-- Habis -->
                                    <span 
                                        v-else
                                        class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300 border border-rose-200/60 dark:border-rose-800/40"
                                    >
                                        <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
                                        Habis
                                    </span>
                                </TableCell>

                                <!-- Audit Trail Link (Kartu Stok) -->
                                <TableCell class="py-2.5 px-3 align-middle text-center whitespace-nowrap print:hidden">
                                    <Link 
                                        :href="route('control.admin.reports.stock-card', { medicine_id: med.id })"
                                        class="inline-flex items-center justify-center p-1.5 text-muted-foreground hover:text-primary hover:bg-muted rounded-md transition-colors"
                                        title="Buka Kartu Stok / Riwayat Audit"
                                    >
                                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />
                                        </svg>
                                    </Link>
                                </TableCell>
                            </TableRow>
                        </template>
                    </TableBody>
                </Table>
            </div>

            <!-- PAGINATION (SCREEN ONLY) -->
            <div v-if="activeList.data && activeList.data.length > 0" class="px-4 sm:px-6 py-3.5 bg-muted/20 border-t border-border flex flex-col sm:flex-row items-center justify-between gap-3 print:hidden">
                <span class="text-xs font-medium text-muted-foreground text-center sm:text-left">
                    Menampilkan {{ (activeList.current_page - 1) * activeList.per_page + 1 }} - 
                    {{ Math.min(activeList.current_page * activeList.per_page, activeList.total) }} dari {{ activeList.total }} obat
                </span>
                
                <div class="flex items-center gap-1 overflow-x-auto max-w-full">
                    <template v-for="(link, i) in activeList.links" :key="i">
                        <Link 
                            v-if="link.url"
                            :href="link.url"
                            :only="['medicines', 'filters']"
                            preserve-state
                            preserve-scroll
                            v-html="link.label"
                            :class="[
                                'px-3 py-1 text-xs font-medium rounded-md transition-colors',
                                link.active ? 'bg-primary text-primary-foreground shadow-xs font-semibold' : 'text-muted-foreground hover:bg-muted',
                            ]"
                        />
                        <span 
                            v-else
                            v-html="link.label"
                            class="px-2 py-1 text-xs text-muted-foreground/50 cursor-not-allowed"
                        />
                    </template>
                </div>
            </div>
        </div>
    </div>
</template>

<style>
@media print {
    @page {
        size: landscape;
        margin: 1cm;
    }

    html, body {
        background: #fff !important;
        color: #000 !important;
        margin: 0 !important;
        padding: 0 !important;
        overflow: visible !important;
    }

    .overflow-x-auto,
    .overflow-y-auto,
    .overflow-auto,
    .custom-scrollbar {
        overflow: visible !important;
        max-height: none !important;
        height: auto !important;
    }

    table {
        width: 100% !important;
        table-layout: fixed !important;
        border-collapse: collapse !important;
    }

    table th, table td {
        border: 1px solid #334155 !important;
        color: #000 !important;
        background: transparent !important;
        padding: 5px 6px !important;
        font-size: 11px !important;
        white-space: normal !important;
        word-break: break-word !important;
    }

    table th {
        background-color: #f1f5f9 !important;
        font-weight: 700 !important;
    }
}
</style>

