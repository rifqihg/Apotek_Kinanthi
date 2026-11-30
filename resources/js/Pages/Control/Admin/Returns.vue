<script setup>
import ControlLayout from '@/Layouts/ControlLayout.vue';
import PaginationBar from '@/Components/PaginationBar.vue';
import { Head, Link, useForm, router } from '@inertiajs/vue3';
import { toast } from '@/Components/ui/toast';
import { ref, computed, watch } from 'vue';
import { useDebounceFn } from '@vueuse/core';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';

defineOptions({ layout: ControlLayout });

const props = defineProps({
    activeTab: {
        type: String,
        default: 'returns',
    },
    returns: Object,
    stats: Object,
    suppliers: Array,
    activeIncomingStocks: Array,
    disposalStats: {
        type: Object,
        default: () => ({ expired_count: 0, near_expired_count: 0, quarantined_count: 0, destroyed_count: 0 }),
    },
    disposalBatches: {
        type: Array,
        default: () => [],
    },
    destructionLogs: Object,
    filters: {
        type: Object,
        default: () => ({}),
    },
});

const currentTab = ref(props.activeTab || 'returns');
watch(() => props.activeTab, (val) => {
    if (val) currentTab.value = val;
});

const disposalFilter = ref('all'); // 'all' | 'expired' | 'quarantined' | 'near'
const disposalSearch = ref('');

const filteredDisposalBatches = computed(() => {
    let list = props.disposalBatches || [];

    if (disposalFilter.value === 'expired') {
        list = list.filter(b => b.is_expired && !b.is_quarantined);
    } else if (disposalFilter.value === 'quarantined') {
        list = list.filter(b => b.is_quarantined);
    } else if (disposalFilter.value === 'near') {
        list = list.filter(b => !b.is_expired && !b.is_quarantined);
    }

    if (disposalSearch.value) {
        const q = disposalSearch.value.toLowerCase().trim();
        list = list.filter(b =>
            (b.item_name || '').toLowerCase().includes(q) ||
            (b.item_code || '').toLowerCase().includes(q) ||
            (b.batch_no || '').toLowerCase().includes(q) ||
            (b.location_label || '').toLowerCase().includes(q)
        );
    }

    return list;
});

const disposalPage = ref(1);
const disposalPerPage = 10;

watch([disposalFilter, disposalSearch], () => {
    disposalPage.value = 1;
});

const disposalTotalPages = computed(() => Math.ceil(filteredDisposalBatches.value.length / disposalPerPage) || 1);

watch(disposalTotalPages, (total) => {
    if (disposalPage.value > total) disposalPage.value = total;
});

const paginatedDisposalBatches = computed(() => {
    const start = (disposalPage.value - 1) * disposalPerPage;
    return filteredDisposalBatches.value.slice(start, start + disposalPerPage);
});

const getBatchKey = (b) => `${b.source_type}-${b.batch_id}`;
const selectedBatchKeys = ref([]);

const isAllVisibleSelected = computed(() => {
    const visible = paginatedDisposalBatches.value;
    return visible.length > 0 && visible.every(b => selectedBatchKeys.value.includes(getBatchKey(b)));
});

const toggleSelectAllVisible = () => {
    const visibleKeys = paginatedDisposalBatches.value.map(getBatchKey);
    if (isAllVisibleSelected.value) {
        selectedBatchKeys.value = selectedBatchKeys.value.filter(k => !visibleKeys.includes(k));
    } else {
        const merged = new Set([...selectedBatchKeys.value, ...visibleKeys]);
        selectedBatchKeys.value = Array.from(merged);
    }
};

const showDestroyModal = ref(false);
const destroyForm = useForm({
    items: [],
    destruction_method: 'Dibakar di Insinerator / Pihak Ketiga Berizin',
    witness_name: 'Apoteker Kinanthi',
    reason: 'Obat telah melewati tanggal kedaluwarsa (ED)',
    notes: '',
});

const mapBatchToDestroyItem = (batch) => ({
    key: getBatchKey(batch),
    source_type: batch.source_type,
    batch_id: batch.batch_id,
    item_name: batch.item_name,
    batch_no: batch.batch_no,
    unit: batch.unit,
    max_qty: batch.stock_on_hand,
    qty_destroy: batch.stock_on_hand,
});

const openDestroyModal = (batch) => {
    destroyForm.items = [mapBatchToDestroyItem(batch)];
    destroyForm.destruction_method = 'Dibakar di Insinerator / Pihak Ketiga Berizin';
    destroyForm.witness_name = 'Apoteker Kinanthi';
    destroyForm.reason = batch.source_type === 'compounded_product'
        ? 'Produk racikan telah melewati Beyond Use Date (BUD)'
        : (batch.is_expired ? 'Obat telah melewati tanggal kedaluwarsa (ED)' : 'Sediaan rusak / tidak memenuhi syarat mutu');
    destroyForm.notes = '';
    showDestroyModal.value = true;
};

const openBulkDestroyModal = () => {
    const selected = (props.disposalBatches || []).filter(b => selectedBatchKeys.value.includes(getBatchKey(b)));
    if (!selected.length) return;
    destroyForm.items = selected.map(mapBatchToDestroyItem);
    destroyForm.destruction_method = 'Dibakar di Insinerator / Pihak Ketiga Berizin';
    destroyForm.witness_name = 'Apoteker Kinanthi';
    destroyForm.reason = 'Sediaan farmasi / racikan telah kedaluwarsa atau tidak memenuhi syarat mutu';
    destroyForm.notes = '';
    showDestroyModal.value = true;
};

const removeDestroyItem = (idx) => {
    if (destroyForm.items.length > 1) {
        destroyForm.items.splice(idx, 1);
    }
};

const submitDestroy = () => {
    destroyForm.transform((data) => ({
        items: data.items.map(it => ({
            source_type: it.source_type,
            batch_id: it.batch_id,
            qty_destroy: it.qty_destroy,
        })),
        destruction_method: data.destruction_method,
        witness_name: data.witness_name,
        reason: data.reason,
        notes: data.notes,
    })).post(route('control.admin.returns.destroy'), {
        preserveScroll: true,
        onSuccess: () => {
            showDestroyModal.value = false;
            selectedBatchKeys.value = [];
            destroyForm.reset();
        },
        onError: (errors) => {
            const msg = Object.values(errors)[0] || 'Gagal memproses pemusnahan.';
            toast.error('Gagal', { description: msg });
        },
    });
};

const handleQuarantine = (batch, action) => {
    router.post(route('control.admin.returns.quarantine'), {
        source_type: batch.source_type,
        batch_id: batch.batch_id,
        action,
    }, {
        preserveScroll: true,
        onError: (errors) => {
            const msg = Object.values(errors)[0] || 'Gagal memperbarui status karantina.';
            toast.error('Gagal', { description: msg });
        },
    });
};

const openReturnFromBatch = (batch) => {
    if (!batch.incoming_stock_id || !batch.supplier_id) return;
    selectedSupplierId.value = batch.supplier_id;
    form.incoming_stock_id = batch.incoming_stock_id;
    form.satuan_level = 'terkecil';
    form.alasan_retur = 'Mendekati Kadaluarsa (ED)';
    showModal.value = true;
};

const disposalAlertBadgeCount = computed(() =>
    (props.disposalStats?.expired_count || 0) + (props.disposalStats?.quarantined_count || 0)
);

const search = ref(props.filters?.search || '');
const date = ref(props.filters?.date || '');
const timeFilter = ref(props.filters?.time_filter || 'all');
const supplierFilter = ref(props.filters?.supplier_id || '');

const handleLiveSearch = useDebounceFn((query) => {
    router.get(route('control.admin.returns.index'), {
        search: query || undefined,
        date: date.value || undefined,
        time_filter: timeFilter.value !== 'all' ? timeFilter.value : undefined,
        supplier_id: supplierFilter.value || undefined,
        page: 1,
    }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        showProgress: false,
        only: ['returns', 'filters'],
    });
}, 400);

