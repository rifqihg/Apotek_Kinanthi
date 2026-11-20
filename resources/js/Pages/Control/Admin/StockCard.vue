<script setup>
import { ref, computed, watch, onMounted } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import ControlLayout from '@/Layouts/ControlLayout.vue';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';

defineOptions({ layout: ControlLayout });

const props = defineProps({
    medicines: {
        type: Array,
        default: () => [],
    },
    locations: {
        type: Array,
        default: () => [],
    },
    selectedMedicine: {
        type: Object,
        default: null,
    },
    summary: {
        type: Object,
        default: () => ({
            stok_awal: 0,
            total_masuk: 0,
            total_keluar: 0,
            stok_akhir: 0,
            satuan: 'Pcs',
        }),
    },
    rows: {
        type: Array,
        default: () => [],
    },
    filters: {
        type: Object,
        default: () => ({
            medicine_id: null,
            location: 'all',
            start_date: '',
            end_date: '',
        }),
    },
});

// Form state
const selectedLocation = ref(props.filters.location || 'all');
const selectedMedicineId = ref(props.filters.medicine_id ? Number(props.filters.medicine_id) : null);
const startDate = ref(props.filters.start_date || '');
const endDate = ref(props.filters.end_date || '');

// Searchable Medicine Dropdown
const isMedicineDropdownOpen = ref(false);
const medicineSearchText = ref('');
const medicineDropdownRef = ref(null);

const activeMedicine = computed(() => {
    if (!selectedMedicineId.value) return null;
    return props.medicines.find(m => m.id === selectedMedicineId.value) || props.selectedMedicine;
});

const filteredMedicines = computed(() => {
    const q = medicineSearchText.value.toLowerCase().trim();
    if (!q) return props.medicines.slice(0, 50);
    return props.medicines
        .filter(m => (m.nama_obat && m.nama_obat.toLowerCase().includes(q)) || (m.kode_obat && m.kode_obat.toLowerCase().includes(q)))
        .slice(0, 50);
});

const selectMedicine = (medicine) => {
    selectedMedicineId.value = medicine.id;
    medicineSearchText.value = medicine.nama_obat;
    isMedicineDropdownOpen.value = false;
};

const clearMedicine = () => {
    selectedMedicineId.value = null;
    medicineSearchText.value = '';
};

onMounted(() => {
    if (activeMedicine.value) {
        medicineSearchText.value = activeMedicine.value.nama_obat;
    }
});

watch(() => props.selectedMedicine, (newVal) => {
    if (newVal) {
        medicineSearchText.value = newVal.nama_obat;
        selectedMedicineId.value = newVal.id;
    }
});

// Submit filter
const isLoading = ref(false);
const applyFilter = () => {
    if (!selectedMedicineId.value) {
        return;
    }
    isLoading.value = true;
    router.get(
        route('control.admin.reports.stock-card'),
        {
            medicine_id: selectedMedicineId.value,
            location: selectedLocation.value,
            start_date: startDate.value,
            end_date: endDate.value,
        },
        {
            only: ['selectedMedicine', 'summary', 'rows', 'filters'],
            preserveState: true,
            preserveScroll: true,
            onFinish: () => {
                isLoading.value = false;
            },
        }
    );
};

// Pagination (10 baris per halaman)
const currentPage = ref(1);
const perPage = 10;
const isPrinting = ref(false);

const totalRows = computed(() => props.rows?.length || 0);
const totalPages = computed(() => Math.ceil(totalRows.value / perPage) || 1);

const paginatedRows = computed(() => {
    if (!props.rows || props.rows.length === 0) return [];
    const start = (currentPage.value - 1) * perPage;
    return props.rows.slice(start, start + perPage);
});

const displayRows = computed(() => {
    if (isPrinting.value) return props.rows;
    return paginatedRows.value;
});

const goToPage = (page) => {
    if (page < 1 || page > totalPages.value) return;
    currentPage.value = page;
};

watch(() => props.rows, () => {
    currentPage.value = 1;
});

