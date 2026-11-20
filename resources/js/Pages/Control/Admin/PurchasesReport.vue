<script setup>
import { ref, computed, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import ControlLayout from '@/Layouts/ControlLayout.vue';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { useSmartSync } from '@/Composables/useSmartSync';

defineOptions({ layout: ControlLayout });

const props = defineProps({
    purchases: Object,
    filters: Object,
    summary: Object,
    suppliers: Array
});

// Auto-sync focus-only
useSmartSync({
    only: ['purchases', 'summary'],
    interval: 0,
    throttle: 4000
});

const isFiltering = ref(false);
const startDate = ref(props.filters?.start_date || '');
const endDate = ref(props.filters?.end_date || '');
const supplierId = ref(props.filters?.supplier_id || '');
const search = ref(props.filters?.search || '');
const viewMode = ref(props.filters?.view_mode || 'faktur'); // 'faktur' | 'items'

let searchTimeout = null;

// Keep inputs in sync if props change
watch(() => props.filters, (newFilters) => {
    if (newFilters?.start_date !== undefined) startDate.value = newFilters.start_date || '';
    if (newFilters?.end_date !== undefined) endDate.value = newFilters.end_date || '';
    if (newFilters?.supplier_id !== undefined) supplierId.value = newFilters.supplier_id || '';
    if (newFilters?.search !== undefined) search.value = newFilters.search || '';
    if (newFilters?.view_mode !== undefined) viewMode.value = newFilters.view_mode || 'faktur';
}, { deep: true });

const applyFilters = (customViewMode = null) => {
    isFiltering.value = true;
    router.get(route(route().current()), {
        start_date: startDate.value,
        end_date: endDate.value,
        supplier_id: supplierId.value,
        search: search.value,
        view_mode: customViewMode || viewMode.value,
        page: 1,
    }, {
        only: ['purchases', 'summary', 'filters'],
        preserveState: true,
        preserveScroll: true,
        replace: true,
        onFinish: () => {
            isFiltering.value = false;
        },
    });
};

const setViewMode = (mode) => {
    if (viewMode.value === mode) return;
    viewMode.value = mode;
    applyFilters(mode);
};

const onSearchInput = () => {
    clearTimeout(searchTimeout);
    searchTimeout = setTimeout(() => {
        applyFilters();
    }, 350);
};

const clearSearch = () => {
    search.value = '';
    applyFilters();
};

watch([startDate, endDate, supplierId], () => {
    applyFilters();
});

const activePurchases = computed(() => props.purchases || { data: [], links: [] });
const activeSummary = computed(() => props.summary || {
    total_faktur: 0,
    total_items: 0,
    total_bruto: 0,
    total_diskon: 0,
    total_dpp: 0,
    total_ppn: 0,
    total_netto: 0
});

const exportToExcel = () => {
    const url = new URL(route('control.admin.reports.purchases.export'));
    if (startDate.value) url.searchParams.append('start_date', startDate.value);
    if (endDate.value) url.searchParams.append('end_date', endDate.value);
    if (supplierId.value) url.searchParams.append('supplier_id', supplierId.value);
    window.open(url.toString(), '_blank');
};

const exportToPdf = () => {
    const url = new URL(route('control.admin.reports.purchases.export-pdf'));
    if (startDate.value) url.searchParams.append('start_date', startDate.value);
    if (endDate.value) url.searchParams.append('end_date', endDate.value);
    if (supplierId.value) url.searchParams.append('supplier_id', supplierId.value);
    window.open(url.toString(), '_blank');
};

const formatCurrency = (amount) => {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
        maximumFractionDigits: 0
    }).format(amount || 0);
};

const formatDate = (dateStr) => {
    if (!dateStr) return '-';
    const d = new Date(dateStr);
    return d.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' });
};

// Modal Detail Item Faktur (Lazy Cached)
const isModalOpen = ref(false);
const isLoadingModal = ref(false);
const selectedFaktur = ref(null);
const modalItems = ref([]);
const itemsCache = ref({});

const openFakturDetail = async (faktur) => {
    selectedFaktur.value = faktur;
    isModalOpen.value = true;
    modalItems.value = [];

    if (itemsCache.value[faktur.faktur_no]) {
        modalItems.value = itemsCache.value[faktur.faktur_no];
        return;
    }

    isLoadingModal.value = true;
    try {
        const response = await fetch(route('control.admin.reports.purchases.faktur-items', { faktur_no: faktur.faktur_no }));
        const data = await response.json();
        itemsCache.value[faktur.faktur_no] = data;
        modalItems.value = data;
    } catch (error) {
        console.error('Gagal mengambil data item faktur:', error);
    } finally {
        isLoadingModal.value = false;
    }
};

