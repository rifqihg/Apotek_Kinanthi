<script setup>
import { ref, computed } from 'vue';
import { Head, Link, useForm, router } from '@inertiajs/vue3';
import axios from 'axios';
import ControlLayout from '@/Layouts/ControlLayout.vue';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/Components/ui/alert-dialog';

defineOptions({ layout: ControlLayout });

const props = defineProps({
    counselings: {
        type: Object,
        default: () => ({ data: [], links: [] })
    },
    stats: {
        type: Object,
        default: () => ({ total: 0, this_month: 0, unique_patients: 0 })
    },
    recentPatients: {
        type: Array,
        default: () => []
    },
    filters: {
        type: Object,
        default: () => ({ search: '', start_date: '', end_date: '' })
    }
});

const search = ref(props.filters.search || '');
const startDate = ref(props.filters.start_date || '');
const endDate = ref(props.filters.end_date || '');

let searchDebounce = null;
const applyFilter = (immediate = false) => {
    if (searchDebounce) clearTimeout(searchDebounce);
    const execute = () => {
        router.get(route('control.apoteker.counselings.index'), {
            search: search.value || undefined,
            start_date: startDate.value || undefined,
            end_date: endDate.value || undefined,
            page: 1
        }, {
            only: ['counselings', 'stats', 'filters'],
            preserveState: true,
            preserveScroll: true,
            replace: true
        });
    };
    if (immediate) execute();
    else searchDebounce = setTimeout(execute, 350);
};

const clearSearch = () => {
    search.value = '';
    applyFilter(true);
};

const resetFilters = () => {
    search.value = '';
    startDate.value = '';
    endDate.value = '';
    applyFilter(true);
};

// Modal State: Create Manual with Smart Auto-Fill
const showCreateModal = ref(false);
const form = useForm({
    counseling_date: new Date().toISOString().split('T')[0],
    patient_id: '',
    prescription_id: '',
    diagnosis: '',
    medicines_summary: '',
    counseling_material: '',
    follow_up: '',
});

// Searchable Patient & Cascading Prescriptions State
const patientSearchText = ref('');
const isPatientDropdownOpen = ref(false);
const isSearchingPatients = ref(false);
const searchResultsPatients = ref([]);
const patientPrescriptions = ref([]);
const isLoadingPrescriptions = ref(false);

const openCreateModal = () => {
    form.reset();
    form.counseling_date = new Date().toISOString().split('T')[0];
    patientSearchText.value = '';
    isPatientDropdownOpen.value = false;
    searchResultsPatients.value = [];
    patientPrescriptions.value = [];
    form.clearErrors();
    showCreateModal.value = true;
};

// Daftar Pasien: gunakan search results jika sedang mengetik, atau recentPatients
const availablePatients = computed(() => {
    if (searchResultsPatients.value.length > 0) {
        return searchResultsPatients.value;
    }
    const q = patientSearchText.value.toLowerCase().trim();
    if (!q) return props.recentPatients;
    return props.recentPatients.filter(p => p.name?.toLowerCase().includes(q));
});

let patientDebounce = null;
const onPatientSearchInput = () => {
    isPatientDropdownOpen.value = true;
    const q = patientSearchText.value.trim();
    if (!q) {
        searchResultsPatients.value = [];
        return;
    }

    if (patientDebounce) clearTimeout(patientDebounce);
    patientDebounce = setTimeout(async () => {
        isSearchingPatients.value = true;
        try {
            const { data } = await axios.get(route('control.apoteker.prescriptions.search-patients'), {
                params: { q }
            });
            searchResultsPatients.value = data || [];
        } catch (e) {
            console.error('Gagal mencari pasien:', e);
        } finally {
            isSearchingPatients.value = false;
        }
    }, 250);
};

const selectPatient = async (patient) => {
    form.patient_id = patient.id;
    patientSearchText.value = patient.name;
    isPatientDropdownOpen.value = false;
    form.prescription_id = '';
    patientPrescriptions.value = [];

    // Ambil riwayat resep khusus pasien ini secara instan & on-demand
    isLoadingPrescriptions.value = true;
    try {
        const { data } = await axios.get(route('control.apoteker.prescriptions.patient-history'), {
            params: { patient_id: patient.id }
        });
        patientPrescriptions.value = data.prescriptions || [];
        
        // Jika pasien memiliki resep, otomatis tawarkan & pilih resep terbarunya
        if (patientPrescriptions.value.length > 0) {
            selectPrescription(patientPrescriptions.value[0].id);
        }
    } catch (e) {
        console.error('Gagal mengambil resep pasien:', e);
    } finally {
        isLoadingPrescriptions.value = false;
    }
};

const clearPatientSelection = () => {
    form.patient_id = '';
    patientSearchText.value = '';
    form.prescription_id = '';
    patientPrescriptions.value = [];
    searchResultsPatients.value = [];
    form.diagnosis = '';
    form.medicines_summary = '';
};

const onPrescriptionChange = (event) => {
    const rxId = event.target.value;
    selectPrescription(rxId);
};