// Styling helper for transaction types
const getTransactionBadge = (nama) => {
    const lower = (nama || '').toLowerCase();
    if (lower.includes('faktur') || lower.includes('pembelian')) {
        return 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-400 border-emerald-200/60 dark:border-emerald-800/40';
    }
    if (lower.includes('kasir') || lower.includes('penjualan')) {
        return 'bg-blue-50 text-blue-700 dark:bg-blue-950/40 dark:text-blue-400 border-blue-200/60 dark:border-blue-800/40';
    }
    if (lower.includes('retur')) {
        return 'bg-amber-50 text-amber-700 dark:bg-amber-950/40 dark:text-amber-400 border-amber-200/60 dark:border-amber-800/40';
    }
    if (lower.includes('racik')) {
        return 'bg-purple-50 text-purple-700 dark:bg-purple-950/40 dark:text-purple-400 border-purple-200/60 dark:border-purple-800/40';
    }
    if (lower.includes('opname')) {
        return 'bg-indigo-50 text-indigo-700 dark:bg-indigo-950/40 dark:text-indigo-400 border-indigo-200/60 dark:border-indigo-800/40';
    }
    if (lower.includes('distribusi')) {
        return 'bg-cyan-50 text-cyan-700 dark:bg-cyan-950/40 dark:text-cyan-400 border-cyan-200/60 dark:border-cyan-800/40';
    }
    return 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300 border-slate-200 dark:border-slate-700';
};

const printStockCard = () => {
    isPrinting.value = true;
    setTimeout(() => {
        window.print();
        isPrinting.value = false;
    }, 100);
};
</script>