const closeModal = () => {
    isModalOpen.value = false;
    selectedFaktur.value = null;
    modalItems.value = [];
};
</script>

<template>
<Head title="Laporan Pembelian Obat" />

<div class="space-y-6">
    <!-- LAYER 1: COCKPIT FILTER & EXPORT ACTION BAR (2-BARIS TERSTRUKTUR & PRESISI) -->
    <div class="bg-card rounded-xl border border-border p-4 shadow-sm space-y-3.5">
        <!-- BARIS 1: MODE SWITCHER & TOMBOL EKSPOR RESMI -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <!-- Sisi Kiri: Switcher Sudut Pandang Laporan -->
            <div class="inline-flex rounded-lg border border-border p-1 bg-muted/40 w-fit">
                <button
                    type="button"
                    @click="setViewMode('faktur')"
                    :class="[
                        'px-3.5 py-1.5 text-xs font-semibold rounded-md transition-all cursor-pointer',
                        viewMode === 'faktur' 
                            ? 'bg-card text-foreground shadow-xs' 
                            : 'text-muted-foreground hover:text-foreground'
                    ]"
                >
                    Rekap per Faktur
                </button>
                <button
                    type="button"
                    @click="setViewMode('items')"
                    :class="[
                        'px-3.5 py-1.5 text-xs font-semibold rounded-md transition-all cursor-pointer',
                        viewMode === 'items' 
                            ? 'bg-card text-foreground shadow-xs' 
                            : 'text-muted-foreground hover:text-foreground'
                    ]"
                >
                    Rincian per Obat
                </button>
            </div>

            <!-- Sisi Kanan: Tombol Ekspor PDF & Excel -->
            <div class="flex items-center gap-2.5 self-end sm:self-center">
                <!-- Tombol PDF Resmi -->
                <button 
                    @click="exportToPdf" 
                    type="button"
                    class="inline-flex items-center gap-2 px-3.5 py-2 bg-rose-600 hover:bg-rose-700 active:scale-[0.98] text-white text-xs font-semibold rounded-lg transition-all shadow-xs cursor-pointer whitespace-nowrap"
                    title="Ekspor Laporan PDF Resmi"
                >
                    <!-- Official Adobe PDF Icon -->
                    <svg class="w-4 h-4 shrink-0 text-white" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M7.5 2h9l5.5 5.5v12.5a2 2 0 0 1-2 2h-12.5a2 2 0 0 1-2-2v-16a2 2 0 0 1 2-2zm8 1.5v4.5h4.5l-4.5-4.5zm-8.5 7.5v6.5h1.5v-2.25h1.25a2.125 2.125 0 0 0 0-4.25h-2.75zm1.5 1.5h1.25a.625.625 0 0 1 0 1.25h-1.25v-1.25zm4.5-1.5v6.5h2.25a2.5 2.5 0 0 0 2.5-2.5v-1.5a2.5 2.5 0 0 0-2.5-2.5h-2.25zm1.5 1.5h.75a1 1 0 0 1 1 1v1.5a1 1 0 0 1-1 1h-.75v-3.5zm5.5-1.5v6.5h1.5v-2.5h2v-1.5h-2v-1h2.25v-1.5h-3.75z"/>
                    </svg>
                    <span>Export PDF</span>
                </button>

                <!-- Tombol Excel Resmi (Sharp Solid Icon) -->
                <button 
                    @click="exportToExcel" 
                    type="button"
                    class="inline-flex items-center gap-2 px-3.5 py-2 bg-emerald-600 hover:bg-emerald-700 active:scale-[0.98] text-white text-xs font-semibold rounded-lg transition-all shadow-xs cursor-pointer whitespace-nowrap"
                    title="Ekspor Laporan Excel (.xlsx)"
                >
                    <!-- Official Microsoft Excel Workbook Icon (Crisp & Solid) -->
                    <svg class="w-4 h-4 shrink-0 text-white" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M14.5 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7.5L14.5 2zM14 8V3.5L18.5 8H14zM8.5 17.5l1.9-3-1.8-2.9h1.7l1 1.8 1-1.8h1.6l-1.8 2.9 1.9 3h-1.7l-1.1-2-1.1 2H8.5z"/>
                    </svg>
                    <span>Export Excel</span>
                </button>
            </div>
        </div>

        <!-- BARIS 2: FILTER PARAMETER & SEARCH TERPADU (RESPONSIVE GRID) -->
        <div class="pt-3 border-t border-border/60 grid grid-cols-1 md:grid-cols-12 gap-3 items-center">
            <!-- Filter Rentang Waktu (md:col-span-5 lg:col-span-4) -->
            <div class="md:col-span-5 lg:col-span-4 flex items-center gap-2">
                <span class="text-xs font-semibold text-muted-foreground uppercase tracking-wider shrink-0 flex items-center gap-1.5">
                    <svg class="w-4 h-4 text-muted-foreground shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                    </svg>
                    Rentang:
                </span>
                <div class="flex items-center gap-1.5 w-full">
                    <input 
                        type="date" 
                        v-model="startDate" 
                        class="w-full h-9.5 px-2.5 rounded-lg border border-input bg-background text-xs font-medium text-foreground focus:outline-none focus:ring-1 focus:ring-emerald-500 transition-colors cursor-pointer" 
                        title="Dari Tanggal"
                    />
                    <span class="text-xs text-muted-foreground font-semibold">-</span>
                    <input 
                        type="date" 
                        v-model="endDate" 
                        class="w-full h-9.5 px-2.5 rounded-lg border border-input bg-background text-xs font-medium text-foreground focus:outline-none focus:ring-1 focus:ring-emerald-500 transition-colors cursor-pointer" 
                        title="Sampai Tanggal"
                    />
                </div>
            </div>

            <!-- Filter Dropdown Supplier / PBF (md:col-span-3 lg:col-span-3) -->
            <div class="md:col-span-3 lg:col-span-3 relative w-full">
                <select 
                    v-model="supplierId"
                    class="w-full h-9.5 pl-3 pr-8 appearance-none rounded-lg border border-input bg-background text-xs sm:text-sm font-medium text-foreground focus:outline-none focus:ring-1 focus:ring-emerald-500 transition-colors cursor-pointer truncate"
                >
                    <option value="">Semua Supplier / PBF</option>
                    <option v-for="sup in suppliers" :key="sup.id" :value="sup.id">
                        {{ sup.nama_pbf }}
                    </option>
                </select>
                <!-- Custom SVG Chevron Panah (Anti-Cut & Sharp) -->
                <div class="pointer-events-none absolute right-2.5 top-1/2 -translate-y-1/2 text-muted-foreground">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                    </svg>
                </div>
            </div>

            <!-- Integrated Search Bar (md:col-span-4 lg:col-span-5) -->
            <div class="md:col-span-4 lg:col-span-5 relative w-full flex items-center">
                <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-muted-foreground pointer-events-none" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                </svg>
                <input 
                    type="text" 
                    v-model="search"
                    @input="onSearchInput"
                    placeholder="Cari no faktur, nama PBF, nama obat, batch..."
                    class="h-9.5 pl-9 pr-8 w-full rounded-lg border border-input bg-background text-xs sm:text-sm text-foreground placeholder:text-muted-foreground focus:outline-none focus:ring-1 focus:ring-emerald-500 transition-colors"
                />
                <button 
                    v-if="search" 
                    type="button" 
                    @click="clearSearch" 
                    class="absolute right-2.5 top-1/2 -translate-y-1/2 p-0.5 text-muted-foreground hover:text-foreground rounded-full hover:bg-muted transition-colors cursor-pointer"
                    title="Hapus pencarian"
                >
                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
                <svg v-if="isFiltering" class="animate-spin h-4 w-4 text-emerald-600 shrink-0 ml-2" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                </svg>
            </div>
        </div>
    </div>

    <!-- LAYER 2: 4 KARTU STAT KPI EKSEKUTIF -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <!-- Card 1: Total Bayar (Kas Keluar Riil ke PBF) -->
        <div class="bg-card p-5 rounded-xl border border-emerald-200/70 dark:border-emerald-800/40 bg-emerald-50/20 dark:bg-emerald-950/10 shadow-sm flex flex-col justify-center">
            <p class="text-xs font-semibold text-emerald-700 dark:text-emerald-400 uppercase tracking-wider mb-2">Total Bayar (Netto)</p>
            <p class="text-2xl sm:text-3xl font-bold tracking-tight text-emerald-600 dark:text-emerald-400">{{ formatCurrency(activeSummary.total_netto) }}</p>
            <p class="text-[11px] text-muted-foreground mt-1">
                DPP: <span class="font-medium text-foreground">{{ formatCurrency(activeSummary.total_dpp) }}</span>
            </p>
        </div>

        <!-- Card 2: Total Faktur Masuk -->
        <div class="bg-card p-5 rounded-xl border border-border shadow-sm flex flex-col justify-center">
            <p class="text-xs font-semibold text-muted-foreground uppercase tracking-wider mb-2">Total Faktur Masuk</p>
            <p class="text-2xl sm:text-3xl font-bold tracking-tight text-foreground">{{ activeSummary.total_faktur }} <span class="text-sm font-medium text-muted-foreground">Faktur</span></p>
            <p class="text-[11px] text-muted-foreground mt-1">
                Mencakup <span class="font-medium text-foreground">{{ activeSummary.total_items }}</span> item/batch obat
            </p>
        </div>

        <!-- Card 3: Total PPN Masukan (11%) -->
        <div class="bg-card p-5 rounded-xl border border-border shadow-sm flex flex-col justify-center">
            <p class="text-xs font-semibold text-muted-foreground uppercase tracking-wider mb-2">Total PPN Masukan (11%)</p>
            <p class="text-2xl sm:text-3xl font-bold tracking-tight text-foreground">{{ formatCurrency(activeSummary.total_ppn) }}</p>
            <p class="text-[11px] text-muted-foreground mt-1">
                Pajak Masukan dari Distributor
            </p>
        </div>

        <!-- Card 4: Total Diskon PBF -->
        <div class="bg-card p-5 rounded-xl border border-border shadow-sm flex flex-col justify-center">
            <p class="text-xs font-semibold text-muted-foreground uppercase tracking-wider mb-2">Total Diskon PBF</p>
            <p class="text-2xl sm:text-3xl font-bold tracking-tight text-foreground">{{ formatCurrency(activeSummary.total_diskon) }}</p>
            <p class="text-[11px] text-muted-foreground mt-1">
                Total Beli: <span class="font-medium text-foreground">{{ formatCurrency(activeSummary.total_bruto) }}</span>
            </p>
        </div>
    </div>

    <!-- LAYER 3: DATA TABLE SECTION -->
    <div class="bg-card rounded-xl border border-border shadow-sm overflow-hidden flex flex-col">
        <!-- Subheader Status Data -->
        <div class="px-5 py-3 border-b border-border bg-muted/20 flex items-center justify-between text-xs font-medium text-muted-foreground">
            <span>
                Menampilkan <span class="text-foreground font-semibold">{{ activePurchases.data.length }}</span> data pada halaman ini
            </span>
            <span v-if="activePurchases.total">
                Total Keseluruhan: <span class="text-foreground font-semibold">{{ activePurchases.total }}</span> data
            </span>
        </div>

        <!-- TABEL MODE 1: REKAP PER FAKTUR -->
        <div v-if="viewMode === 'faktur'" class="relative w-full overflow-x-auto">
            <Table class="w-full text-left border-collapse">
                <TableHeader class="bg-muted/50 border-b border-border">
                    <TableRow class="hover:bg-transparent">
                        <TableHead class="w-[4%] min-w-[40px] py-2.5 px-2 text-center text-xs font-semibold text-muted-foreground uppercase tracking-wider whitespace-nowrap">No</TableHead>
                        <TableHead class="w-[14%] min-w-[120px] py-2.5 px-3 text-left text-xs font-semibold text-muted-foreground uppercase tracking-wider whitespace-nowrap">No. Faktur</TableHead>
                        <TableHead class="w-[10%] min-w-[90px] py-2.5 px-3 text-left text-xs font-semibold text-muted-foreground uppercase tracking-wider whitespace-nowrap">Tgl Faktur</TableHead>
                        <TableHead class="w-[20%] min-w-[160px] py-2.5 px-3 text-left text-xs font-semibold text-muted-foreground uppercase tracking-wider whitespace-nowrap">Distributor / PBF</TableHead>
                        <TableHead class="w-[8%] min-w-[70px] py-2.5 px-2 text-center text-xs font-semibold text-muted-foreground uppercase tracking-wider whitespace-nowrap">Jml Item</TableHead>
                        <TableHead class="w-[11%] min-w-[95px] py-2.5 px-3 text-right text-xs font-semibold text-muted-foreground uppercase tracking-wider whitespace-nowrap">Total Beli</TableHead>
                        <TableHead class="w-[10%] min-w-[90px] py-2.5 px-3 text-right text-xs font-semibold text-muted-foreground uppercase tracking-wider whitespace-nowrap">Diskon PBF</TableHead>
                        <TableHead class="w-[10%] min-w-[90px] py-2.5 px-3 text-right text-xs font-semibold text-muted-foreground uppercase tracking-wider whitespace-nowrap">PPN (11%)</TableHead>
                        <TableHead class="w-[13%] min-w-[110px] py-2.5 px-3 text-right text-xs font-semibold text-muted-foreground uppercase tracking-wider whitespace-nowrap">Total Bayar</TableHead>
                        <TableHead class="w-[8%] min-w-[70px] py-2.5 px-3 text-center text-xs font-semibold text-muted-foreground uppercase tracking-wider whitespace-nowrap">Aksi</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-if="!activePurchases.data.length">
                        <TableCell colspan="10" class="py-8 px-3 text-center">
                            <p class="text-muted-foreground text-xs font-medium">Tidak ada data faktur pembelian pada periode ini.</p>
                        </TableCell>
                    </TableRow>
                    <template v-for="(row, index) in activePurchases.data" :key="row.faktur_no">
                        <TableRow class="h-10 border-b border-border/40 hover:bg-muted/30 transition-colors">
                            <TableCell class="py-2.5 px-2 align-middle text-center text-muted-foreground text-xs font-medium tabular-nums whitespace-nowrap">
                                {{ (activePurchases.current_page - 1) * activePurchases.per_page + index + 1 }}
                            </TableCell>
                            <TableCell class="py-2.5 px-3 align-middle">
                                <div class="flex items-center gap-1.5">
                                    <span class="font-normal text-sm text-foreground leading-tight">{{ row.faktur_no }}</span>
                                    <span v-if="row.foto_faktur_path" class="inline-flex items-center p-0.5 rounded text-[10px] text-muted-foreground hover:text-foreground" title="Lampiran Foto Faktur Tersedia">
                                        <svg class="w-3.5 h-3.5 text-blue-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13" />
                                        </svg>
                                    </span>
                                </div>
                            </TableCell>
                            <TableCell class="py-2.5 px-3 align-middle text-sm text-foreground whitespace-nowrap">
                                {{ formatDate(row.tanggal_faktur) }}
                            </TableCell>
                            <TableCell class="py-2.5 px-3 align-middle text-sm text-foreground font-normal">
                                {{ row.nama_pbf }}
                            </TableCell>
                            <TableCell class="py-2.5 px-2 align-middle text-center text-sm font-normal text-primary tabular-nums whitespace-nowrap">
                                {{ row.total_items }}
                            </TableCell>
                            <TableCell class="py-2.5 px-3 align-middle text-right text-foreground font-normal tabular-nums text-sm whitespace-nowrap">
                                {{ formatCurrency(row.total_bruto) }}
                            </TableCell>
                            <TableCell class="py-2.5 px-3 align-middle text-right font-normal tabular-nums text-sm whitespace-nowrap">
                                <span v-if="row.total_diskon > 0" class="text-rose-600 dark:text-rose-400">
                                    -{{ formatCurrency(row.total_diskon) }}
                                </span>
                                <span v-else class="text-muted-foreground">-</span>
                            </TableCell>
                            <TableCell class="py-2.5 px-3 align-middle text-right text-foreground font-normal tabular-nums text-sm whitespace-nowrap">
                                {{ formatCurrency(row.total_ppn) }}
                            </TableCell>
                            <TableCell class="py-2.5 px-3 align-middle text-right font-normal text-foreground tabular-nums text-sm whitespace-nowrap">
                                {{ formatCurrency(row.grand_total_netto) }}
                            </TableCell>
                            <TableCell class="py-2.5 px-3 align-middle text-center whitespace-nowrap">
                                <button 
                                    @click="openFakturDetail(row)"
                                    class="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-normal rounded-md bg-muted hover:bg-muted/80 text-foreground transition-colors cursor-pointer border border-border"
                                    title="Lihat rincian item dalam faktur ini"
                                >
                                    <svg class="w-3.5 h-3.5 text-muted-foreground" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                    </svg>
                                    <span>Item</span>
                                </button>
                            </TableCell>
                        </TableRow>
                    </template>
                </TableBody>
            </Table>
        </div>

        <!-- TABEL MODE 2: RINCIAN PER OBAT -->
        <div v-else class="relative w-full overflow-x-auto">
            <Table class="w-full text-left border-collapse">
                <TableHeader class="bg-muted/50 border-b border-border">
                    <TableRow class="hover:bg-transparent">
                        <TableHead class="w-[4%] min-w-[40px] py-2.5 px-2 text-center text-xs font-semibold text-muted-foreground uppercase tracking-wider whitespace-nowrap">No</TableHead>
                        <TableHead class="w-[20%] min-w-[160px] py-2.5 px-3 text-left text-xs font-semibold text-muted-foreground uppercase tracking-wider whitespace-nowrap">Nama Obat & Kategori</TableHead>
                        <TableHead class="w-[12%] min-w-[100px] py-2.5 px-3 text-left text-xs font-semibold text-muted-foreground uppercase tracking-wider whitespace-nowrap">Batch & Exp</TableHead>
                        <TableHead class="w-[16%] min-w-[140px] py-2.5 px-3 text-left text-xs font-semibold text-muted-foreground uppercase tracking-wider whitespace-nowrap">No. Faktur & PBF</TableHead>
                        <TableHead class="w-[8%] min-w-[70px] py-2.5 px-2 text-center text-xs font-semibold text-muted-foreground uppercase tracking-wider whitespace-nowrap">Qty</TableHead>
                        <TableHead class="w-[11%] min-w-[95px] py-2.5 px-3 text-right text-xs font-semibold text-muted-foreground uppercase tracking-wider whitespace-nowrap">Harga Beli</TableHead>
                        <TableHead class="w-[7%] min-w-[65px] py-2.5 px-2 text-right text-xs font-semibold text-muted-foreground uppercase tracking-wider whitespace-nowrap">Diskon</TableHead>
                        <TableHead class="w-[11%] min-w-[95px] py-2.5 px-3 text-right text-xs font-semibold text-muted-foreground uppercase tracking-wider whitespace-nowrap">Subtotal DPP</TableHead>
                        <TableHead class="w-[11%] min-w-[95px] py-2.5 px-3 text-right text-xs font-semibold text-muted-foreground uppercase tracking-wider whitespace-nowrap">Total Bayar</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-if="!activePurchases.data.length">
                        <TableCell colspan="9" class="py-8 px-3 text-center">
                            <p class="text-muted-foreground text-xs font-medium">Tidak ada data item obat yang dibeli pada periode ini.</p>
                        </TableCell>
                    </TableRow>
                    <template v-for="(item, index) in activePurchases.data" :key="item.id">
                        <TableRow class="h-10 border-b border-border/40 hover:bg-muted/30 transition-colors">
                            <TableCell class="py-2.5 px-2 align-middle text-center text-muted-foreground text-xs font-medium tabular-nums whitespace-nowrap">
                                {{ (activePurchases.current_page - 1) * activePurchases.per_page + index + 1 }}
                            </TableCell>
                            <TableCell class="py-2.5 px-3 align-middle">
                                <div class="flex flex-col">
                                    <span class="font-normal text-sm text-foreground leading-tight">{{ item.medicine?.nama_obat || '-' }}</span>
                                    <span class="text-xs text-muted-foreground mt-0.5">{{ item.medicine?.kategori || 'Obat' }}</span>
                                </div>
                            </TableCell>
                            <TableCell class="py-2.5 px-3 align-middle">
                                <div class="flex flex-col text-xs">
                                    <span class="font-normal text-foreground">{{ item.batch_no }}</span>
                                    <span class="text-muted-foreground text-[11px]">{{ formatDate(item.expired_date) }}</span>
                                </div>
                            </TableCell>
                            <TableCell class="py-2.5 px-3 align-middle">
                                <div class="flex flex-col text-xs">
                                    <span class="font-normal text-foreground">{{ item.faktur_no }}</span>
                                    <span class="text-muted-foreground truncate max-w-[150px]">{{ item.supplier?.nama_pbf || '-' }}</span>
                                </div>
                            </TableCell>
                            <TableCell class="py-2.5 px-2 align-middle text-center text-sm font-normal text-foreground whitespace-nowrap">
                                {{ item.qty_masuk }} <span class="text-xs font-normal text-muted-foreground">{{ item.satuan_input }}</span>
                            </TableCell>
                            <TableCell class="py-2.5 px-3 align-middle text-right text-foreground font-normal tabular-nums text-sm whitespace-nowrap">
                                {{ formatCurrency(item.harga_beli_satuan) }}
                            </TableCell>
                            <TableCell class="py-2.5 px-2 align-middle text-right font-normal tabular-nums text-sm whitespace-nowrap">
                                <span v-if="item.diskon_persen > 0" class="text-rose-600 dark:text-rose-400">
                                    {{ item.diskon_persen }}%
                                </span>
                                <span v-else class="text-muted-foreground">0%</span>
                            </TableCell>
                            <TableCell class="py-2.5 px-3 align-middle text-right text-foreground font-normal tabular-nums text-sm whitespace-nowrap">
                                {{ formatCurrency(item.jumlah_harga) }}
                            </TableCell>
                            <TableCell class="py-2.5 px-3 align-middle text-right font-normal text-foreground tabular-nums text-sm whitespace-nowrap">
                                {{ formatCurrency(Number(item.jumlah_harga) * (1 + ((item.ppn_persen || 0) / 100))) }}
                            </TableCell>
                        </TableRow>
                    </template>
                </TableBody>
            </Table>
        </div>

        <!-- PAGINATION SECTION -->
        <div v-if="activePurchases.data && activePurchases.data.length > 0" class="px-6 py-4 bg-muted/20 border-t border-border flex flex-col sm:flex-row items-center justify-between gap-3">
            <span class="text-xs font-medium text-muted-foreground">
                Halaman {{ activePurchases.current_page }} dari {{ activePurchases.last_page }} (Total {{ activePurchases.total }} data)
            </span>
            
            <div class="flex items-center gap-1 flex-wrap">
                <template v-for="(link, i) in activePurchases.links" :key="i">
                    <Link 
                        v-if="link.url"
                        :href="link.url"
                        :only="['purchases', 'filters']"
                        v-html="link.label"
                        :class="[
                            'h-8 px-3 text-xs font-medium rounded-md flex items-center justify-center transition-colors',
                            link.active 
                                ? 'bg-primary text-primary-foreground font-semibold shadow-xs' 
                                : 'text-foreground hover:bg-muted border border-border/40'
                        ]"
                        preserve-scroll
                        preserve-state
                    />
                    <span 
                        v-else 
                        v-html="link.label" 
                        class="h-8 px-3 text-xs font-medium text-muted-foreground/40 rounded-md flex items-center justify-center cursor-not-allowed border border-transparent"
                    />
                </template>
            </div>
        </div>
    </div>