watch(search, (newVal) => {
    handleLiveSearch(newVal);
});

const clearSearch = () => {
    search.value = '';
    handleLiveSearch('');
};

const rawReturns = computed(() => props.returns?.data || props.returns || []);

const filteredReturns = computed(() => {
    let list = rawReturns.value;

    // Filter tab waktu (in-memory instant 0ms)
    if (timeFilter.value === 'today') {
        const todayStr = new Date().toDateString();
        list = list.filter(item => item.created_at && new Date(item.created_at).toDateString() === todayStr);
    } else if (timeFilter.value === 'month') {
        const now = new Date();
        const curM = now.getMonth();
        const curY = now.getFullYear();
        list = list.filter(item => {
            if (!item.created_at) return false;
            const d = new Date(item.created_at);
            return d.getMonth() === curM && d.getFullYear() === curY;
        });
    }

    // Filter tanggal spesifik
    if (date.value) {
        list = list.filter(item => item.created_at && item.created_at.startsWith(date.value));
    }

    // Filter supplier
    if (supplierFilter.value) {
        list = list.filter(item => String(item.supplier_id) === String(supplierFilter.value));
    }

    // Filter live search (instant 0ms)
    if (search.value) {
        const q = search.value.toLowerCase().trim();
        const qNum = q.replace(/[^0-9]/g, '');
        list = list.filter(item => {
            const idStr = String(item.id || '');
            const matchId = idStr === q || (qNum && idStr === qNum);
            const obat = (item.incoming_stock?.medicine?.nama_obat || '').toLowerCase();
            const kode = (item.incoming_stock?.medicine?.kode_obat || '').toLowerCase();
            const faktur = (item.incoming_stock?.faktur_no || '').toLowerCase();
            const batch = (item.incoming_stock?.batch_no || '').toLowerCase();
            const pbf = (item.supplier?.nama_pbf || '').toLowerCase();
            const alasan = (item.alasan_retur || '').toLowerCase();
            const creator = (item.creator?.name || '').toLowerCase();
            return matchId || obat.includes(q) || kode.includes(q) || faktur.includes(q) || batch.includes(q) || pbf.includes(q) || alasan.includes(q) || creator.includes(q);
        });
    }

    return list;
});

const setTimeFilter = (val) => {
    timeFilter.value = val;
    date.value = '';
};

const resetAllFilters = () => {
    search.value = '';
    date.value = '';
    timeFilter.value = 'all';
    supplierFilter.value = '';
    if (props.filters?.search || props.filters?.date || (props.filters?.time_filter && props.filters.time_filter !== 'all') || props.filters?.supplier_id) {
        router.get(route('control.admin.returns.index'), {}, { preserveState: true, replace: true, only: ['returns', 'filters'] });
    }
};

const displayStats = computed(() => {
    return {
        total: props.stats?.total ?? (props.returns?.total || 0),
        this_month: props.stats?.this_month ?? 0,
        today: props.stats?.today ?? 0,
        totalUnits: props.stats?.total_units ?? 0,
        uniqueSuppliers: props.stats?.unique_suppliers ?? 0,
    };
});

const showModal = ref(false);

const form = useForm({
    incoming_stock_id: '',
    qty_retur_input: 1,
    satuan_level: 'terkecil',
    alasan_retur: '',
});

const formatDate = (d) => d ? new Date(d).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) : '-';

// State for filtering in modal
const selectedSupplierId = ref('');

// Get unique suppliers from active stocks
const availableSuppliers = computed(() => {
    const suppliers = [];
    const supplierIds = new Set();
    props.activeIncomingStocks.forEach(stock => {
        if (stock.supplier && !supplierIds.has(stock.supplier.id)) {
            supplierIds.add(stock.supplier.id);
            suppliers.push(stock.supplier);
        }
    });
    return suppliers;
});

// Get stocks for selected supplier
const availableStocks = computed(() => {
    if (!selectedSupplierId.value) return [];
    return props.activeIncomingStocks.filter(stock => stock.supplier_id === selectedSupplierId.value);
});

// Selected stock details
const selectedStockData = computed(() => {
    if (!form.incoming_stock_id) return null;
    return props.activeIncomingStocks.find(s => s.id === form.incoming_stock_id);
});

// Calculate multiplier based on selected unit
const currentMultiplier = computed(() => {
    if (!selectedStockData.value) return 1;
    const st = selectedStockData.value;
    if (form.satuan_level === 'besar') {
        if (st.mid_to_big_ratio > 0 && st.small_to_mid_ratio > 0) {
            return st.mid_to_big_ratio * st.small_to_mid_ratio;
        }
        return st.unit_conversion_factor || 1;
    } else if (form.satuan_level === 'menengah') {
        return st.small_to_mid_ratio || 1;
    }
    return 1;
});

// Converted total base quantity to return
const convertedQtyToReturn = computed(() => {
    return form.qty_retur_input * currentMultiplier.value;
});

// Get the actual unit name for UI string (DUS, STRIP, etc)
const getSelectedUnitName = () => {
    if (!selectedStockData.value) return '';
    const st = selectedStockData.value;
    if (form.satuan_level === 'besar') return st.satuan_input || 'Besar';
    if (form.satuan_level === 'menengah') return st.mid_unit || 'Menengah';
    return st.medicine?.satuan_stok || 'Terkecil';
};

// Maximum base returnable qty
const maxQty = computed(() => {
    if (!selectedStockData.value) return 0;
    return selectedStockData.value.qty_converted || 0;
});

// Maximum input returnable qty based on selected unit
const maxQtyInput = computed(() => {
    if (!selectedStockData.value) return 0;
    return Math.floor(maxQty.value / currentMultiplier.value);
});

// Submit form
const submitReturn = () => {
    if (convertedQtyToReturn.value > maxQty.value) {
        toast.warning('Stok Tidak Mencukupi', {
            description: 'Kuantitas retur melebihi batas stok tersedia pada faktur ini.',
        });
        return;
    }
    
    const reasonWithUnit = `[${form.qty_retur_input} ${getSelectedUnitName()}] ${form.alasan_retur}`;

    form.transform((data) => ({
        ...data,
        qty_retur: convertedQtyToReturn.value,
        alasan_retur: reasonWithUnit
    })).post(route('control.admin.returns.store'), {
        preserveScroll: true,
        onSuccess: () => {
            showModal.value = false;
            form.reset();
            selectedSupplierId.value = '';
        },
    });
};
</script>