const selectPrescription = (rxId) => {
    form.prescription_id = rxId || '';
    if (!rxId) {
        return; // Swamedikasi dipilih: biarkan teks tetap dapat diedit bebas
    }
    const rx = patientPrescriptions.value.find(p => p.id == rxId);
    if (!rx) return;

    // 1. Tarik Diagnosis dari telaah klinis atau catatan resep pasien
    form.diagnosis = rx.screening_notes || rx.notes || '';

    // 2. Tarik Daftar Obat dari item resep secara terformat (Bullet Point Standar Farmasi Klinis)
    if (rx.prescription_items && rx.prescription_items.length > 0) {
        form.medicines_summary = rx.prescription_items.map(item => {
            const name = item.medicine?.nama_obat || item.compounded_product?.nama_produk || item.custom_formula_name || 'Obat';
            const qty = Number(item.quantity) || 1;
            const unit = item.unit || 'Pcs';
            const usage = item.usage_instructions ? ` — ${item.usage_instructions}` : '';
            return `• ${name} (${qty} ${unit})${usage}`;
        }).join('\n');
    }

    // 3. Saran materi konseling dari telaah jika ada
    if (rx.screening_notes && !form.counseling_material) {
        form.counseling_material = `[Telaah Klinis: ${rx.screening_notes}]\n`;
    }
};

const submitCreate = () => {
    form.post(route('control.apoteker.counselings.store'), {
        preserveScroll: true,
        onSuccess: () => {
            showCreateModal.value = false;
            form.reset();
            clearPatientSelection();
        }
    });
};

// Modal State: Detail View
const selectedCounseling = ref(null);
const showDetailModal = ref(false);

const openDetail = (item) => {
    selectedCounseling.value = item;
    showDetailModal.value = true;
};

const isDeleteDialogOpen = ref(false);
const deleteTarget = ref(null);

const destroyCounseling = (item) => {
    deleteTarget.value = item;
    isDeleteDialogOpen.value = true;
};

const confirmDestroyCounseling = () => {
    const item = deleteTarget.value;
    isDeleteDialogOpen.value = false;
    if (!item) return;
    router.delete(route('control.apoteker.counselings.destroy', item.id), {
        preserveScroll: true
    });
};

const printRegister = () => {
    window.print();
};

const formatDate = (dateStr) => {
    if (!dateStr) return '-';
    return new Date(dateStr).toLocaleDateString('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric'
    });
};

const currentDateFormatted = computed(() => {
    return new Intl.DateTimeFormat('id-ID', {
        day: '2-digit',
        month: 'long',
        year: 'numeric'
    }).format(new Date());
});
</script>