<template>
    <Head title="Kartu Stok - Laporan Mutasi" />

    <div class="space-y-4 print:space-y-2">
        <!-- ═══ LAYER 1: FILTER & ACTION COCKPIT ═══ -->
        <div class="bg-card p-4 rounded-xl border border-border shadow-sm print:hidden">
            <form @submit.prevent="applyFilter">
                <div class="flex flex-col xl:flex-row xl:items-end justify-between gap-3">
                    <!-- Sisi Kiri: Filter Grid Controls -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-2.5 items-end flex-1">
                        <!-- Unit Lokasi -->
                        <div class="lg:col-span-3">
                            <label class="block text-[11px] font-semibold text-muted-foreground uppercase tracking-wider mb-1">
                                Unit Lokasi
                            </label>
                            <select 
                                v-model="selectedLocation" 
                                class="w-full h-9 bg-background border border-input rounded-md px-2.5 text-xs font-normal text-foreground focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-emerald-500 cursor-pointer transition-all"
                            >
                                <option v-for="loc in locations" :key="loc.id" :value="loc.id">
                                    {{ loc.name }}
                                </option>
                            </select>
                        </div>

                        <!-- Item Obat (Searchable Dropdown Autocomplete) -->
                        <div class="lg:col-span-4 relative" ref="medicineDropdownRef">
                            <label class="block text-[11px] font-semibold text-muted-foreground uppercase tracking-wider mb-1">
                                Item Obat <span class="text-rose-500">*</span>
                            </label>
                            <div class="relative">
                                <input 
                                    type="text" 
                                    v-model="medicineSearchText" 
                                    @focus="isMedicineDropdownOpen = true"
                                    placeholder="Ketik & cari nama obat..." 
                                    class="w-full h-9 bg-background border border-input rounded-md pl-3 pr-8 text-xs font-normal text-foreground placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-emerald-500 transition-all"
                                />
                                <button 
                                    v-if="selectedMedicineId || medicineSearchText" 
                                    type="button" 
                                    @click="clearMedicine" 
                                    class="absolute right-2.5 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground text-xs p-1"
                                    title="Hapus pilihan obat"
                                >
                                    ✕
                                </button>
                            </div>

                            <!-- Dropdown Hasil Pencarian Item -->
                            <div 
                                v-if="isMedicineDropdownOpen && filteredMedicines.length > 0" 
                                class="absolute left-0 top-full mt-1 w-full bg-popover border border-border rounded-lg shadow-xl max-h-60 overflow-y-auto z-40 p-1 divide-y divide-border/40"
                            >
                                <button 
                                    type="button" 
                                    v-for="m in filteredMedicines" 
                                    :key="m.id" 
                                    @click="selectMedicine(m)" 
                                    class="w-full text-left px-3 py-2 text-xs rounded hover:bg-accent hover:text-accent-foreground transition-colors flex items-center justify-between group cursor-pointer"
                                    :class="selectedMedicineId === m.id ? 'bg-accent/80 font-medium text-emerald-600' : ''"
                                >
                                    <span class="truncate">{{ m.nama_obat }}</span>
                                    <span class="text-[10px] text-muted-foreground uppercase font-mono tracking-wider ml-2 shrink-0">
                                        {{ m.satuan_stok || 'Pcs' }}
                                    </span>
                                </button>
                            </div>
                        </div>

                        <!-- Rentang Tanggal (Mulai & Sampai) -->
                        <div class="lg:col-span-3 grid grid-cols-2 gap-1.5">
                            <div>
                                <label class="block text-[11px] font-semibold text-muted-foreground uppercase tracking-wider mb-1">
                                    Dari
                                </label>
                                <input 
                                    type="date" 
                                    v-model="startDate" 
                                    class="w-full h-9 bg-background border border-input rounded-md px-2 text-xs font-normal text-foreground focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-emerald-500 cursor-pointer"
                                />
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-muted-foreground uppercase tracking-wider mb-1">
                                    Sampai
                                </label>
                                <input 
                                    type="date" 
                                    v-model="endDate" 
                                    class="w-full h-9 bg-background border border-input rounded-md px-2 text-xs font-normal text-foreground focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-emerald-500 cursor-pointer"
                                />
                            </div>
                        </div>

                        <!-- Tombol Terapkan -->
                        <div class="lg:col-span-2">
                            <Button 
                                type="submit" 
                                :disabled="isLoading || !selectedMedicineId" 
                                class="w-full h-9 bg-emerald-600 hover:bg-emerald-700 text-white font-medium text-xs rounded-md shadow-xs transition-all active:scale-[0.98] disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer flex items-center justify-center gap-1.5"
                            >
                                <svg v-if="isLoading" class="animate-spin h-3.5 w-3.5 text-white shrink-0" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                </svg>
                                <svg v-else class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <polyline points="9 11 12 14 22 4"></polyline>
                                    <path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path>
                                </svg>
                                <span>{{ isLoading ? 'Memuat...' : 'Terapkan' }}</span>
                            </Button>
                        </div>
                    </div>

                    <!-- Sisi Kanan: Tombol Cetak Kartu Stok -->
                    <div class="flex items-center gap-2 shrink-0 self-end">
                        <Button 
                            v-if="rows.length > 0 && selectedMedicine" 
                            type="button" 
                            variant="outline" 
                            size="sm" 
                            @click="printStockCard"
                            class="h-9 gap-1.5 text-xs font-normal border-border hover:bg-muted cursor-pointer"
                        >
                            <svg class="w-3.5 h-3.5 text-muted-foreground" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                            </svg>
                            <span>Cetak Kartu Stok</span>
                        </Button>
                    </div>
                </div>
            </form>
        </div>

        <!-- ═══ HEADER CETAK (KHUSUS MODE PRINT) ═══ -->
        <div class="hidden print:block mb-4 border-b border-slate-300 pb-2">
            <h2 class="text-xl font-bold tracking-tight text-black">APOTEK KINANTHI</h2>
            <h3 class="text-sm font-semibold uppercase tracking-wider text-slate-700">Laporan Kartu Stok Obat</h3>
            <div class="mt-2 text-xs grid grid-cols-2 gap-2 text-slate-600">
                <p><strong>Item:</strong> {{ selectedMedicine?.nama_obat || '-' }}</p>
                <p><strong>Periode:</strong> {{ startDate }} s/d {{ endDate }}</p>
                <p><strong>Satuan:</strong> {{ summary.satuan }}</p>
                <p><strong>Lokasi:</strong> {{ locations.find(l => l.id === selectedLocation)?.name || 'Semua' }}</p>
            </div>
        </div>

        <!-- ═══ LAYER 2: KPI SUMMARY METRIC CARDS ═══ -->
        <div v-if="selectedMedicine" class="grid grid-cols-2 lg:grid-cols-4 gap-3 print:grid-cols-4">
            <!-- Card 1: Stok Awal -->
            <div class="bg-card p-4 rounded-xl border border-border shadow-sm flex flex-col justify-between">
                <p class="text-xs font-semibold text-muted-foreground uppercase tracking-wider mb-2">Stok Awal</p>
                <div class="flex items-baseline gap-1.5 my-1">
                    <p class="text-2xl sm:text-3xl font-bold tracking-tight text-foreground tabular-nums">{{ summary.stok_awal }}</p>
                    <span class="text-xs font-medium text-muted-foreground uppercase">{{ summary.satuan }}</span>
                </div>
                <p class="text-[11px] text-muted-foreground mt-1">Saldo sebelum {{ startDate }}</p>
            </div>

            <!-- Card 2: Total Masuk -->
            <div class="bg-card p-4 rounded-xl border border-border shadow-sm flex flex-col justify-between">
                <p class="text-xs font-semibold text-emerald-600 dark:text-emerald-400 uppercase tracking-wider mb-2">Total Masuk (+)</p>
                <div class="flex items-baseline gap-1.5 my-1">
                    <p class="text-2xl sm:text-3xl font-bold tracking-tight text-emerald-600 dark:text-emerald-400 tabular-nums">+{{ summary.total_masuk }}</p>
                    <span class="text-xs font-medium text-emerald-600/80 uppercase">{{ summary.satuan }}</span>
                </div>
                <p class="text-[11px] text-muted-foreground mt-1">Faktur masuk & penyesuaian</p>
            </div>

            <!-- Card 3: Total Keluar -->
            <div class="bg-card p-4 rounded-xl border border-border shadow-sm flex flex-col justify-between">
                <p class="text-xs font-semibold text-rose-600 dark:text-rose-400 uppercase tracking-wider mb-2">Total Keluar (-)</p>
                <div class="flex items-baseline gap-1.5 my-1">
                    <p class="text-2xl sm:text-3xl font-bold tracking-tight text-rose-600 dark:text-rose-400 tabular-nums">-{{ summary.total_keluar }}</p>
                    <span class="text-xs font-medium text-rose-600/80 uppercase">{{ summary.satuan }}</span>
                </div>
                <p class="text-[11px] text-muted-foreground mt-1">Penjualan kasir, retur, racik</p>
            </div>

            <!-- Card 4: Stok Akhir -->
            <div class="bg-card p-4 rounded-xl border border-border shadow-sm flex flex-col justify-between">
                <p class="text-xs font-semibold text-blue-600 dark:text-blue-400 uppercase tracking-wider mb-2">Stok Akhir (=)</p>
                <div class="flex items-baseline gap-1.5 my-1">
                    <p class="text-2xl sm:text-3xl font-bold tracking-tight text-blue-600 dark:text-blue-400 tabular-nums">{{ summary.stok_akhir }}</p>
                    <span class="text-xs font-medium text-blue-600/80 uppercase">{{ summary.satuan }}</span>
                </div>
                <p class="text-[11px] text-muted-foreground mt-1">Saldo fisik per {{ endDate }}</p>
            </div>
        </div>

        <!-- ═══ LAYER 3: TABEL MUTASI KARTU STOK RESMI ═══ -->
        <div class="bg-card rounded-xl border border-border shadow-sm overflow-hidden flex flex-col print:border-none print:shadow-none">
            <!-- Jika Belum Memilih Obat -->
            <div v-if="!selectedMedicine" class="p-12 text-center">
                <div class="w-12 h-12 rounded-full bg-muted flex items-center justify-center mx-auto mb-3 text-muted-foreground">
                    <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                    </svg>
                </div>
                <h3 class="text-sm font-semibold text-foreground">Silakan Pilih Item Obat</h3>
                <p class="text-xs text-muted-foreground mt-1 max-w-sm mx-auto font-normal">
                    Pilih nama obat dan tentukan periode tanggal pada filter di atas, lalu klik <strong>Terapkan</strong> untuk membuka buku kartu stok resmi.
                </p>
            </div>

            <!-- Jika Sudah Memilih Obat -->
            <div v-else class="flex flex-col">
                <!-- Subheader Status Data -->
                <div class="px-5 py-3 border-b border-border bg-muted/20 flex items-center justify-between text-xs font-medium text-muted-foreground print:hidden">
                    <span>
                        Menampilkan <span class="text-foreground font-semibold">{{ displayRows.length }}</span> data pada halaman ini
                    </span>
                    <span>
                        Total Riwayat: <span class="text-foreground font-semibold">{{ rows.length }}</span> transaksi
                    </span>
                </div>

                <div class="relative w-full overflow-x-auto">
                    <Table class="w-full text-left border-collapse min-w-[800px]">
                        <TableHeader class="bg-muted/50 border-b border-border">
                            <TableRow class="hover:bg-transparent">
                                <TableHead class="w-[4%] min-w-[40px] py-2.5 px-3 text-center text-xs font-semibold text-muted-foreground uppercase tracking-wider whitespace-nowrap">No</TableHead>
                                <TableHead class="w-[14%] min-w-[125px] py-2.5 px-3 text-left text-xs font-semibold text-muted-foreground uppercase tracking-wider whitespace-nowrap">Tanggal & Waktu</TableHead>
                                <TableHead class="w-[15%] min-w-[130px] py-2.5 px-3 text-center text-xs font-semibold text-muted-foreground uppercase tracking-wider whitespace-nowrap">Jenis Transaksi</TableHead>
                                <TableHead class="w-[14%] min-w-[120px] py-2.5 px-3 text-left text-xs font-semibold text-muted-foreground uppercase tracking-wider whitespace-nowrap">No. Dokumen</TableHead>
                                <TableHead class="w-[10%] min-w-[85px] py-2.5 px-3 text-center text-xs font-semibold text-muted-foreground uppercase tracking-wider whitespace-nowrap">Masuk</TableHead>
                                <TableHead class="w-[10%] min-w-[85px] py-2.5 px-3 text-center text-xs font-semibold text-muted-foreground uppercase tracking-wider whitespace-nowrap">Keluar</TableHead>
                                <TableHead class="w-[10%] min-w-[85px] py-2.5 px-3 text-center text-xs font-semibold text-muted-foreground uppercase tracking-wider whitespace-nowrap">Saldo</TableHead>
                                <TableHead class="w-[23%] min-w-[190px] py-2.5 px-3 text-left text-xs font-semibold text-muted-foreground uppercase tracking-wider whitespace-nowrap">Keterangan</TableHead>
                            </TableRow>
                        </TableHeader>

                        <TableBody>
                            <TableRow v-if="!rows.length">
                                <TableCell colspan="8" class="py-8 px-3 text-center text-xs text-muted-foreground font-medium">
                                    Tidak ada data mutasi stok pada periode ini.
                                </TableCell>
                            </TableRow>

                            <template v-for="(row, idx) in displayRows" :key="row.id || idx">
                                <!-- Baris Spesial: Stok Awal / Stok Akhir -->
                                <TableRow 
                                    v-if="row.is_special"
                                    class="bg-muted/40 font-medium border-b border-border/60 hover:bg-muted/60 transition-colors"
                                >
                                    <TableCell class="py-2.5 px-3 text-center text-xs text-muted-foreground font-medium tabular-nums whitespace-nowrap">
                                        -
                                    </TableCell>
                                    <TableCell class="py-2.5 px-3 text-xs text-muted-foreground tabular-nums whitespace-nowrap">
                                        {{ row.tanggal }}
                                    </TableCell>
                                    <TableCell class="py-2.5 px-3 text-center whitespace-nowrap">
                                        <div class="flex items-center justify-center">
                                            <span 
                                                class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded text-[11px] font-medium border"
                                                :class="row.nama_transaksi === 'Stok Awal' ? 'bg-muted text-muted-foreground border-border' : 'bg-blue-50 text-blue-700 dark:bg-blue-950/40 dark:text-blue-400 border-blue-200/60 dark:border-blue-800/40'"
                                            >
                                                <span class="w-1.5 h-1.5 rounded-full" :class="row.nama_transaksi === 'Stok Awal' ? 'bg-muted-foreground' : 'bg-blue-500'"></span>
                                                {{ row.nama_transaksi }}
                                            </span>
                                        </div>
                                    </TableCell>
                                    <TableCell class="py-2.5 px-3 text-xs text-muted-foreground">
                                        {{ row.nomor || '-' }}
                                    </TableCell>
                                    <TableCell class="py-2.5 px-3 text-center text-xs text-muted-foreground tabular-nums">
                                        -
                                    </TableCell>
                                    <TableCell class="py-2.5 px-3 text-center text-xs text-muted-foreground tabular-nums">
                                        -
                                    </TableCell>
                                    <TableCell class="py-2.5 px-3 text-center text-sm font-semibold text-foreground tabular-nums">
                                        {{ row.saldo }}
                                    </TableCell>
                                    <TableCell class="py-2.5 px-3 text-xs text-muted-foreground italic">
                                        {{ row.keterangan }}
                                    </TableCell>
                                </TableRow>

                                <!-- Baris Mutasi Biasa -->
                                <TableRow 
                                    v-else 
                                    class="h-10 border-b border-border/40 hover:bg-muted/30 transition-colors"
                                >
                                    <TableCell class="py-2.5 px-3 align-middle text-center text-muted-foreground text-xs font-medium tabular-nums whitespace-nowrap">
                                        {{ (currentPage - 1) * perPage + idx + 1 }}
                                    </TableCell>
                                    <TableCell class="py-2.5 px-3 align-middle text-xs text-foreground font-normal tabular-nums whitespace-nowrap">
                                        {{ row.tanggal }}
                                    </TableCell>
                                    <TableCell class="py-2.5 px-3 align-middle text-center whitespace-nowrap">
                                        <div class="flex items-center justify-center">
                                            <span 
                                                class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-medium border"
                                                :class="getTransactionBadge(row.nama_transaksi)"
                                            >
                                                {{ row.nama_transaksi }}
                                            </span>
                                        </div>
                                    </TableCell>
                                    <TableCell class="py-2.5 px-3 align-middle text-xs font-normal text-foreground whitespace-nowrap">
                                        {{ row.nomor }}
                                    </TableCell>
                                    <TableCell class="py-2.5 px-3 align-middle text-center whitespace-nowrap">
                                        <span v-if="row.masuk > 0" class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-medium bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-400 border border-emerald-200/60 dark:border-emerald-800/40 tabular-nums">
                                            +{{ row.masuk }}
                                        </span>
                                        <span v-else class="text-xs text-muted-foreground/60">-</span>
                                    </TableCell>
                                    <TableCell class="py-2.5 px-3 align-middle text-center whitespace-nowrap">
                                        <span v-if="row.keluar > 0" class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-medium bg-rose-50 text-rose-700 dark:bg-rose-950/40 dark:text-rose-400 border border-rose-200/60 dark:border-rose-800/40 tabular-nums">
                                            -{{ row.keluar }}
                                        </span>
                                        <span v-else class="text-xs text-muted-foreground/60">-</span>
                                    </TableCell>
                                    <TableCell class="py-2.5 px-3 align-middle text-center text-sm font-medium text-foreground tabular-nums whitespace-nowrap">
                                        {{ row.saldo }}
                                    </TableCell>
                                    <TableCell class="py-2.5 px-3 align-middle text-xs text-muted-foreground font-normal">
                                        {{ row.keterangan }}
                                    </TableCell>
                                </TableRow>
                            </template>
                        </TableBody>
                    </Table>
                </div>

                <!-- PAGINATION CONTROLS (SCREEN ONLY) -->
                <div v-if="totalPages > 1" class="px-6 py-4 bg-muted/20 border-t border-border flex flex-col sm:flex-row items-center justify-between gap-3 print:hidden">
                    <span class="text-xs font-medium text-muted-foreground">
                        Halaman {{ currentPage }} dari {{ totalPages }} (Total {{ rows.length }} transaksi)
                    </span>
                    <div class="flex items-center gap-1">
                        <button
                            type="button"
                            :disabled="currentPage === 1"
                            @click="goToPage(currentPage - 1)"
                            class="h-8 px-3 text-xs font-medium rounded-md border border-border/40 text-foreground hover:bg-muted disabled:opacity-40 disabled:cursor-not-allowed transition-colors"
                        >
                            &laquo; Sebelumnya
                        </button>
                        <template v-for="p in totalPages" :key="p">
                            <button
                                v-if="p === 1 || p === totalPages || Math.abs(p - currentPage) <= 1"
                                type="button"
                                @click="goToPage(p)"
                                :class="[
                                    'h-8 w-8 text-xs font-medium rounded-md flex items-center justify-center transition-colors',
                                    p === currentPage
                                        ? 'bg-primary text-primary-foreground font-semibold shadow-xs'
                                        : 'text-foreground hover:bg-muted border border-border/40'
                                ]"
                            >
                                {{ p }}
                            </button>
                            <span 
                                v-else-if="p === 2 && currentPage > 3 || p === totalPages - 1 && currentPage < totalPages - 2" 
                                class="px-1 text-xs text-muted-foreground"
                            >
                                ...
                            </span>
                        </template>
                        <button
                            type="button"
                            :disabled="currentPage === totalPages"
                            @click="goToPage(currentPage + 1)"
                            class="h-8 px-3 text-xs font-medium rounded-md border border-border/40 text-foreground hover:bg-muted disabled:opacity-40 disabled:cursor-not-allowed transition-colors"
                        >
                            Berikutnya &raquo;
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped>
@media print {
    body {
        background: white !important;
        color: black !important;
    }
}
</style>

<style scoped>
@media print {
    body {
        background: white !important;
        color: black !important;
    }
}
</style>