<template>
    <Head title="Retur & Pemusnahan Obat" />

    <div class="space-y-6">
        <!-- TAB NAVIGASI UTAMA -->
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border pb-3">
            <div class="flex items-center gap-2">
                <button
                    type="button"
                    @click="currentTab = 'returns'"
                    class="h-9 px-4 rounded-lg text-xs font-semibold transition-all cursor-pointer flex items-center gap-2"
                    :class="currentTab === 'returns'
                        ? 'bg-slate-900 dark:bg-slate-100 text-white dark:text-slate-900 shadow-xs'
                        : 'bg-card border border-border text-muted-foreground hover:text-foreground'"
                >
                    <span>Retur ke PBF</span>
                </button>
                <button
                    type="button"
                    @click="currentTab = 'disposal'"
                    class="h-9 px-4 rounded-lg text-xs font-semibold transition-all cursor-pointer flex items-center gap-2"
                    :class="currentTab === 'disposal'
                        ? 'bg-rose-600 text-white shadow-xs'
                        : 'bg-card border border-border text-muted-foreground hover:text-foreground'"
                >
                    <span>Karantina &amp; Pemusnahan ED</span>
                    <span
                        v-if="disposalAlertBadgeCount > 0"
                        class="px-1.5 py-0.5 rounded-full text-[10px] font-bold"
                        :class="currentTab === 'disposal' ? 'bg-white/20 text-white' : 'bg-rose-100 dark:bg-rose-950/60 text-rose-700 dark:text-rose-300'"
                    >
                        {{ disposalAlertBadgeCount }}
                    </span>
                </button>
            </div>
        </div>

        <div v-if="currentTab === 'returns'" class="space-y-8">
        <!-- BENTO COCKPIT HEADER -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-3.5 items-stretch">
            <!-- SISI KIRI: KONSOL OPERASIONAL & ACTION BAR (lg:col-span-8) -->
            <div class="lg:col-span-8 bg-white dark:bg-card border border-slate-200/80 dark:border-border rounded-xl p-3 sm:p-3.5 shadow-2xs flex flex-col justify-center gap-2.5">
                <!-- Baris 1: Filter Tabs (Waktu) & Tombol Buat Retur (Desktop) -->
                <div class="flex items-center justify-between gap-2">
                    <div class="flex items-center gap-1.5 overflow-x-auto no-scrollbar w-full sm:w-auto">
                        <button
                            type="button"
                            @click="setTimeFilter('all')"
                            :class="[
                                'h-9 px-2 sm:px-3 rounded-lg text-xs font-semibold transition-all flex items-center justify-center gap-1.5 flex-1 sm:flex-none cursor-pointer',
                                timeFilter === 'all' && !date
                                    ? 'bg-slate-900 dark:bg-slate-100 text-white dark:text-slate-900 shadow-xs'
                                    : 'bg-slate-100 dark:bg-muted text-slate-600 dark:text-muted-foreground hover:bg-slate-200 dark:hover:bg-muted/80'
                            ]"
                        >
                            <span>Semua Riwayat</span>
                            <span :class="[
                                'px-1.5 py-0.5 rounded-full text-[10px] font-bold',
                                timeFilter === 'all' && !date
                                    ? 'bg-white/20 dark:bg-slate-900/20 text-white dark:text-slate-900'
                                    : 'bg-slate-200 dark:bg-card text-slate-700 dark:text-foreground'
                            ]">{{ displayStats.total }}</span>
                        </button>

                        <button
                            type="button"
                            @click="setTimeFilter('month')"
                            :class="[
                                'h-9 px-2 sm:px-3 rounded-lg text-xs font-semibold transition-all flex items-center justify-center gap-1.5 flex-1 sm:flex-none cursor-pointer',
                                timeFilter === 'month' && !date
                                    ? 'bg-slate-900 dark:bg-slate-100 text-white dark:text-slate-900 shadow-xs'
                                    : 'bg-slate-100 dark:bg-muted text-slate-600 dark:text-muted-foreground hover:bg-slate-200 dark:hover:bg-muted/80'
                            ]"
                        >
                            <span>Bulan Ini</span>
                            <span :class="[
                                'px-1.5 py-0.5 rounded-full text-[10px] font-bold',
                                timeFilter === 'month' && !date
                                    ? 'bg-white/20 dark:bg-slate-900/20 text-white dark:text-slate-900'
                                    : 'bg-slate-200 dark:bg-card text-slate-700 dark:text-foreground'
                            ]">{{ displayStats.this_month }}</span>
                        </button>

                        <button
                            type="button"
                            @click="setTimeFilter('today')"
                            :class="[
                                'h-9 px-2 sm:px-3 rounded-lg text-xs font-semibold transition-all flex items-center justify-center gap-1.5 flex-1 sm:flex-none cursor-pointer',
                                timeFilter === 'today' && !date
                                    ? 'bg-slate-900 dark:bg-slate-100 text-white dark:text-slate-900 shadow-xs'
                                    : 'bg-slate-100 dark:bg-muted text-slate-600 dark:text-muted-foreground hover:bg-slate-200 dark:hover:bg-muted/80'
                            ]"
                        >
                            <span>Hari Ini</span>
                            <span :class="[
                                'px-1.5 py-0.5 rounded-full text-[10px] font-bold',
                                timeFilter === 'today' && !date
                                    ? 'bg-white/20 dark:bg-slate-900/20 text-white dark:text-slate-900'
                                    : 'bg-slate-200 dark:bg-card text-slate-700 dark:text-foreground'
                            ]">{{ displayStats.today }}</span>
                        </button>
                    </div>

                    <button 
                        @click="showModal = true" 
                        class="hidden sm:inline-flex h-9 px-3.5 bg-emerald-600 hover:bg-emerald-700 active:scale-[0.98] text-white text-xs font-semibold rounded-lg transition-all shadow-xs items-center gap-1.5 whitespace-nowrap shrink-0 cursor-pointer"
                    >
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"></path></svg>
                        <span>Buat Retur</span>
                    </button>
                </div>

                <!-- Baris 2: Search Input, Dropdown PBF, Date Picker & Reset -->
                <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2">
                    <div class="flex items-center gap-2 flex-1">
                        <div class="relative flex-1">
                            <svg class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-muted-foreground pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                            <input 
                                v-model="search" 
                                type="text" 
                                placeholder="Cari no. retur, obat..." 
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

                        <!-- Mobile Button Buat Retur -->
                        <button 
                            @click="showModal = true" 
                            class="sm:hidden h-9 px-3 bg-emerald-600 hover:bg-emerald-700 active:scale-[0.98] text-white text-xs font-semibold rounded-lg transition-all shadow-xs inline-flex items-center gap-1.5 whitespace-nowrap shrink-0 cursor-pointer"
                        >
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"></path></svg>
                            <span>Retur</span>
                        </button>
                    </div>

                    <div class="flex items-center gap-2 w-full sm:w-auto">
                        <!-- Dropdown PBF -->
                        <div class="flex-1 min-w-0 sm:w-40 sm:flex-none">
                            <select
                                v-model="supplierFilter"
                                class="w-full h-9 px-2 bg-slate-50 dark:bg-background border border-slate-200 dark:border-input rounded-lg text-xs font-medium text-foreground focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-emerald-500 transition-all cursor-pointer truncate"
                                title="Filter PBF / Supplier"
                            >
                                <option value="">Semua PBF</option>
                                <option v-for="sup in (suppliers || [])" :key="sup.id" :value="sup.id">
                                    {{ sup.nama_pbf }}
                                </option>
                            </select>
                        </div>

                        <!-- Date Picker -->
                        <div class="w-32 sm:w-36 shrink-0">
                            <input 
                                v-model="date" 
                                type="date" 
                                class="w-full h-9 px-2 bg-slate-50 dark:bg-background border border-slate-200 dark:border-input rounded-lg text-xs font-medium text-foreground focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-emerald-500 transition-all cursor-pointer"
                                title="Filter tanggal spesifik"
                            />
                        </div>

                        <!-- Reset Filter Button -->
                        <button 
                            v-if="search || date || supplierFilter || timeFilter !== 'all'" 
                            type="button" 
                            @click="resetAllFilters" 
                            class="h-9 px-2.5 rounded-lg text-xs font-medium border border-slate-200 dark:border-input bg-slate-50 dark:bg-background hover:bg-muted text-muted-foreground hover:text-foreground transition-all shrink-0 flex items-center gap-1 cursor-pointer"
                            title="Reset Filter"
                        >
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                            <span class="hidden sm:inline">Reset</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- SISI KANAN: 2 METRIK KARTU BERDAMPINGAN (lg:col-span-4) -->
            <div class="lg:col-span-4 grid grid-cols-2 gap-2.5">
                <!-- Card 1: Sediaan Diretur -->
                <div class="bg-white dark:bg-card border border-slate-200/80 dark:border-border rounded-xl p-3 sm:p-3.5 shadow-2xs flex flex-col justify-between h-full">
                    <div class="flex items-center justify-between gap-1">
                        <span class="text-[9.5px] sm:text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:text-muted-foreground truncate">
                            SEDIAAN DIRETUR
                        </span>
                        <div class="w-6 h-6 rounded-full bg-amber-50 dark:bg-amber-950/50 flex items-center justify-center text-amber-600 dark:text-amber-400 shrink-0">
                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6" />
                            </svg>
                        </div>
                    </div>
                    <div class="my-1 truncate">
                        <span class="text-2xl sm:text-3xl font-bold tracking-tight text-amber-600 dark:text-amber-400 leading-none">
                            {{ displayStats.totalUnits }}<span class="text-xs sm:text-sm font-normal text-muted-foreground ml-1">Unit</span>
                        </span>
                    </div>
                    <p class="text-[11px] font-medium text-slate-400 dark:text-muted-foreground truncate">
                        Klaim sediaan fisik
                    </p>
                </div>

                <!-- Card 2: PBF Rekanan -->
                <div class="bg-white dark:bg-card border border-slate-200/80 dark:border-border rounded-xl p-3 sm:p-3.5 shadow-2xs flex flex-col justify-between h-full">
                    <div class="flex items-center justify-between gap-1">
                        <span class="text-[9.5px] sm:text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:text-muted-foreground truncate">
                            PBF REKANAN
                        </span>
                        <div class="w-6 h-6 rounded-full bg-slate-50 dark:bg-muted flex items-center justify-center text-slate-600 dark:text-muted-foreground shrink-0">
                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                            </svg>
                        </div>
                    </div>
                    <div class="my-1 truncate">
                        <span class="text-2xl sm:text-3xl font-bold tracking-tight text-slate-900 dark:text-foreground leading-none">
                            {{ displayStats.uniqueSuppliers }}<span class="text-xs sm:text-sm font-normal text-muted-foreground ml-1">PBF</span>
                        </span>
                    </div>
                    <p class="text-[11px] font-medium text-slate-400 dark:text-muted-foreground truncate">
                        Distributor terkait retur
                    </p>
                </div>
            </div>
        </div>

        <!-- TABLE: RIWAYAT RETUR -->
        <div class="w-full overflow-x-auto rounded-lg border border-border bg-card shadow-sm">
            <Table class="w-full min-w-[920px]">
                <TableHeader>
                    <TableRow class="h-10 border-b border-border/60 hover:bg-transparent">
                        <TableHead class="min-w-[120px] py-2 px-3 text-xs font-semibold text-muted-foreground uppercase tracking-wider text-left whitespace-nowrap">Tgl Retur</TableHead>
                        <TableHead class="min-w-[180px] py-2 px-3 text-xs font-semibold text-muted-foreground uppercase tracking-wider text-left whitespace-nowrap">Supplier</TableHead>
                        <TableHead class="min-w-[240px] py-2 px-3 text-xs font-semibold text-muted-foreground uppercase tracking-wider text-left whitespace-nowrap">Faktur & Obat</TableHead>
                        <TableHead class="min-w-[140px] py-2 px-3 text-xs font-semibold text-muted-foreground uppercase tracking-wider text-center whitespace-nowrap">Ekuivalen Stok Dasar</TableHead>
                        <TableHead class="min-w-[140px] py-2 px-3 text-xs font-semibold text-muted-foreground uppercase tracking-wider text-left whitespace-nowrap">Alasan (Fisik Retur)</TableHead>
                        <TableHead class="min-w-[100px] py-2 px-3 text-xs font-semibold text-muted-foreground uppercase tracking-wider text-right whitespace-nowrap">Status</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-if="!filteredReturns || filteredReturns.length === 0">
                        <TableCell colspan="6" class="py-12 px-3 text-center">
                            <div class="flex flex-col items-center justify-center">
                                <div class="w-10 h-10 rounded-full bg-muted flex items-center justify-center mb-2">
                                    <svg class="w-5 h-5 text-muted-foreground" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.172 16.172a4 4 0 015.656 0M9 10h.01M15 10h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                    </svg>
                                </div>
                                <p class="text-xs font-medium text-foreground">Tidak ada riwayat retur obat yang ditemukan.</p>
                                <p v-if="search || date" class="text-xs text-muted-foreground mt-1">Coba sesuaikan kata kunci atau filter tanggal yang Anda gunakan.</p>
                                <p v-else class="text-xs text-muted-foreground mt-1">Klik Buat Retur untuk mengembalikan obat.</p>
                            </div>
                        </TableCell>
                    </TableRow>
                    <TableRow v-for="item in filteredReturns" :key="item.id" class="h-10 border-b border-border/40 hover:bg-muted/30 transition-colors">
                        <TableCell class="py-2.5 px-3 align-middle">
                            <div class="flex flex-col">
                                <span class="text-sm font-medium text-foreground leading-tight">{{ formatDate(item.created_at) }}</span>
                                <span class="text-xs text-muted-foreground leading-tight mt-0.5">Oleh: {{ item.creator?.name || 'Sistem' }}</span>
                            </div>
                        </TableCell>
                        <TableCell class="py-2.5 px-3 align-middle">
                            <span class="text-sm font-medium text-foreground">{{ item.supplier?.nama_pbf || '-' }}</span>
                        </TableCell>
                        <TableCell class="py-2.5 px-3 align-middle">
                            <div class="flex flex-col">
                                <span class="text-sm font-medium text-foreground leading-tight">{{ item.incoming_stock?.medicine?.nama_obat || '-' }}</span>
                                <div class="flex items-center gap-1.5 mt-0.5 text-xs text-muted-foreground">
                                    <span class="font-medium text-foreground/80">{{ item.incoming_stock?.faktur_no || '-' }}</span>
                                    <span>·</span>
                                    <span>Batch: {{ item.incoming_stock?.batch_no || '-' }}</span>
                                </div>
                            </div>
                        </TableCell>
                        <TableCell class="py-2.5 px-3 align-middle text-center">
                            <span class="text-sm font-semibold tabular-nums text-destructive">
                                -{{ item.qty_retur }} <span class="uppercase">{{ item.incoming_stock?.medicine?.satuan_stok }}</span>
                            </span>
                        </TableCell>
                        <TableCell class="py-2.5 px-3 align-middle">
                            <p class="text-xs text-muted-foreground max-w-[250px] truncate" :title="item.alasan_retur">
                                {{ item.alasan_retur }}
                            </p>
                        </TableCell>
                        <TableCell class="py-2.5 px-3 align-middle text-right">
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-md text-xs font-medium bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 border border-emerald-500/20">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                SELESAI
                            </span>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
            
            <!-- PAGINATION -->
            <div v-if="returns.links?.length > 3" class="px-5 py-3 border-t border-border flex flex-col sm:flex-row items-center justify-between gap-3 bg-muted/30">
                <span class="text-xs text-muted-foreground font-medium">
                    Menampilkan {{ filteredReturns.length }} dari {{ returns.total || filteredReturns.length }} riwayat retur
                </span>
                <div class="flex items-center gap-1.5">
                    <template v-for="l in returns.links" :key="l.label">
                        <Link v-if="l.url" :href="l.url" preserve-state preserve-scroll :only="['returns', 'filters']" :class="l.active ? 'bg-emerald-600 text-white border-emerald-600 shadow-sm font-semibold' : 'bg-background border-input text-foreground hover:bg-accent'" class="h-8 min-w-[32px] px-2 flex items-center justify-center rounded-md text-xs font-medium transition-colors border" v-html="l.label" />
                        <span v-else class="h-8 min-w-[32px] px-2 flex items-center justify-center text-muted-foreground text-xs font-medium border border-input opacity-50 rounded-md" v-html="l.label"></span>
                    </template>
                </div>
            </div>
            <div v-else-if="filteredReturns && filteredReturns.length > 0" class="px-4 py-3 bg-muted/20 border-t border-border flex items-center justify-between">
                <span class="text-xs text-muted-foreground font-medium">
                    Menampilkan {{ filteredReturns.length }} riwayat retur
                </span>
            </div>
        </div>
        </div>

        <!-- TAB 2: KARANTINA & PEMUSNAHAN ED + BAP PDF -->
        <div v-if="currentTab === 'disposal'" class="space-y-6">
            <!-- 4 KPI CARDS (Bento Metric Style) -->
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
                <div class="bg-white dark:bg-card border border-rose-200 dark:border-rose-900/60 rounded-xl p-3 sm:p-3.5 shadow-2xs flex flex-col justify-between h-full">
                    <div class="flex items-center justify-between gap-1">
                        <span class="text-[9.5px] sm:text-[10px] font-bold uppercase tracking-wider text-rose-600 dark:text-rose-400 truncate">Sudah Kedaluwarsa</span>
                        <div class="w-6 h-6 rounded-full bg-rose-50 dark:bg-rose-950/50 flex items-center justify-center text-rose-600 dark:text-rose-400 shrink-0">
                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
                        </div>
                    </div>
                    <div class="my-1 truncate">
                        <span class="text-2xl sm:text-3xl font-bold tracking-tight text-rose-600 dark:text-rose-400 leading-none tabular-nums">{{ disposalStats?.expired_count || 0 }}</span>
                        <span class="text-xs sm:text-sm font-normal text-muted-foreground ml-1">Batch</span>
                    </div>
                    <p class="text-[11px] font-medium text-slate-400 dark:text-muted-foreground truncate">Otomatis diblokir dari jual/racik</p>
                </div>

                <div class="bg-white dark:bg-card border border-amber-200 dark:border-amber-900/60 rounded-xl p-3 sm:p-3.5 shadow-2xs flex flex-col justify-between h-full">
                    <div class="flex items-center justify-between gap-1">
                        <span class="text-[9.5px] sm:text-[10px] font-bold uppercase tracking-wider text-amber-600 dark:text-amber-400 truncate">Dalam Karantina</span>
                        <div class="w-6 h-6 rounded-full bg-amber-50 dark:bg-amber-950/50 flex items-center justify-center text-amber-600 dark:text-amber-400 shrink-0">
                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
                        </div>
                    </div>
                    <div class="my-1 truncate">
                        <span class="text-2xl sm:text-3xl font-bold tracking-tight text-amber-600 dark:text-amber-400 leading-none tabular-nums">{{ disposalStats?.quarantined_count || 0 }}</span>
                        <span class="text-xs sm:text-sm font-normal text-muted-foreground ml-1">Batch</span>
                    </div>
                    <p class="text-[11px] font-medium text-slate-400 dark:text-muted-foreground truncate">Siap retur PBF / dimusnahkan</p>
                </div>

                <div class="bg-white dark:bg-card border border-slate-200/80 dark:border-border rounded-xl p-3 sm:p-3.5 shadow-2xs flex flex-col justify-between h-full">
                    <div class="flex items-center justify-between gap-1">
                        <span class="text-[9.5px] sm:text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:text-muted-foreground truncate">Mendekati ED (&le; 90 Hr)</span>
                        <div class="w-6 h-6 rounded-full bg-slate-50 dark:bg-muted flex items-center justify-center text-slate-600 dark:text-muted-foreground shrink-0">
                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                        </div>
                    </div>
                    <div class="my-1 truncate">
                        <span class="text-2xl sm:text-3xl font-bold tracking-tight text-slate-900 dark:text-foreground leading-none tabular-nums">{{ disposalStats?.near_expired_count || 0 }}</span>
                        <span class="text-xs sm:text-sm font-normal text-muted-foreground ml-1">Batch</span>
                    </div>
                    <p class="text-[11px] font-medium text-slate-400 dark:text-muted-foreground truncate">Prioritas FEFO / cek retur</p>
                </div>

                <div class="bg-white dark:bg-card border border-slate-200/80 dark:border-border rounded-xl p-3 sm:p-3.5 shadow-2xs flex flex-col justify-between h-full">
                    <div class="flex items-center justify-between gap-1">
                        <span class="text-[9.5px] sm:text-[10px] font-bold uppercase tracking-wider text-emerald-600 dark:text-emerald-400 truncate">Berita Acara (BAP)</span>
                        <div class="w-6 h-6 rounded-full bg-emerald-50 dark:bg-emerald-950/50 flex items-center justify-center text-emerald-600 dark:text-emerald-400 shrink-0">
                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                        </div>
                    </div>
                    <div class="my-1 truncate">
                        <span class="text-2xl sm:text-3xl font-bold tracking-tight text-emerald-600 dark:text-emerald-400 leading-none tabular-nums">{{ disposalStats?.destroyed_count || 0 }}</span>
                        <span class="text-xs sm:text-sm font-normal text-muted-foreground ml-1">Dokumen</span>
                    </div>
                    <p class="text-[11px] font-medium text-slate-400 dark:text-muted-foreground truncate">Arsip pemusnahan resmi</p>
                </div>
            </div>

            <!-- FILTER & SEARCH BAR BATCH ED -->
            <div class="bg-white dark:bg-card border border-border rounded-xl p-3.5 flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-2.5 shadow-2xs">
                <div class="flex items-center gap-1.5 overflow-x-auto no-scrollbar">
                    <button type="button" @click="disposalFilter = 'all'" class="h-8 px-3 rounded-lg text-xs font-semibold cursor-pointer transition-colors" :class="disposalFilter === 'all' ? 'bg-slate-900 dark:bg-slate-100 text-white dark:text-slate-900' : 'bg-muted text-muted-foreground hover:text-foreground'">Semua ({{ (disposalBatches || []).length }})</button>
                    <button type="button" @click="disposalFilter = 'expired'" class="h-8 px-3 rounded-lg text-xs font-semibold cursor-pointer transition-colors" :class="disposalFilter === 'expired' ? 'bg-rose-600 text-white' : 'bg-muted text-muted-foreground hover:text-foreground'">Kedaluwarsa</button>
                    <button type="button" @click="disposalFilter = 'quarantined'" class="h-8 px-3 rounded-lg text-xs font-semibold cursor-pointer transition-colors" :class="disposalFilter === 'quarantined' ? 'bg-amber-600 text-white' : 'bg-muted text-muted-foreground hover:text-foreground'">Karantina</button>
                    <button type="button" @click="disposalFilter = 'near'" class="h-8 px-3 rounded-lg text-xs font-semibold cursor-pointer transition-colors" :class="disposalFilter === 'near' ? 'bg-blue-600 text-white' : 'bg-muted text-muted-foreground hover:text-foreground'">Mendekati ED</button>
                </div>
                <input v-model="disposalSearch" type="text" placeholder="Cari obat, bahan, batch, atau lokasi..." class="h-8 w-full sm:w-64 px-3 rounded-lg border border-input bg-background text-xs text-foreground focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring" />
            </div>

            <!-- BULK SELECTION BAR -->
            <div v-if="selectedBatchKeys.length > 0" class="p-3 rounded-xl bg-rose-50 dark:bg-rose-950/30 border border-rose-200 dark:border-rose-800 flex flex-wrap items-center justify-between gap-2">
                <span class="text-xs font-semibold text-rose-800 dark:text-rose-200">
                    {{ selectedBatchKeys.length }} batch dipilih untuk dimusnahkan dalam 1 Berita Acara (BAP)
                </span>
                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        @click="selectedBatchKeys = []"
                        class="h-8 px-3 rounded-lg border border-border bg-background text-xs font-medium text-muted-foreground hover:text-foreground cursor-pointer"
                    >
                        Batal Pilih
                    </button>
                    <button
                        type="button"
                        @click="openBulkDestroyModal"
                        class="h-8 px-3.5 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-xs font-semibold cursor-pointer shadow-2xs"
                    >
                        Musnahkan Terpilih (1 BAP)
                    </button>
                </div>
            </div>

            <!-- TABEL 1: DAFTAR BATCH ED / KARANTINA -->
            <div class="w-full overflow-x-auto rounded-lg border border-border bg-card shadow-sm">
                <div class="px-4 py-3 border-b border-border bg-muted/30 flex items-center justify-between">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-foreground">Daftar Batch Kedaluwarsa, Karantina &amp; Mendekati ED</h3>
                </div>
                <Table class="w-full min-w-[920px]">
                    <TableHeader>
                        <TableRow class="h-9 border-b border-border/60">
                            <TableHead class="w-10 py-2 px-3 text-center">
                                <input
                                    type="checkbox"
                                    :checked="isAllVisibleSelected"
                                    @change="toggleSelectAllVisible"
                                    class="rounded border-input text-rose-600 focus:ring-rose-500 w-3.5 h-3.5 cursor-pointer"
                                    title="Pilih semua baris tampil"
                                />
                            </TableHead>
                            <TableHead class="py-2 px-3 text-xs font-semibold text-muted-foreground uppercase">Item &amp; Golongan</TableHead>
                            <TableHead class="py-2 px-3 text-xs font-semibold text-muted-foreground uppercase">Lokasi</TableHead>
                            <TableHead class="py-2 px-3 text-xs font-semibold text-muted-foreground uppercase">Batch</TableHead>
                            <TableHead class="py-2 px-3 text-xs font-semibold text-muted-foreground uppercase text-center">ED / BUD</TableHead>
                            <TableHead class="py-2 px-3 text-xs font-semibold text-muted-foreground uppercase text-center">Sisa Stok</TableHead>
                            <TableHead class="py-2 px-3 text-xs font-semibold text-muted-foreground uppercase text-center">Status</TableHead>
                            <TableHead class="py-2 px-3 text-xs font-semibold text-muted-foreground uppercase text-right">Aksi Penanganan</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-if="!filteredDisposalBatches.length">
                            <TableCell colspan="8" class="py-10 text-center text-xs text-muted-foreground">
                                Tidak ada batch obat, bahan baku, atau racikan yang kedaluwarsa maupun mendekati batas ED.
                            </TableCell>
                        </TableRow>
                        <TableRow v-for="b in paginatedDisposalBatches" :key="getBatchKey(b)" class="border-b border-border/40 hover:bg-muted/30">
                            <TableCell class="py-2.5 px-3 text-center">
                                <input
                                    type="checkbox"
                                    :value="getBatchKey(b)"
                                    v-model="selectedBatchKeys"
                                    class="rounded border-input text-rose-600 focus:ring-rose-500 w-3.5 h-3.5 cursor-pointer"
                                />
                            </TableCell>
                            <TableCell class="py-2.5 px-3">
                                <div class="font-semibold text-sm text-foreground">{{ b.item_name }}</div>
                                <div class="text-[11px] text-muted-foreground flex items-center gap-1.5">
                                    <span>{{ b.item_code }}</span>
                                    <template v-if="b.classification">
                                        <span>&bull;</span>
                                        <span class="uppercase">{{ b.classification }}</span>
                                    </template>
                                </div>
                            </TableCell>
                            <TableCell class="py-2.5 px-3 text-xs text-muted-foreground">{{ b.location_label }}</TableCell>
                            <TableCell class="py-2.5 px-3 text-xs font-medium text-foreground tabular-nums">{{ b.batch_no }}</TableCell>
                            <TableCell class="py-2.5 px-3 text-center text-xs tabular-nums">
                                <div class="font-semibold" :class="b.is_expired ? 'text-rose-600 dark:text-rose-400' : 'text-amber-600 dark:text-amber-400'">
                                    {{ formatDate(b.expired_date) }}
                                </div>
                                <div class="text-[10px] text-muted-foreground">
                                    {{ b.days_left <= 0 ? `Lewat ${Math.abs(b.days_left)} hari` : `${b.days_left} hari lagi` }}
                                </div>
                            </TableCell>
                            <TableCell class="py-2.5 px-3 text-center text-sm font-semibold tabular-nums">
                                {{ parseFloat(b.stock_on_hand || 0).toLocaleString('id-ID') }} <span class="text-xs font-normal text-muted-foreground">{{ b.unit }}</span>
                            </TableCell>
                            <TableCell class="py-2.5 px-3 text-center">
                                <span v-if="b.is_quarantined" class="px-2 py-0.5 rounded text-[11px] font-bold bg-amber-100 dark:bg-amber-950/60 text-amber-800 dark:text-amber-300 border border-amber-300 dark:border-amber-800">KARANTINA</span>
                                <span v-else-if="b.is_expired" class="px-2 py-0.5 rounded text-[11px] font-bold bg-rose-100 dark:bg-rose-950/60 text-rose-700 dark:text-rose-300 border border-rose-300 dark:border-rose-800">KEDALUWARSA</span>
                                <span v-else class="px-2 py-0.5 rounded text-[11px] font-semibold bg-blue-50 dark:bg-blue-950/50 text-blue-700 dark:text-blue-300 border border-blue-200 dark:border-blue-800">MENDEKATI ED</span>
                            </TableCell>
                            <TableCell class="py-2.5 px-3 text-right">
                                <div class="inline-flex items-center gap-1.5 flex-wrap justify-end">
                                    <button
                                        v-if="b.source_type !== 'compounded_product' && !b.is_quarantined"
                                        type="button"
                                        @click="handleQuarantine(b, 'quarantine')"
                                        class="h-7 px-2.5 rounded bg-amber-500/15 hover:bg-amber-500/25 text-amber-700 dark:text-amber-300 border border-amber-500/30 text-[11px] font-semibold cursor-pointer"
                                    >
                                        Karantina
                                    </button>
                                    <button
                                        v-if="b.source_type !== 'compounded_product' && b.is_quarantined && !b.is_expired"
                                        type="button"
                                        @click="handleQuarantine(b, 'restore')"
                                        class="h-7 px-2.5 rounded bg-emerald-500/15 hover:bg-emerald-500/25 text-emerald-700 dark:text-emerald-300 border border-emerald-500/30 text-[11px] font-semibold cursor-pointer"
                                    >
                                        Pulihkan
                                    </button>
                                    <button
                                        v-if="b.incoming_stock_id && b.supplier_id"
                                        type="button"
                                        @click="openReturnFromBatch(b)"
                                        class="h-7 px-2.5 rounded bg-slate-100 dark:bg-muted hover:bg-slate-200 text-foreground border border-border text-[11px] font-semibold cursor-pointer"
                                    >
                                        Retur PBF
                                    </button>
                                    <button
                                        type="button"
                                        @click="openDestroyModal(b)"
                                        class="h-7 px-2.5 rounded bg-rose-600 hover:bg-rose-700 text-white text-[11px] font-semibold cursor-pointer"
                                    >
                                        Musnahkan (BAP)
                                    </button>
                                </div>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
                <PaginationBar
                    :current-page="disposalPage"
                    :total-pages="disposalTotalPages"
                    :total-items="filteredDisposalBatches.length"
                    :per-page="disposalPerPage"
                    item-label="batch"
                    @update:page="disposalPage = $event"
                />
            </div>

            <!-- TABEL 2: RIWAYAT BERITA ACARA PEMUSNAHAN (BAP) -->
            <div class="w-full overflow-x-auto rounded-lg border border-border bg-card shadow-sm">
                <div class="px-4 py-3 border-b border-border bg-muted/30 flex items-center justify-between">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-foreground">Riwayat Berita Acara Pemusnahan (BAP)</h3>
                </div>
                <Table class="w-full">
                    <TableHeader>
                        <TableRow class="h-9 border-b border-border/60">
                            <TableHead class="py-2 px-3 text-xs font-semibold text-muted-foreground uppercase whitespace-nowrap">No. BAP &amp; Tanggal</TableHead>
                            <TableHead class="py-2 px-3 text-xs font-semibold text-muted-foreground uppercase whitespace-nowrap">Item &amp; Batch</TableHead>
                            <TableHead class="py-2 px-3 text-xs font-semibold text-muted-foreground uppercase text-center whitespace-nowrap">Qty</TableHead>
                            <TableHead class="py-2 px-3 text-xs font-semibold text-muted-foreground uppercase whitespace-nowrap">Metode Pemusnahan</TableHead>
                            <TableHead class="py-2 px-3 text-xs font-semibold text-muted-foreground uppercase whitespace-nowrap">Pelaksana &amp; Saksi</TableHead>
                            <TableHead class="py-2 px-3 text-xs font-semibold text-muted-foreground uppercase text-right whitespace-nowrap">Dokumen BAP</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-if="!destructionLogs?.data?.length">
                            <TableCell colspan="6" class="py-10 text-center text-xs text-muted-foreground">
                                Belum ada riwayat Berita Acara Pemusnahan yang tercatat.
                            </TableCell>
                        </TableRow>
                        <TableRow v-for="log in (destructionLogs?.data || [])" :key="log.bap_number || log.id" class="border-b border-border/40 hover:bg-muted/30">
                            <TableCell class="py-2.5 px-3 align-middle whitespace-nowrap tabular-nums">
                                <div class="flex items-center gap-1.5">
                                    <span class="text-xs font-bold text-foreground">{{ log.bap_number || `BAP-${log.id}` }}</span>
                                    <span v-if="log.items_count > 1" class="px-1.5 py-0.5 rounded bg-slate-100 dark:bg-muted text-[10px] font-semibold text-foreground">{{ log.items_count }} Item</span>
                                </div>
                                <div class="text-[11px] text-muted-foreground">{{ formatDate(log.created_at) }}</div>
                            </TableCell>
                            <TableCell class="py-2.5 px-3 align-middle">
                                <div v-for="it in (log.items || [])" :key="it.id" class="mb-1 last:mb-0">
                                    <div class="text-sm font-medium text-foreground leading-snug">{{ it.item_name }}</div>
                                    <div class="text-[11px] text-muted-foreground tabular-nums">Batch: {{ it.batch_no }} &bull; ED/BUD: {{ formatDate(it.expired_date) }}</div>
                                </div>
                            </TableCell>
                            <TableCell class="py-2.5 px-3 align-middle text-center text-sm font-semibold text-rose-600 dark:text-rose-400 tabular-nums whitespace-nowrap">
                                <div v-for="it in (log.items || [])" :key="`qty-${it.id}`" class="leading-relaxed">
                                    -{{ parseFloat(it.qty_lost || 0).toLocaleString('id-ID') }} <span class="text-xs font-normal uppercase">{{ it.unit || 'Unit' }}</span>
                                </div>
                            </TableCell>
                            <TableCell class="py-2.5 px-3 align-middle text-xs text-muted-foreground max-w-[230px]">
                                <div class="font-medium text-foreground leading-snug">{{ log.destruction_method || '-' }}</div>
                                <div class="text-[11px] truncate" :title="log.reason">{{ log.reason }}</div>
                            </TableCell>
                            <TableCell class="py-2.5 px-3 align-middle text-xs whitespace-nowrap">
                                <div class="text-foreground font-medium">{{ log.user_name || '-' }}</div>
                                <div class="text-[11px] text-muted-foreground">Saksi: {{ log.witness_name || '-' }}</div>
                            </TableCell>
                            <TableCell class="py-2.5 px-3 align-middle text-right whitespace-nowrap">
                                <a
                                    :href="route('control.admin.returns.bap-pdf', log.id)"
                                    target="_blank"
                                    class="inline-flex items-center gap-1.5 h-8 px-3 rounded-md bg-slate-900 dark:bg-slate-100 text-white dark:text-slate-900 hover:opacity-90 text-xs font-semibold transition-opacity whitespace-nowrap shrink-0 shadow-2xs"
                                >
                                    <svg class="w-3.5 h-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                                    </svg>
                                    <span>Cetak PDF BAP</span>
                                </a>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
                <PaginationBar
                    mode="server"
                    :paginator="destructionLogs"
                    extra-query="tab=disposal"
                    :only="['destructionLogs', 'disposalStats']"
                    item-label="dokumen BAP"
                />
            </div>
        </div>
        </div>

    <!-- MODAL PEMUSNAHAN & BAP -->
    <Teleport to="body">
        <div v-if="showDestroyModal && destroyForm.items.length" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-background/80 backdrop-blur-sm">
            <form @submit.prevent="submitDestroy" class="w-full max-w-xl bg-card rounded-lg shadow-lg border border-border overflow-hidden flex flex-col max-h-[90vh]">
                <div class="px-6 py-4 border-b border-border bg-rose-50/50 dark:bg-rose-950/20 flex items-center justify-between">
                    <div>
                        <h3 class="text-base font-semibold text-foreground">Pemusnahan Obat &amp; Berita Acara (BAP)</h3>
                        <p class="text-xs text-muted-foreground mt-0.5">{{ destroyForm.items.length }} item / batch akan dicatat dalam 1 dokumen BAP</p>
                    </div>
                    <button type="button" @click="showDestroyModal = false" class="p-1 text-muted-foreground hover:text-foreground rounded-md">✕</button>
                </div>
                <div class="p-6 space-y-4 overflow-y-auto">
                    <div class="space-y-2 max-h-48 overflow-y-auto pr-1">
                        <div
                            v-for="(it, idx) in destroyForm.items"
                            :key="it.key"
                            class="p-2.5 rounded-lg border border-border bg-muted/30 flex items-center justify-between gap-3"
                        >
                            <div class="min-w-0 flex-1">
                                <p class="text-xs font-semibold text-foreground truncate">{{ it.item_name }}</p>
                                <p class="text-[11px] text-muted-foreground tabular-nums">Batch: {{ it.batch_no }} &bull; Maks: {{ parseFloat(it.max_qty || 0).toLocaleString('id-ID') }} {{ it.unit }}</p>
                            </div>
                            <div class="flex items-center gap-1.5 shrink-0">
                                <input
                                    type="number"
                                    step="0.01"
                                    min="0.01"
                                    :max="it.max_qty"
                                    v-model.number="it.qty_destroy"
                                    required
                                    class="w-24 h-8 px-2 rounded-md border border-input bg-background text-xs font-semibold text-center tabular-nums"
                                />
                                <span class="text-xs text-muted-foreground w-12 truncate">{{ it.unit }}</span>
                                <button
                                    v-if="destroyForm.items.length > 1"
                                    type="button"
                                    @click="removeDestroyItem(idx)"
                                    class="p-1 text-muted-foreground hover:text-rose-600 text-xs"
                                    title="Hapus dari daftar"
                                >✕</button>
                            </div>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold uppercase text-foreground mb-1">Saksi Pemusnahan</label>
                        <select v-model="destroyForm.witness_name" required class="w-full h-9 px-3 rounded-md border border-input bg-background text-sm">
                            <option value="Apoteker Kinanthi">Apoteker Kinanthi (Apt. Ika Kantiningtyas, S.Farm, CIPC)</option>
                            <option value="Kasir Kinanthi">Kasir Kinanthi</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase text-foreground mb-1">Metode Pemusnahan</label>
                        <select v-model="destroyForm.destruction_method" required class="w-full h-9 px-3 rounded-md border border-input bg-background text-sm">
                            <option value="Dibakar di Insinerator / Pihak Ketiga Berizin">Dibakar di Insinerator / Pihak Ketiga Berizin</option>
                            <option value="Dihancurkan & Ditanam sesuai SOP Limbah B3">Dihancurkan &amp; Ditanam sesuai SOP Limbah B3</option>
                            <option value="Diencerkan & Dibuang sesuai Pengolahan Limbah Cair">Diencerkan &amp; Dibuang sesuai Pengolahan Limbah Cair</option>
                            <option value="Dikeluarkan dari Kemasan & Dihancurkan">Dikeluarkan dari Kemasan &amp; Dihancurkan</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase text-foreground mb-1">Alasan Pemusnahan</label>
                        <input type="text" v-model="destroyForm.reason" required class="w-full h-9 px-3 rounded-md border border-input bg-background text-sm" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase text-foreground mb-1">Catatan Tambahan (Opsional)</label>
                        <textarea v-model="destroyForm.notes" rows="2" class="w-full p-2.5 rounded-md border border-input bg-background text-xs"></textarea>
                    </div>
                </div>
                <div class="px-6 py-4 border-t border-border flex justify-end gap-2 bg-card">
                    <button type="button" @click="showDestroyModal = false" class="h-9 px-4 rounded-md bg-secondary text-secondary-foreground text-sm font-medium">Batal</button>
                    <button type="submit" :disabled="destroyForm.processing" class="h-9 px-4 rounded-md bg-rose-600 hover:bg-rose-700 disabled:opacity-50 text-white text-sm font-medium">
                        {{ destroyForm.processing ? 'Memproses...' : `Musnahkan (${destroyForm.items.length} Item) & Buat BAP` }}
                    </button>
                </div>
            </form>
        </div>
    </Teleport>

    <!-- MODAL BUAT RETUR -->
    <Teleport to="body">
        <div v-if="showModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 sm:p-6 bg-background/80 backdrop-blur-sm animate-in fade-in duration-200">
        <form @submit.prevent="submitReturn" class="w-full max-w-lg bg-card rounded-lg shadow-lg flex flex-col max-h-[90vh] overflow-hidden border border-border animate-in zoom-in-95 duration-200">
            
            <!-- HEADER -->
            <div class="px-6 py-4 border-b border-border bg-muted/30 flex-none flex items-center justify-between">
                <div>
                    <h3 class="text-base font-semibold text-foreground">Form Retur Obat</h3>
                    <p class="text-xs text-muted-foreground mt-0.5">Kembalikan obat ke supplier (faktur)</p>
                </div>
                <button type="button" @click="showModal = false" class="p-1 text-muted-foreground hover:text-foreground hover:bg-muted rounded-md transition-colors">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
                </button>
            </div>

            <!-- BODY -->
            <div class="p-6 space-y-4 overflow-y-auto flex-1">
                
                <!-- Supplier -->
                <div>
                    <label class="block text-xs font-semibold text-foreground uppercase tracking-wider mb-1.5">Pilih Supplier</label>
                    <select v-model="selectedSupplierId" @change="form.incoming_stock_id = ''" class="w-full h-9 bg-background border border-input rounded-md px-3 text-sm text-foreground focus:ring-1 focus:ring-ring outline-none transition-colors">
                        <option value="">-- Pilih Supplier --</option>
                        <option v-for="sup in availableSuppliers" :key="sup.id" :value="sup.id">
                            {{ sup.nama_pbf }}
                        </option>
                    </select>
                </div>

                <!-- Faktur & Obat -->
                <div v-if="selectedSupplierId">
                    <label class="block text-xs font-semibold text-foreground uppercase tracking-wider mb-1.5">Pilih Faktur / Obat</label>
                    <select v-model="form.incoming_stock_id" required class="w-full h-9 bg-background border border-input rounded-md px-3 text-sm text-foreground focus:ring-1 focus:ring-ring outline-none transition-colors">
                        <option value="">-- Pilih Faktur (Batch) --</option>
                        <option v-for="st in availableStocks" :key="st.id" :value="st.id">
                            [{{ st.faktur_no }}] {{ st.medicine?.nama_obat }} - Batch {{ st.batch_no }}
                        </option>
                    </select>
                </div>

                <!-- Detail & Stok (Readonly) -->
                <div v-if="selectedStockData" class="p-4 bg-muted/40 border border-border rounded-md space-y-2">
                    <div class="flex justify-between items-center text-sm">
                        <span class="text-muted-foreground">Obat</span>
                        <span class="font-medium text-foreground">{{ selectedStockData.medicine?.nama_obat }}</span>
                    </div>
                    <div class="flex justify-between items-center text-sm">
                        <span class="text-muted-foreground">Batch / EXP</span>
                        <span class="font-medium text-foreground">{{ selectedStockData.batch_no }} / {{ formatDate(selectedStockData.expired_date) }}</span>
                    </div>
                    <div class="flex justify-between items-center text-sm pt-2 border-t border-border">
                        <span class="text-muted-foreground">Stok Tersedia (Faktur)</span>
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 bg-primary/10 text-primary rounded-md font-semibold text-xs">
                            {{ selectedStockData.qty_converted }} <span class="text-xs uppercase">{{ selectedStockData.medicine?.satuan_stok }}</span>
                        </span>
                    </div>
                </div>

                <!-- Satuan Retur -->
                <div v-if="selectedStockData">
                    <label class="block text-xs font-semibold text-foreground uppercase tracking-wider mb-1.5">Satuan Fisik Retur</label>
                    <select v-model="form.satuan_level" required class="w-full h-9 bg-background border border-input rounded-md px-3 text-sm text-foreground focus:ring-1 focus:ring-ring outline-none transition-colors">
                        <option v-if="selectedStockData.satuan_input" value="besar">{{ selectedStockData.satuan_input }} (Kemasan Terbesar)</option>
                        <option v-if="selectedStockData.mid_unit" value="menengah">{{ selectedStockData.mid_unit }} (Kemasan Menengah)</option>
                        <option v-if="selectedStockData.medicine?.satuan_stok" value="terkecil">{{ selectedStockData.medicine.satuan_stok }} (Satuan Dasar)</option>
                    </select>
                    <p class="text-xs text-muted-foreground mt-1">Pilih kemasan fisik asli yang akan dikembalikan ke supplier.</p>
                </div>

                <!-- Jumlah Retur -->
                <div v-if="selectedStockData">
                    <label class="block text-xs font-semibold text-foreground uppercase tracking-wider mb-1.5">Jumlah Retur ({{ getSelectedUnitName() }})</label>
                    <input type="number" v-model="form.qty_retur_input" required min="1" :max="maxQtyInput"
                        class="w-full h-9 bg-background border border-input rounded-md px-3 text-sm font-semibold text-foreground focus:ring-1 focus:ring-ring outline-none transition-colors" />
                    <div class="flex items-center justify-between mt-1">
                        <p class="text-xs text-muted-foreground">Maksimal retur: {{ maxQtyInput }} {{ getSelectedUnitName() }}</p>
                        <p class="text-xs font-semibold text-primary">Ekuivalen: -{{ convertedQtyToReturn }} {{ selectedStockData.medicine?.satuan_stok }}</p>
                    </div>
                    <p v-if="form.errors.qty_retur" class="text-xs text-red-500 mt-1">{{ form.errors.qty_retur }}</p>
                </div>

                <!-- Alasan -->
                <div v-if="selectedStockData">
                    <label class="block text-xs font-semibold text-foreground uppercase tracking-wider mb-1.5">Alasan Retur</label>
                    <select v-model="form.alasan_retur" required class="w-full h-9 bg-background border border-input rounded-md px-3 text-sm text-foreground focus:ring-1 focus:ring-ring outline-none transition-colors">
                        <option value="">-- Pilih Alasan --</option>
                        <option value="Kemasan Rusak">Kemasan Rusak</option>
                        <option value="Obat Rusak / Cacat">Obat Rusak / Cacat</option>
                        <option value="Mendekati Kadaluarsa (ED)">Mendekati Kadaluarsa (ED)</option>
                        <option value="Salah Kirim Barang">Salah Kirim Barang</option>
                        <option value="Lainnya">Lainnya</option>
                    </select>
                    <p v-if="form.errors.alasan_retur" class="text-xs text-red-500 mt-1">{{ form.errors.alasan_retur }}</p>
                </div>
            </div>

            <!-- FOOTER -->
            <div class="px-6 py-4 border-t border-border bg-card flex-none flex justify-end gap-2">
                <button type="button" @click="showModal = false" class="px-4 h-9 bg-secondary hover:bg-secondary/80 text-secondary-foreground text-sm font-medium rounded-md transition-colors">
                    Batal
                </button>
                <button type="submit" :disabled="form.processing || !selectedStockData" class="px-4 h-9 bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 disabled:cursor-not-allowed text-white text-sm font-medium rounded-md shadow-sm transition-colors">
                    {{ form.processing ? 'Memproses...' : 'Simpan Retur' }}
                </button>
            </div>
        </form>
        </div>
    </Teleport>
</template>