<template>
    <Head title="Buku Register Konseling Pasien" />

    <!-- PRINT-ONLY HEADER (Khusus mode cetak fisik, tidak memicu margin space-y pada layar) -->
    <div class="hidden print:block mb-4 border-b-2 border-slate-900 pb-3">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-xl font-bold text-slate-900 tracking-tight uppercase">Form Konseling Pasien</h1>
                <p class="text-xs text-slate-700">Apotek Kinanthi — Pelayanan Farmasi Klinis (Permenkes RI No. 73/2016)</p>
            </div>
            <div class="text-right text-xs text-slate-700">
                <p>Dicetak Pada: <strong>{{ currentDateFormatted }}</strong></p>
                <p v-if="startDate || endDate">Periode: {{ formatDate(startDate) }} s/d {{ formatDate(endDate) }}</p>
            </div>
        </div>
    </div>

    <div class="space-y-4 sm:space-y-5">
        <!-- ═══ LAYER 1: UNIFIED FILTER & ACTION BAR (Full Width) ═══ -->
        <div class="bg-card rounded-lg border border-border p-4 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-4 print:hidden">
            <!-- Sisi Kiri: Filter Rentang Waktu Standar -->
            <div class="flex items-center gap-2.5 flex-wrap">
                <span class="text-xs font-semibold text-muted-foreground uppercase tracking-wider shrink-0 flex items-center gap-1.5">
                    <svg class="w-4 h-4 text-muted-foreground shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                    </svg>
                    Rentang Waktu:
                </span>
                <div class="flex items-center gap-2">
                    <input 
                        type="date" 
                        v-model="startDate" 
                        @change="applyFilter(true)"
                        class="h-9.5 px-3 rounded-md border border-input bg-background text-sm font-medium text-foreground focus:outline-none focus:ring-1 focus:ring-emerald-500 transition-colors cursor-pointer" 
                        title="Dari Tanggal"
                    />
                    <span class="text-sm text-muted-foreground font-semibold">-</span>
                    <input 
                        type="date" 
                        v-model="endDate" 
                        @change="applyFilter(true)"
                        class="h-9.5 px-3 rounded-md border border-input bg-background text-sm font-medium text-foreground focus:outline-none focus:ring-1 focus:ring-emerald-500 transition-colors cursor-pointer" 
                        title="Sampai Tanggal"
                    />
                    <button 
                        v-if="startDate || endDate"
                        type="button" 
                        @click="startDate = ''; endDate = ''; applyFilter(true)" 
                        class="h-9 px-2.5 text-xs text-muted-foreground hover:text-foreground hover:bg-muted rounded-md transition-colors cursor-pointer ml-0.5"
                        title="Reset filter tanggal"
                    >
                        Reset
                    </button>
                </div>
            </div>

            <!-- Sisi Kanan: Tombol Cetak Register & Catat Konseling -->
            <div class="flex items-center gap-2.5 shrink-0">
                <button 
                    type="button" 
                    @click="printRegister" 
                    class="inline-flex items-center gap-2 px-3.5 py-2 bg-background hover:bg-muted active:scale-[0.98] text-foreground border border-border text-sm font-medium rounded-md transition-colors shadow-sm cursor-pointer whitespace-nowrap"
                    title="Cetak Buku Register Konseling Pasien (Landscape)"
                >
                    <svg class="w-4 h-4 text-muted-foreground shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                    </svg>
                    <span>Cetak Register</span>
                </button>

                <button 
                    type="button" 
                    @click="openCreateModal" 
                    class="inline-flex items-center gap-2 px-3.5 py-2 bg-emerald-600 hover:bg-emerald-700 active:scale-[0.98] text-white text-sm font-semibold rounded-md transition-colors shadow-sm cursor-pointer whitespace-nowrap"
                    title="Catat Sesi Konseling Pasien Baru"
                >
                    <svg class="w-4 h-4 text-white shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4" />
                    </svg>
                    <span>Catat Konseling</span>
                </button>
            </div>
        </div>

        <!-- ═══ LAYER 2: 3 STAT KPI CARDS (Proporsional, Grid 3 Kolom) ═══ -->
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 print:hidden">
            <!-- Card 1: Total Sesi Konseling -->
            <div class="bg-card p-5 rounded-lg border border-border shadow-sm flex flex-col justify-center">
                <p class="text-xs font-semibold text-muted-foreground uppercase tracking-wider mb-2">Total Sesi Konseling</p>
                <p class="text-2xl sm:text-3xl font-bold tracking-tight text-foreground tabular-nums">
                    {{ stats.total }} <span class="text-sm font-medium text-muted-foreground">Sesi</span>
                </p>
                <p class="text-[11px] text-muted-foreground mt-1">Tercatat di register resmi</p>
            </div>

            <!-- Card 2: Konseling Bulan Ini -->
            <div class="bg-card p-5 rounded-lg border border-emerald-200/60 dark:border-emerald-800/40 bg-emerald-50/20 dark:bg-emerald-950/10 shadow-sm flex flex-col justify-center">
                <p class="text-xs font-semibold text-emerald-700 dark:text-emerald-400 uppercase tracking-wider mb-2">Sesi Bulan Ini</p>
                <p class="text-2xl sm:text-3xl font-bold tracking-tight text-emerald-600 dark:text-emerald-400 tabular-nums">
                    {{ stats.this_month }} <span class="text-sm font-medium text-emerald-600/70 dark:text-emerald-400/70">Sesi</span>
                </p>
                <p class="text-[11px] text-muted-foreground mt-1">Periode aktif bulan berjalan</p>
            </div>

            <!-- Card 3: Pasien Teredukasi -->
            <div class="bg-card p-5 rounded-lg border border-border shadow-sm flex flex-col justify-center">
                <p class="text-xs font-semibold text-muted-foreground uppercase tracking-wider mb-2">Pasien Teredukasi</p>
                <p class="text-2xl sm:text-3xl font-bold tracking-tight text-foreground tabular-nums">
                    {{ stats.unique_patients }} <span class="text-sm font-medium text-muted-foreground">Orang</span>
                </p>
                <p class="text-[11px] text-muted-foreground mt-1">Pasien unik menerima konseling</p>
            </div>
        </div>

        <!-- ═══ LAYER 3: SEARCH BAR & TABEL REGISTER ═══ -->
        <div class="space-y-3.5 print:space-y-0">
            <!-- Search Bar Standar Penuh -->
            <div class="relative w-full print:hidden">
                <svg class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-muted-foreground pointer-events-none" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                </svg>
                <input 
                    type="text" 
                    v-model="search" 
                    @input="applyFilter(false)" 
                    @keydown.enter="applyFilter(true)" 
                    placeholder="Cari nama pasien, nomor resep dokter, diagnosis, obat, atau materi..." 
                    class="w-full h-10 pl-10 pr-9 bg-card border border-border rounded-lg text-sm font-medium text-foreground placeholder-muted-foreground focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-emerald-500 shadow-2xs transition-all" 
                />
                <div class="absolute right-2.5 top-1/2 -translate-y-1/2 flex items-center">
                    <button 
                        v-if="search" 
                        type="button" 
                        @click="clearSearch" 
                        class="p-1 text-muted-foreground hover:text-foreground rounded-full hover:bg-muted transition-colors cursor-pointer" 
                        title="Hapus pencarian"
                    >
                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>
            </div>

        <!-- TABLE SECTION (PERSIS SESUAI KOLOM BINDER FISIK, 100% FIT SCREEN & LANDSCAPE PRINT) -->
        <div class="bg-card border border-border rounded-lg shadow-sm overflow-hidden print:border-none print:shadow-none print:overflow-visible">
            <div class="overflow-x-auto print:overflow-visible">
                <Table class="w-full table-fixed print:w-full">
                    <TableHeader>
                        <TableRow class="h-10 border-b border-border/80 bg-muted/30 print:border-slate-800">
                            <TableHead class="hidden print:table-cell w-[4%] py-2.5 px-1.5 text-center text-xs font-bold text-muted-foreground uppercase tracking-wider whitespace-nowrap print:text-black">No</TableHead>
                            <TableHead class="w-[8%] print:w-[8%] py-2.5 px-2.5 text-center text-xs font-semibold text-muted-foreground uppercase tracking-wider whitespace-nowrap print:text-black">Tgl</TableHead>
                            <TableHead class="w-[12%] print:w-[12%] py-2.5 px-3 text-left text-xs font-semibold text-muted-foreground uppercase tracking-wider whitespace-nowrap print:text-black">Nama Pasien</TableHead>
                            <TableHead class="w-[11%] print:w-[11%] py-2.5 px-2.5 text-left text-xs font-semibold text-muted-foreground uppercase tracking-wider whitespace-nowrap print:text-black">Nomor Resep</TableHead>
                            <TableHead class="w-[10%] print:w-[10%] py-2.5 px-2.5 text-left text-xs font-semibold text-muted-foreground uppercase tracking-wider whitespace-nowrap print:text-black">Diagnosis</TableHead>
                            <TableHead class="w-[16%] print:w-[17%] py-2.5 px-3 text-left text-xs font-semibold text-muted-foreground uppercase tracking-wider print:text-black">Obat yang Diberikan</TableHead>
                            <TableHead class="w-[18%] print:w-[20%] py-2.5 px-3 text-left text-xs font-semibold text-muted-foreground uppercase tracking-wider print:text-black">Materi Konseling</TableHead>
                            <TableHead class="w-[10%] print:w-[10%] py-2.5 px-2.5 text-left text-xs font-semibold text-muted-foreground uppercase tracking-wider print:text-black">Tindak Lanjut</TableHead>
                            <TableHead class="w-[10%] print:w-[8%] py-2.5 px-2.5 text-center text-xs font-semibold text-muted-foreground uppercase tracking-wider whitespace-nowrap print:text-black">Nama Apoteker</TableHead>
                            <TableHead class="w-[5%] py-2.5 px-1.5 text-center text-xs font-semibold text-muted-foreground uppercase tracking-wider whitespace-nowrap print:hidden">Aksi</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-if="!counselings.data || !counselings.data.length">
                            <TableCell colspan="9" class="py-12 px-3 text-center">
                                <div class="max-w-xs mx-auto text-center space-y-2">
                                    <svg class="w-10 h-10 mx-auto text-muted-foreground/60" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" />
                                    </svg>
                                    <p class="text-sm font-medium text-foreground">Belum ada catatan konseling</p>
                                    <p class="text-xs text-muted-foreground">Catat sesi konseling melalui tombol di atas atau langsung dari halaman detail resep.</p>
                                </div>
                            </TableCell>
                        </TableRow>

                        <template v-for="(item, index) in counselings.data" :key="item.id">
                            <TableRow class="border-b border-border/40 hover:bg-muted/30 transition-colors print:border-slate-800">
                                <!-- No (Print Only) -->
                                <TableCell class="hidden print:table-cell py-2.5 px-2 align-top text-center text-muted-foreground text-xs font-medium tabular-nums print:text-black">
                                    {{ (counselings.current_page - 1) * counselings.per_page + index + 1 }}
                                </TableCell>

                                <!-- Tgl -->
                                <TableCell class="py-2.5 px-2.5 align-top text-center text-xs font-medium text-foreground whitespace-nowrap print:text-black">
                                    {{ formatDate(item.counseling_date) }}
                                </TableCell>

                                <!-- Nama Pasien -->
                                <TableCell class="py-2.5 px-3 align-top text-xs font-semibold text-foreground print:text-black">
                                    <div class="truncate" :title="item.patient?.name">
                                        {{ item.patient?.name || '-' }}
                                    </div>
                                    <p v-if="item.patient?.phone" class="text-[10px] font-normal text-muted-foreground truncate print:hidden">{{ item.patient.phone }}</p>
                                </TableCell>

                                <!-- Nomor Resep -->
                                <TableCell class="py-2.5 px-2.5 align-top text-xs font-mono text-muted-foreground print:text-black">
                                    <template v-if="item.prescription">
                                        <Link 
                                            :href="route('control.apoteker.prescriptions.show', item.prescription.id)" 
                                            class="text-primary hover:underline font-semibold text-[11px] truncate block print:text-black print:no-underline"
                                            :title="item.prescription.prescription_number"
                                        >
                                            {{ item.prescription.prescription_number }}
                                        </Link>
                                    </template>
                                    <template v-else>
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-medium bg-muted text-muted-foreground border border-border/60">
                                            Swamedikasi
                                        </span>
                                    </template>
                                </TableCell>

                                <!-- Diagnosis -->
                                <TableCell class="py-2.5 px-2.5 align-top text-xs font-medium text-foreground print:text-black">
                                    <div class="line-clamp-2" :title="item.diagnosis">
                                        {{ item.diagnosis || '-' }}
                                    </div>
                                </TableCell>

                                <!-- Obat yang Diberikan -->
                                <TableCell class="py-2.5 px-3 align-top text-xs text-foreground leading-relaxed print:text-black">
                                    <div class="line-clamp-2 cursor-pointer hover:text-primary transition-colors" @click="openDetail(item)" :title="item.medicines_summary">
                                        {{ item.medicines_summary }}
                                    </div>
                                </TableCell>

                                <!-- Materi Konseling -->
                                <TableCell class="py-2.5 px-3 align-top text-xs text-foreground leading-relaxed print:text-black">
                                    <div class="line-clamp-2 cursor-pointer hover:text-primary transition-colors" @click="openDetail(item)" :title="item.counseling_material">
                                        {{ item.counseling_material }}
                                    </div>
                                </TableCell>

                                <!-- Tindak Lanjut -->
                                <TableCell class="py-2.5 px-2.5 align-top text-xs text-muted-foreground leading-relaxed print:text-black">
                                    <div class="line-clamp-2" :title="item.follow_up">
                                        {{ item.follow_up || '-' }}
                                    </div>
                                </TableCell>

                                <!-- Nama Apoteker -->
                                <TableCell class="py-2.5 px-2.5 align-top text-center text-xs font-medium text-foreground print:text-black">
                                    <div class="truncate text-[11px]" :title="item.pharmacist?.name">
                                        {{ item.pharmacist?.name || '-' }}
                                    </div>
                                </TableCell>

                                <!-- Aksi (Screen Only) -->
                                <TableCell class="py-2.5 px-1.5 align-top text-center whitespace-nowrap print:hidden">
                                    <div class="flex items-center justify-center gap-1">
                                        <button 
                                            type="button" 
                                            @click="openDetail(item)" 
                                            class="p-1 text-muted-foreground hover:text-foreground hover:bg-muted rounded transition-colors cursor-pointer"
                                            title="Lihat Detail Lengkap"
                                        >
                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                            </svg>
                                        </button>
                                        <button 
                                            type="button" 
                                            @click="destroyCounseling(item)" 
                                            class="p-1 text-muted-foreground hover:text-destructive hover:bg-destructive/10 rounded transition-colors cursor-pointer"
                                            title="Hapus Catatan"
                                        >
                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                            </svg>
                                        </button>
                                    </div>
                                </TableCell>
                            </TableRow>
                        </template>
                    </TableBody>
                </Table>
            </div>

            <!-- PAGINATION (SCREEN ONLY) -->
            <div v-if="counselings.data && counselings.data.length > 0" class="px-4 sm:px-6 py-3.5 bg-muted/20 border-t border-border flex flex-col sm:flex-row items-center justify-between gap-3 print:hidden">
                <span class="text-xs font-medium text-muted-foreground text-center sm:text-left">
                    Menampilkan {{ (counselings.current_page - 1) * counselings.per_page + 1 }} - 
                    {{ Math.min(counselings.current_page * counselings.per_page, counselings.total) }} dari {{ counselings.total }} sesi konseling
                </span>
                
                <div class="flex items-center gap-1 overflow-x-auto max-w-full">
                    <template v-for="(link, i) in counselings.links" :key="i">
                        <Link 
                            v-if="link.url"
                            :href="link.url"
                            :only="['counselings', 'filters']"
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

        <!-- MODAL: CATAT KONSELING MANUAL -->
        <Teleport to="body">
            <div v-if="showCreateModal" class="fixed inset-0 z-50 flex items-center justify-center p-4">
                <div class="absolute inset-0 bg-slate-900/60 dark:bg-slate-950/80 backdrop-blur-xs transition-opacity" @click="showCreateModal = false"></div>
                <div class="relative bg-card border border-border rounded-xl shadow-2xl w-full max-w-2xl overflow-hidden animate-in fade-in zoom-in-95 duration-200 z-10" @click.stop>
                <div class="px-5 py-4 border-b border-border flex items-center justify-between bg-muted/30">
                    <div>
                        <h2 class="text-base font-bold text-foreground">Catat Konseling Pasien</h2>
                        <p class="text-xs text-muted-foreground">Formulir Pelayanan Farmasi Klinis Apoteker</p>
                    </div>
                    <button type="button" @click="showCreateModal = false" class="text-muted-foreground hover:text-foreground p-1">✕</button>
                </div>

                <form @submit.prevent="submitCreate" class="p-5 space-y-4 max-h-[80vh] overflow-y-auto">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <!-- Tanggal Konseling -->
                        <div>
                            <label class="block text-xs font-semibold text-foreground mb-1">Tanggal Konseling <span class="text-destructive">*</span></label>
                            <input 
                                type="date" 
                                v-model="form.counseling_date" 
                                required
                                class="w-full h-9 px-3 bg-muted/20 border border-border rounded-lg text-xs text-foreground focus:outline-none focus:ring-1 focus:ring-emerald-500"
                            />
                            <p v-if="form.errors.counseling_date" class="text-destructive text-[11px] mt-1">{{ form.errors.counseling_date }}</p>
                        </div>

                        <!-- Nomor Resep Dokter (Cascading Otomatis berdasarkan Pasien) -->
                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <label class="block text-xs font-semibold text-foreground">Nomor Resep Dokter</label>
                                <span v-if="isLoadingPrescriptions" class="text-[10px] text-emerald-600 animate-pulse font-medium">Memuat resep...</span>
                            </div>
                            <select 
                                v-model="form.prescription_id" 
                                @change="onPrescriptionChange"
                                :disabled="!form.patient_id"
                                class="w-full h-9 px-3 bg-muted/20 border border-border rounded-lg text-xs text-foreground focus:outline-none focus:ring-1 focus:ring-emerald-500 disabled:opacity-50 disabled:cursor-not-allowed"
                            >
                                <option v-if="!form.patient_id" value="">Pilih pasien terlebih dahulu...</option>
                                <template v-else>
                                    <option value="">Tanpa Resep (Swamedikasi)</option>
                                    <option v-for="rx in patientPrescriptions" :key="rx.id" :value="rx.id">
                                        {{ rx.prescription_number }} ({{ formatDate(rx.prescription_date) }})
                                    </option>
                                </template>
                            </select>
                            <p v-if="form.patient_id && patientPrescriptions.length === 0 && !isLoadingPrescriptions" class="text-[10px] text-muted-foreground mt-1">
                                Pasien ini belum memiliki resep (pilih Swamedikasi).
                            </p>
                        </div>

                        <!-- Nama Pasien (Searchable Combobox / Ketik & Cari) -->
                        <div class="sm:col-span-2 relative">
                            <label class="block text-xs font-semibold text-foreground mb-1">Nama Pasien <span class="text-destructive">*</span></label>
                            <div class="relative">
                                <input 
                                    type="text" 
                                    v-model="patientSearchText" 
                                    @input="onPatientSearchInput"
                                    @focus="isPatientDropdownOpen = true"
                                    placeholder="Ketik nama pasien untuk mencari (cth: Kodir, Budi)..." 
                                    class="w-full h-9 pl-3 pr-8 bg-muted/20 border border-border rounded-lg text-xs text-foreground placeholder-muted-foreground focus:outline-none focus:ring-1 focus:ring-emerald-500"
                                />
                                <div class="absolute right-2.5 top-1/2 -translate-y-1/2 flex items-center">
                                    <button 
                                        v-if="form.patient_id || patientSearchText" 
                                        type="button" 
                                        @click="clearPatientSelection" 
                                        class="p-1 text-muted-foreground hover:text-foreground rounded-full hover:bg-muted transition-colors cursor-pointer text-xs"
                                        title="Hapus pilihan pasien"
                                    >
                                        ✕
                                    </button>
                                </div>
                            </div>
                            <p v-if="form.errors.patient_id" class="text-destructive text-[11px] mt-1">{{ form.errors.patient_id }}</p>

                            <!-- Dropdown List Hasil Pencarian Pasien -->
                            <div 
                                v-if="isPatientDropdownOpen"
                                class="absolute left-0 right-0 top-full mt-1 bg-card border border-border rounded-lg shadow-lg z-50 max-h-48 overflow-y-auto"
                            >
                                <div v-if="isSearchingPatients" class="p-2 text-center text-xs text-muted-foreground">
                                    Mencari data pasien...
                                </div>
                                <div v-else-if="availablePatients.length === 0" class="p-2 text-center text-xs text-muted-foreground">
                                    Pasien tidak ditemukan.
                                </div>
                                <button
                                    v-else
                                    type="button"
                                    v-for="p in availablePatients"
                                    :key="p.id"
                                    @click="selectPatient(p)"
                                    class="w-full text-left px-3 py-2 text-xs hover:bg-muted flex items-center justify-between transition-colors border-b border-border/40 last:border-b-0 cursor-pointer"
                                >
                                    <span class="font-semibold text-foreground">{{ p.name }}</span>
                                    <span v-if="p.phone" class="text-muted-foreground text-[10px]">{{ p.phone }}</span>
                                </button>
                            </div>
                        </div>

                        <!-- Diagnosis / Indikasi Medis (Auto-Filled dari Resep atau Manual) -->
                        <div class="sm:col-span-2">
                            <div class="flex items-center justify-between mb-1">
                                <label class="block text-xs font-semibold text-foreground">Diagnosis / Indikasi Medis</label>
                                <span v-if="form.prescription_id && form.diagnosis" class="text-[10px] text-emerald-600 dark:text-emerald-400 font-medium">
                                    ✓ Ditarik dari telaah/catatan resep
                                </span>
                            </div>
                            <input 
                                type="text" 
                                v-model="form.diagnosis" 
                                placeholder="Misal: Hipertensi Stage 1, Diabetes Melitus Tipe 2, ISPA"
                                class="w-full h-9 px-3 bg-muted/20 border border-border rounded-lg text-xs text-foreground focus:outline-none focus:ring-1 focus:ring-emerald-500"
                            />
                        </div>

                        <!-- Obat yang Diberikan (Auto-Filled dari Resep atau Manual) -->
                        <div class="sm:col-span-2">
                            <div class="flex items-center justify-between mb-1">
                                <label class="block text-xs font-semibold text-foreground">Obat yang Diberikan <span class="text-destructive">*</span></label>
                                <span v-if="form.prescription_id && form.medicines_summary" class="text-[10px] text-emerald-600 dark:text-emerald-400 font-medium">
                                    ✓ Ditarik otomatis dari resep
                                </span>
                            </div>
                            <textarea 
                                v-model="form.medicines_summary" 
                                rows="3" 
                                required
                                spellcheck="false"
                                placeholder="Daftar obat, dosis, dan jumlah yang diserahkan ke pasien..."
                                class="w-full p-2.5 bg-muted/20 border border-border rounded-lg text-xs font-sans text-foreground focus:outline-none focus:ring-1 focus:ring-emerald-500"
                            ></textarea>
                            <p v-if="form.errors.medicines_summary" class="text-destructive text-[11px] mt-1">{{ form.errors.medicines_summary }}</p>
                        </div>

                        <!-- Materi Konseling -->
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-semibold text-foreground mb-1">Materi Konseling <span class="text-destructive">*</span></label>
                            <textarea 
                                v-model="form.counseling_material" 
                                rows="3" 
                                required
                                spellcheck="false"
                                placeholder="Poin penting: cara pakai obat, waktu minum, efek samping, pantangan, dan penyimpanan..."
                                class="w-full p-2.5 bg-muted/20 border border-border rounded-lg text-xs font-sans text-foreground focus:outline-none focus:ring-1 focus:ring-emerald-500"
                            ></textarea>
                            <p v-if="form.errors.counseling_material" class="text-destructive text-[11px] mt-1">{{ form.errors.counseling_material }}</p>
                        </div>

                        <!-- Tindak Lanjut -->
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-semibold text-foreground mb-1">Tindak Lanjut (Follow Up)</label>
                            <textarea 
                                v-model="form.follow_up" 
                                rows="2" 
                                spellcheck="false"
                                placeholder="Rencana monitoring kepatuhan, jadwal kontrol tensi/gula darah, rujukan ulang..."
                                class="w-full p-2.5 bg-muted/20 border border-border rounded-lg text-xs font-sans text-foreground focus:outline-none focus:ring-1 focus:ring-emerald-500"
                            ></textarea>
                        </div>
                    </div>

                    <div class="pt-3 border-t border-border flex items-center justify-end gap-2">
                        <button 
                            type="button" 
                            @click="showCreateModal = false" 
                            class="h-9 px-4 text-xs font-medium text-muted-foreground hover:bg-muted rounded-lg transition-colors cursor-pointer"
                        >
                            Batal
                        </button>
                        <button 
                            type="submit" 
                            :disabled="form.processing"
                            class="h-9 px-4 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold rounded-lg shadow-sm transition-all disabled:opacity-50 cursor-pointer"
                        >
                            {{ form.processing ? 'Menyimpan...' : 'Simpan Catatan Konseling' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </Teleport>

    <!-- MODAL: DETAIL KONSELING -->
    <Teleport to="body">
        <div v-if="showDetailModal && selectedCounseling" class="fixed inset-0 z-50 flex items-center justify-center p-4">
            <div class="absolute inset-0 bg-slate-900/60 dark:bg-slate-950/80 backdrop-blur-xs transition-opacity" @click="showDetailModal = false"></div>
            <div class="relative bg-card border border-border rounded-xl shadow-2xl w-full max-w-lg overflow-hidden animate-in fade-in zoom-in-95 duration-200 z-10" @click.stop>
                <div class="px-5 py-4 border-b border-border flex items-center justify-between bg-muted/30">
                    <div>
                        <h2 class="text-base font-bold text-foreground">Detail Konseling Pasien</h2>
                        <p class="text-xs text-muted-foreground">{{ formatDate(selectedCounseling.counseling_date) }}</p>
                    </div>
                    <button type="button" @click="showDetailModal = false" class="text-muted-foreground hover:text-foreground p-1 rounded-md hover:bg-muted/80 transition-colors cursor-pointer" title="Tutup">✕</button>
                </div>

                <div class="p-5 space-y-4 max-h-[75vh] overflow-y-auto text-xs">
                    <div class="grid grid-cols-2 gap-3 pb-3 border-b border-border/60">
                        <div>
                            <span class="text-muted-foreground font-semibold uppercase tracking-wider text-[10px]">Nama Pasien</span>
                            <p class="text-sm font-bold text-foreground mt-0.5">{{ selectedCounseling.patient?.name }}</p>
                            <p v-if="selectedCounseling.patient?.phone" class="text-muted-foreground">{{ selectedCounseling.patient.phone }}</p>
                        </div>
                        <div>
                            <span class="text-muted-foreground font-semibold uppercase tracking-wider text-[10px]">Nomor Resep</span>
                            <p class="text-sm font-mono font-medium text-foreground mt-0.5">
                                {{ selectedCounseling.prescription?.prescription_number || 'Swamedikasi (Non-Resep)' }}
                            </p>
                        </div>
                    </div>

                    <div>
                        <span class="text-muted-foreground font-semibold uppercase tracking-wider text-[10px]">Diagnosis</span>
                        <p class="font-medium text-foreground mt-0.5">{{ selectedCounseling.diagnosis || '-' }}</p>
                    </div>

                    <div>
                        <span class="text-muted-foreground font-semibold uppercase tracking-wider text-[10px]">Obat yang Diberikan</span>
                        <div class="mt-1 p-2.5 bg-muted/30 border border-border rounded-lg text-foreground whitespace-pre-line leading-relaxed">
                            {{ selectedCounseling.medicines_summary }}
                        </div>
                    </div>

                    <div>
                        <span class="text-muted-foreground font-semibold uppercase tracking-wider text-[10px]">Materi Konseling</span>
                        <div class="mt-1 p-2.5 bg-muted/30 border border-border rounded-lg text-foreground whitespace-pre-line leading-relaxed">
                            {{ selectedCounseling.counseling_material }}
                        </div>
                    </div>

                    <div>
                        <span class="text-muted-foreground font-semibold uppercase tracking-wider text-[10px]">Tindak Lanjut</span>
                        <p class="text-foreground mt-0.5 leading-relaxed">{{ selectedCounseling.follow_up || '-' }}</p>
                    </div>

                    <div class="pt-3 border-t border-border flex items-center justify-between">
                        <span class="text-muted-foreground">Apoteker: <strong class="text-foreground">{{ selectedCounseling.pharmacist?.name || '-' }}</strong></span>
                        <button 
                            type="button" 
                            @click="showDetailModal = false" 
                            class="h-8 px-3 bg-muted hover:bg-muted/80 text-foreground text-xs font-medium rounded-md transition-colors cursor-pointer"
                        >
                            Tutup
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </Teleport>

    <AlertDialog v-model:open="isDeleteDialogOpen">
        <AlertDialogContent class="sm:max-w-[420px] rounded-xl">
            <AlertDialogHeader>
                <AlertDialogTitle>Hapus Catatan Konseling?</AlertDialogTitle>
                <AlertDialogDescription>
                    Hapus catatan konseling untuk pasien "{{ deleteTarget?.patient?.name }}" tanggal {{ deleteTarget?.counseling_date }}?
                </AlertDialogDescription>
            </AlertDialogHeader>
            <AlertDialogFooter class="gap-2 sm:gap-0">
                <AlertDialogCancel class="rounded-lg">Batal</AlertDialogCancel>
                <AlertDialogAction class="bg-destructive hover:bg-destructive/90 text-white rounded-lg" @click="confirmDestroyCounseling">
                    Ya, Hapus
                </AlertDialogAction>
            </AlertDialogFooter>
        </AlertDialogContent>
    </AlertDialog>
    </div>
</template>

<style>
/* ─── STYLING CETAK REGISTER RESMI APOTEK (LANDSCAPE, ANTI-SCROLLBAR, FULL TEXT) ─── */
@media print {
    @page {
        size: landscape;
        margin: 0.8cm 1cm;
    }

    /* Hilangkan background gelap & buka seluruh pembatas scroll */
    html, body {
        background: #fff !important;
        color: #000 !important;
        margin: 0 !important;
        padding: 0 !important;
        overflow: visible !important;
        font-family: ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif !important;
    }

    /* Hilangkan semua wrapper overflow yang memicu scrollbar saat cetak */
    .overflow-x-auto,
    .overflow-y-auto,
    .overflow-auto,
    .custom-scrollbar {
        overflow: visible !important;
        max-height: none !important;
        height: auto !important;
    }

    /* Format tabel cetak register klinis resmi */
    table {
        width: 100% !important;
        table-layout: fixed !important;
        border-collapse: collapse !important;
        page-break-inside: auto !important;
    }

    tr {
        page-break-inside: avoid !important;
        page-break-after: auto !important;
    }

    table th,
    table td {
        border: 1px solid #1e293b !important;
        color: #000 !important;
        background: transparent !important;
        padding: 5px 6px !important;
        font-size: 10px !important;
        line-height: 1.35 !important;
        word-break: break-word !important;
        white-space: normal !important;
        vertical-align: top !important;
    }

    table th {
        background-color: #f1f5f9 !important;
        font-weight: 700 !important;
        text-transform: uppercase !important;
        text-align: center !important;
    }

    /* Bebaskan pembatasan baris agar seluruh materi konseling & teks panjang tercetak utuh */
    .line-clamp-2,
    .line-clamp-3,
    .truncate {
        display: block !important;
        -webkit-line-clamp: unset !important;
        white-space: normal !important;
        overflow: visible !important;
        text-overflow: unset !important;
    }
}
</style>