</div>

<!-- MODAL POPUP: RINCIAN ITEM FAKTUR -->
<Teleport to="body">
    <div 
        v-if="isModalOpen" 
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4 backdrop-blur-xs transition-opacity duration-150 animate-in fade-in"
        @click.self="closeModal"
    >
        <div class="relative w-full max-w-4xl bg-card rounded-xl border border-border shadow-2xl overflow-hidden flex flex-col max-h-[85vh]">
            <!-- Modal Header -->
            <div class="px-6 py-4 border-b border-border flex items-center justify-between bg-muted/30">
                <div>
                    <h3 class="text-base font-bold text-foreground flex items-center gap-2">
                        <span>Rincian Item Faktur:</span>
                        <span class="font-semibold text-primary">{{ selectedFaktur?.faktur_no }}</span>
                    </h3>
                    <p class="text-xs text-muted-foreground mt-0.5">
                        Distributor: <span class="font-semibold text-foreground">{{ selectedFaktur?.nama_pbf }}</span> &bull; 
                        Tanggal: <span class="font-semibold text-foreground">{{ formatDate(selectedFaktur?.tanggal_faktur) }}</span> &bull; 
                        PPN: <span class="font-semibold text-foreground">{{ selectedFaktur?.ppn_persen || 0 }}%</span>
                    </p>
                </div>
                <button 
                    @click="closeModal"
                    class="h-8 w-8 rounded-lg flex items-center justify-center text-muted-foreground hover:text-foreground hover:bg-muted transition-colors cursor-pointer"
                >
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <!-- Modal Body -->
            <div class="p-6 overflow-y-auto flex-1">
                <div v-if="isLoadingModal" class="py-12 flex flex-col items-center justify-center gap-3">
                    <svg class="animate-spin h-8 w-8 text-primary" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                    </svg>
                    <p class="text-xs font-medium text-muted-foreground">Memuat daftar item faktur...</p>
                </div>

                <div v-else class="overflow-x-auto rounded-lg border border-border">
                    <Table class="w-full text-left border-collapse">
                        <TableHeader class="bg-muted/50 border-b border-border">
                            <TableRow class="hover:bg-transparent">
                                <TableHead class="w-[5%] py-2 px-2 text-center text-xs font-semibold text-muted-foreground uppercase">No</TableHead>
                                <TableHead class="w-[30%] py-2 px-3 text-left text-xs font-semibold text-muted-foreground uppercase">Nama Obat</TableHead>
                                <TableHead class="w-[15%] py-2 px-3 text-left text-xs font-semibold text-muted-foreground uppercase">Batch & Exp</TableHead>
                                <TableHead class="w-[12%] py-2 px-2 text-center text-xs font-semibold text-muted-foreground uppercase">Qty</TableHead>
                                <TableHead class="w-[13%] py-2 px-3 text-right text-xs font-semibold text-muted-foreground uppercase">Harga Beli</TableHead>
                                <TableHead class="w-[10%] py-2 px-2 text-right text-xs font-semibold text-muted-foreground uppercase">Diskon</TableHead>
                                <TableHead class="w-[15%] py-2 px-3 text-right text-xs font-semibold text-muted-foreground uppercase">Subtotal DPP</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow v-if="!modalItems.length">
                                <TableCell colspan="7" class="py-6 text-center text-xs text-muted-foreground">
                                    Tidak ada item yang ditemukan untuk faktur ini.
                                </TableCell>
                            </TableRow>
                            <template v-for="(it, idx) in modalItems" :key="it.id">
                                <TableRow class="border-b border-border/40 hover:bg-muted/30">
                                    <TableCell class="py-2 px-2 text-center text-xs text-muted-foreground">{{ idx + 1 }}</TableCell>
                                    <TableCell class="py-2 px-3">
                                        <div class="flex flex-col">
                                            <span class="text-xs font-normal text-foreground">{{ it.medicine?.nama_obat || '-' }}</span>
                                            <span class="text-[10px] text-muted-foreground">{{ it.medicine?.kategori || 'Obat' }}</span>
                                        </div>
                                    </TableCell>
                                    <TableCell class="py-2 px-3 text-xs">
                                        <div class="font-normal text-foreground">{{ it.batch_no }}</div>
                                        <div class="text-[10px] text-muted-foreground">{{ formatDate(it.expired_date) }}</div>
                                    </TableCell>
                                    <TableCell class="py-2 px-2 text-center text-xs font-normal text-foreground">
                                        {{ it.qty_masuk }} <span class="font-normal text-muted-foreground">{{ it.satuan_input }}</span>
                                    </TableCell>
                                    <TableCell class="py-2 px-3 text-right text-xs font-normal tabular-nums text-foreground">
                                        {{ formatCurrency(it.harga_beli_satuan) }}
                                    </TableCell>
                                    <TableCell class="py-2 px-2 text-right text-xs tabular-nums font-normal">
                                        <span v-if="it.diskon_persen > 0" class="text-rose-600 dark:text-rose-400 font-normal">
                                            {{ it.diskon_persen }}%
                                        </span>
                                        <span v-else class="text-muted-foreground">0%</span>
                                    </TableCell>
                                    <TableCell class="py-2 px-3 text-right text-xs font-normal tabular-nums text-foreground">
                                        {{ formatCurrency(it.jumlah_harga) }}
                                    </TableCell>
                                </TableRow>
                            </template>
                        </TableBody>
                    </Table>
                </div>
            </div>

            <!-- Modal Footer -->
            <div class="px-6 py-3 border-t border-border bg-muted/20 flex items-center justify-between">
                <div class="text-xs text-muted-foreground">
                    Total Bayar Faktur: <span class="font-semibold text-sm text-foreground">{{ formatCurrency(selectedFaktur?.grand_total_netto) }}</span>
                </div>
                <button 
                    @click="closeModal" 
                    class="px-4 py-2 text-xs font-semibold rounded-md bg-secondary text-secondary-foreground hover:bg-secondary/80 transition-colors cursor-pointer"
                >
                    Tutup
                </button>
            </div>
        </div>
    </div>
</Teleport>
</template>
