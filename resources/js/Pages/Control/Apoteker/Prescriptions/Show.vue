<script setup>
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref, computed } from 'vue';
import ControlLayout from '@/Layouts/ControlLayout.vue';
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

const props = defineProps({ prescription: Object });

const statusColor = (s) => ({
    baru: 'bg-slate-100 text-slate-700 border-[#E8EEF6]',
    diproses: 'bg-blue-50 text-blue-700 border-blue-200',
    siap_ambil: 'bg-emerald-50 text-emerald-700 border-emerald-200',
    selesai: 'bg-teal-50 text-teal-700 border-teal-200',
    batal: 'bg-rose-50 text-rose-700 border-rose-200',
}[s] || 'bg-slate-50 text-slate-600 border-[#E8EEF6]');

const itemStatusColor = (s) => ({
    pending: 'bg-slate-100 text-slate-600',
    dikerjakan: 'bg-amber-100 text-amber-700',
    selesai: 'bg-emerald-100 text-emerald-700',
}[s] || 'bg-slate-100 text-slate-600');

const formatDate = (d) => d ? new Date(d).toLocaleDateString('id-ID', { day: '2-digit', month: 'long', year: 'numeric' }) : '-';

const allItemsDone = computed(() => props.prescription?.prescription_items?.every(item => item.status === 'selesai') ?? false);

const hasControlledMedicine = computed(() => {
    return props.prescription?.prescription_items?.some(item => 
        ['narkotika', 'psikotropika'].includes(item.medicine?.classification)
    ) ?? false;
});

const confirmDialog = ref({
    open: false,
    title: '',
    description: '',
    actionLabel: 'Lanjutkan',
    onConfirm: null,
});

const openConfirmDialog = (title, description, actionLabel, onConfirm) => {
    confirmDialog.value = { open: true, title, description, actionLabel, onConfirm };
};

const executeConfirmDialog = () => {
    const fn = confirmDialog.value.onConfirm;
    confirmDialog.value.open = false;
    if (typeof fn === 'function') fn();
};

const updateStatus = (newStatus) => {
    if (newStatus === 'siap_ambil' && !allItemsDone.value) return;

    const labelStatus = newStatus.replace(/_/g, ' ');
    openConfirmDialog(
        'Konfirmasi Status Resep',
        `Ubah status resep ini menjadi "${labelStatus}"?`,
        'Ya, Ubah Status',
        () => router.patch(route('control.apoteker.prescriptions.updateStatus', props.prescription.id), { status: newStatus }, { preserveScroll: true })
    );
};

const startCompounding = (itemId) => {
    openConfirmDialog(
        'Kerjakan Racikan Resep?',
        'Mulai kerjakan racikan untuk item ini? Anda akan diarahkan ke formulir Racikan Aktif.',
        'Ya, Mulai Meracik',
        () => router.post(route('control.apoteker.prescriptions.items.start-compounding', itemId), {}, { preserveScroll: true })
    );
};

const completeItem = (itemId) => {
    router.patch(route('control.apoteker.prescriptions.items.complete', itemId), {}, { preserveScroll: true });
};

// Konseling Pasien Integration (Permenkes 73/2016)
const showCounselingModal = ref(false);

const autoMedicineSummary = computed(() => {
    if (!props.prescription?.prescription_items) return '';
    return props.prescription.prescription_items.map(item => {
        const name = item.medicine?.nama_obat || item.compounded_product?.nama_produk || item.custom_formula_name || 'Obat';
        const qty = Number(item.quantity);
        const unit = item.unit || 'Pcs';
        const usage = item.usage_instructions ? ` [${item.usage_instructions}]` : '';
        return `${name} (${qty} ${unit})${usage}`;
    }).join('\n');
});

const counselingForm = useForm({
    counseling_date: new Date().toISOString().split('T')[0],
    patient_id: props.prescription?.patient_id || '',
    prescription_id: props.prescription?.id || '',
    diagnosis: '',
    medicines_summary: '',
    counseling_material: '',
    follow_up: '',
});

const openCounselingModal = () => {
    counselingForm.counseling_date = new Date().toISOString().split('T')[0];
    counselingForm.patient_id = props.prescription?.patient_id;
    counselingForm.prescription_id = props.prescription?.id;
    counselingForm.medicines_summary = autoMedicineSummary.value;

    // Hubungkan catatan telaah klinis apoteker agar tidak perlu ketik ulang
    if (props.prescription?.screening_notes && !counselingForm.counseling_material) {
        counselingForm.counseling_material = `[Catatan Skrining: ${props.prescription.screening_notes}]\n`;
    }

    counselingForm.clearErrors();
    showCounselingModal.value = true;
};

const submitCounseling = () => {
    counselingForm.post(route('control.apoteker.counselings.store'), {
        preserveScroll: true,
        onSuccess: () => {
            showCounselingModal.value = false;
        }
    });
};
</script>

<template>
    <Head :title="`Detail Resep - ${prescription.prescription_number}`" />
    <div class="space-y-8 max-w-5xl mx-auto pb-12">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-bold text-foreground tracking-tight">Detail Resep</h1>
                <p class="text-sm text-muted-foreground tracking-wide mt-1">{{ prescription.prescription_number }}</p>
            </div>
            <Link :href="route('control.apoteker.prescriptions.index')" class="text-sm font-medium text-muted-foreground hover:text-foreground transition-colors">
                &larr; Kembali ke Daftar
            </Link>
        </div>

        <!-- Alert Narkotika / Psikotropika -->
        <div v-if="hasControlledMedicine" class="bg-rose-50 border border-rose-300 dark:bg-rose-950/40 dark:border-rose-800 rounded-lg p-4 flex items-start gap-3 text-rose-800 dark:text-rose-200 shadow-sm">
            <svg class="w-5 h-5 text-rose-600 mt-0.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
            <div>
                <p class="font-bold text-sm tracking-wide">PERINGATAN REGULASI: RESEP MENGANDUNG NARKOTIKA / PSIKOTROPIKA</p>
                <p class="text-xs mt-1 text-rose-700 dark:text-rose-300">Resep ini memuat obat golongan terkontrol. Wajib verifikasi fisik resep asli, keabsahan SIP dokter ({{ prescription.doctor_sip || 'BELUM TERDAFTAR' }}), identitas penerima, dan pencatatan mutasi SIPNAP.</p>
            </div>
        </div>

        <!-- Section 1: Header Info -->
        <div class="bg-card border border-border rounded-lg p-6 shadow-sm grid grid-cols-2 md:grid-cols-4 gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-muted-foreground mb-1">No. Resep</p>
                <p class="font-medium text-foreground text-sm tracking-wide">{{ prescription.prescription_number }}</p>
            </div>
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-muted-foreground mb-1">Pasien</p>
                <p class="font-medium text-foreground text-sm">{{ prescription.patient?.name }}</p>
                <p class="text-xs text-muted-foreground mt-0.5">
                    {{ prescription.patient_age_years ? prescription.patient_age_years + ' thn' : '-' }} / {{ prescription.patient_weight_kg ? prescription.patient_weight_kg + ' kg' : '-' }}
                </p>
            </div>
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-muted-foreground mb-1">Dokter & SIP</p>
                <p class="font-medium text-foreground text-sm">{{ prescription.doctor_name }}</p>
                <p class="text-xs text-muted-foreground mt-0.5">SIP: {{ prescription.doctor_sip || '-' }}</p>
            </div>
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-muted-foreground mb-1">Klinik/RS</p>
                <p class="font-medium text-foreground text-sm">{{ prescription.clinic_name || '-' }}</p>
            </div>
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-muted-foreground mb-1">Tgl Resep</p>
                <p class="font-medium text-foreground text-sm">{{ formatDate(prescription.prescription_date) }}</p>
            </div>
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-muted-foreground mb-1">Ditangani Oleh</p>
                <p class="font-medium text-foreground text-sm">{{ prescription.handler?.name || '-' }}</p>
            </div>
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-muted-foreground mb-1">Status Resep</p>
                <span :class="statusColor(prescription.status)" class="text-xs px-2.5 py-0.5 rounded-md font-semibold uppercase tracking-wider border inline-block">
                    {{ prescription.status ? prescription.status.replace(/_/g, ' ') : 'unknown' }}
                </span>
            </div>
            <div class="col-span-2 md:col-span-4 bg-muted/20 border border-border/50 rounded p-3 mt-1" v-if="prescription.screening_notes">
                <p class="text-xs font-semibold uppercase tracking-wider text-muted-foreground mb-1">Catatan Skrining Resep (Farmasis)</p>
                <p class="text-xs text-foreground">{{ prescription.screening_notes }}</p>
            </div>
        </div>

        <!-- Section 2: Items -->
        <div class="bg-card border border-border rounded-lg p-6 shadow-sm overflow-x-auto">
            <h2 class="text-foreground font-semibold text-sm mb-4">Daftar Item Obat</h2>
            <table class="w-full text-sm text-left border-collapse min-w-[870px]">
                <thead class="bg-muted/50 border-y border-border">
                    <tr>
                        <th class="px-4 py-3 text-xs font-semibold text-muted-foreground uppercase tracking-wider min-w-[40px] whitespace-nowrap">No</th>
                        <th class="px-4 py-3 text-xs font-semibold text-muted-foreground uppercase tracking-wider min-w-[100px] whitespace-nowrap">Jenis</th>
                        <th class="px-4 py-3 text-xs font-semibold text-muted-foreground uppercase tracking-wider min-w-[220px] whitespace-nowrap">Nama Obat/Racikan</th>
                        <th class="px-4 py-3 text-xs font-semibold text-muted-foreground uppercase tracking-wider text-right min-w-[60px] whitespace-nowrap">Qty</th>
                        <th class="px-4 py-3 text-xs font-semibold text-muted-foreground uppercase tracking-wider min-w-[70px] whitespace-nowrap">Satuan</th>
                        <th class="px-4 py-3 text-xs font-semibold text-muted-foreground uppercase tracking-wider min-w-[180px] whitespace-nowrap">Instruksi</th>
                        <th class="px-4 py-3 text-xs font-semibold text-muted-foreground uppercase tracking-wider text-center min-w-[110px] whitespace-nowrap">Status Item</th>
                        <th class="px-4 py-3 text-xs font-semibold text-muted-foreground uppercase tracking-wider text-center min-w-[90px] whitespace-nowrap">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    <tr v-for="(item, idx) in prescription.prescription_items" :key="item.id" class="hover:bg-muted/30 transition-colors">
                        <td class="px-4 py-3 font-medium text-muted-foreground">{{ idx + 1 }}</td>
                        <td class="px-4 py-3">
                            <span class="text-xs bg-muted text-muted-foreground px-2 py-0.5 rounded-md font-medium uppercase tracking-wider border border-border">{{ item.item_type.replace('_', ' ') }}</span>
                        </td>
                        <td class="px-4 py-3 font-medium text-foreground">
                            <template v-if="item.medicine_id">
                                <span>{{ item.medicine?.nama_obat }}</span>
                                <span v-if="item.medicine?.classification" class="ml-2 text-[10px] font-bold px-1.5 py-0.5 rounded uppercase" :class="{
                                    'bg-red-100 text-red-800 border border-red-300': item.medicine.classification === 'narkotika',
                                    'bg-purple-100 text-purple-800 border border-purple-300': item.medicine.classification === 'psikotropika',
                                    'bg-blue-100 text-blue-800 border border-blue-300': item.medicine.classification === 'prekursor',
                                    'bg-rose-50 text-rose-700 border border-rose-200': item.medicine.classification === 'obat_keras',
                                    'bg-amber-50 text-amber-700 border border-amber-200': item.medicine.classification === 'bebas_terbatas',
                                    'bg-emerald-50 text-emerald-700 border border-emerald-200': item.medicine.classification === 'bebas'
                                }">
                                    {{ item.medicine.classification }}
                                </span>
                            </template>
                            <template v-else-if="item.compounded_product_id">{{ item.compounded_product?.nama_produk }}</template>
                            <template v-else-if="item.custom_formula_name">
                                {{ item.custom_formula_name }} <span class="text-xs font-normal text-muted-foreground ml-1">(Formula Baru)</span>
                            </template>
                        </td>
                        <td class="px-4 py-3 font-semibold text-foreground text-right">{{ Number(item.quantity) }}</td>
                        <td class="px-4 py-3 text-muted-foreground text-xs font-medium">{{ item.unit }}</td>
                        <td class="px-4 py-3 text-muted-foreground text-xs italic">{{ item.usage_instructions || '-' }}</td>
                        <td class="px-4 py-3 text-center">
                            <span :class="itemStatusColor(item.status)" class="text-xs px-2 py-0.5 rounded-md font-semibold uppercase tracking-wider inline-block">
                                {{ item.status }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-center">
                            <!-- Racikan dengan submission -->
                            <template v-if="item.item_type === 'racikan' && (item.compounding_id || item.compounding_submission?.id)">
                                <div class="flex items-center justify-center gap-2">
                                    <Link :href="route('control.apoteker.submissions.show', item.compounding_id || item.compounding_submission.id)" class="bg-secondary hover:bg-secondary/80 text-secondary-foreground border border-border px-2.5 py-1 rounded-md text-xs font-medium transition-colors">
                                        Lihat Racikan
                                    </Link>
                                    <span v-if="item.status === 'selesai'" class="bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 border border-emerald-500/20 px-2 py-0.5 rounded-md text-xs font-semibold uppercase tracking-wider">
                                        Siap
                                    </span>
                                </div>
                            </template>
                            <!-- Racikan pending/belum diracik -->
                            <template v-else-if="item.item_type === 'racikan' && item.status !== 'selesai' && prescription.status === 'diproses'">
                                <div class="flex items-center justify-center gap-1.5">
                                    <button v-if="item.compounded_product_id" @click="completeItem(item.id)" class="bg-emerald-600 hover:bg-emerald-700 text-white px-2.5 py-1 rounded-md text-xs font-medium transition-colors shadow-sm" title="Tandai siap dari stok master yang sudah ada">
                                        Siap (Master)
                                    </button>
                                    <button @click="startCompounding(item.id)" class="bg-primary hover:bg-primary/90 text-primary-foreground px-2.5 py-1 rounded-md text-xs font-medium transition-colors shadow-sm">
                                        Kerjakan Racikan
                                    </button>
                                </div>
                            </template>
                            <!-- Obat Jadi belum siap -->
                            <template v-else-if="item.item_type === 'obat_jadi' && item.status !== 'selesai' && prescription.status === 'diproses'">
                                <button @click="completeItem(item.id)" class="bg-emerald-600 hover:bg-emerald-700 text-white px-2.5 py-1 rounded-md text-xs font-medium transition-colors shadow-sm inline-flex items-center gap-1">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" /></svg>
                                    Tandai Siap
                                </button>
                            </template>
                            <!-- Item Selesai -->
                            <template v-else-if="item.status === 'selesai'">
                                <span class="bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 border border-emerald-500/20 px-2 py-0.5 rounded-md text-xs font-semibold uppercase tracking-wider inline-flex items-center gap-1">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" /></svg>
                                    Siap
                                </span>
                            </template>
                            <template v-else>
                                <span class="text-muted-foreground font-medium">—</span>
                            </template>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Section 3: Pelayanan Farmasi Klinis: Konseling Pasien -->
        <div class="bg-card border border-border rounded-lg p-6 shadow-sm">
            <div class="flex items-center justify-between mb-4">
                <div class="flex items-center gap-2">
                    <svg class="w-5 h-5 text-emerald-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" />
                    </svg>
                    <h2 class="text-foreground font-semibold text-sm">Pelayanan Farmasi Klinis: Konseling Pasien</h2>
                </div>
                <Link 
                    :href="route('control.apoteker.counselings.index')"
                    class="text-xs text-primary hover:underline font-medium inline-flex items-center gap-1"
                >
                    <span>Buka Register Konseling</span>
                    <span>&rarr;</span>
                </Link>
            </div>

            <!-- Jika SUDAH ada catatan konseling -->
            <div v-if="prescription.counseling" class="bg-emerald-50/40 dark:bg-emerald-950/20 border border-emerald-200/60 dark:border-emerald-800/40 rounded-lg p-4 space-y-3">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-2 border-b border-emerald-200/40 dark:border-emerald-800/40">
                    <div class="flex items-center gap-2">
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-600 text-white">
                            <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" /></svg>
                            Konseling Terlaksana
                        </span>
                        <span class="text-xs text-muted-foreground">Tgl: {{ formatDate(prescription.counseling.counseling_date) }}</span>
                    </div>
                    <span class="text-xs font-medium text-foreground">
                        Apoteker: <strong class="text-emerald-700 dark:text-emerald-300">{{ prescription.counseling.pharmacist?.name || '-' }}</strong>
                    </span>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
                    <div>
                        <p class="font-semibold text-muted-foreground uppercase tracking-wider text-[10px]">Diagnosis Medis</p>
                        <p class="font-medium text-foreground mt-0.5">{{ prescription.counseling.diagnosis || '-' }}</p>
                    </div>
                    <div>
                        <p class="font-semibold text-muted-foreground uppercase tracking-wider text-[10px]">Tindak Lanjut (Follow Up)</p>
                        <p class="font-medium text-foreground mt-0.5">{{ prescription.counseling.follow_up || '-' }}</p>
                    </div>
                    <div class="md:col-span-2">
                        <p class="font-semibold text-muted-foreground uppercase tracking-wider text-[10px]">Materi Konseling yang Diberikan</p>
                        <div class="mt-1 p-2.5 bg-background border border-border rounded-md text-foreground whitespace-pre-line leading-relaxed">
                            {{ prescription.counseling.counseling_material }}
                        </div>
                    </div>
                </div>
            </div>

            <!-- Jika BELUM ada catatan konseling -->
            <div v-else class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 p-4 bg-muted/20 border border-border/70 rounded-lg">
                <div class="space-y-0.5">
                    <p class="text-xs font-semibold text-foreground">Resep ini belum memiliki catatan konseling pasien.</p>
                    <p class="text-xs text-muted-foreground">Catat sesi edukasi penggunaan obat, aturan pakai, dan pantangan sebelum obat diserahkan.</p>
                </div>
                <button 
                    type="button" 
                    @click="openCounselingModal"
                    class="h-9 px-4 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold rounded-md shadow-xs inline-flex items-center justify-center gap-1.5 shrink-0 transition-colors cursor-pointer"
                >
                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" />
                    </svg>
                    <span>Catat Konseling Pasien</span>
                </button>
            </div>
        </div>

        <!-- Section 4: Status Actions -->
        <div class="bg-card border border-border rounded-lg p-6 shadow-sm">
            <h2 class="text-foreground font-semibold text-sm mb-4">Aksi Proses Resep</h2>
            
            <div v-if="prescription.status === 'baru'">
                <button @click="updateStatus('diproses')" class="bg-emerald-600 hover:bg-emerald-700 text-white px-4 h-9 rounded-md text-sm font-medium shadow-sm transition-colors uppercase tracking-wider">
                    Mulai Proses Resep
                </button>
            </div>
            
            <div v-else-if="prescription.status === 'diproses'">
                <div v-if="allItemsDone">
                    <button @click="updateStatus('siap_ambil')" class="bg-emerald-600 hover:bg-emerald-700 text-white px-4 h-9 rounded-md text-sm font-medium shadow-sm transition-colors uppercase tracking-wider">
                        Tandai Siap Diambil
                    </button>
                </div>
                <div v-else>
                    <button disabled class="bg-muted text-muted-foreground px-4 h-9 rounded-md text-sm font-medium cursor-not-allowed uppercase tracking-wider" title="Selesaikan semua item terlebih dahulu">
                        Tandai Siap Diambil
                    </button>
                    <p class="text-amber-600 text-xs mt-2 font-medium flex items-center gap-1">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                        Semua item harus diselesaikan terlebih dahulu.
                    </p>
                </div>
            </div>

            <div v-else-if="prescription.status === 'siap_ambil'" class="bg-emerald-500/10 border border-emerald-500/20 p-4 rounded-md">
                <p class="text-emerald-600 dark:text-emerald-400 font-medium text-sm">Resep sudah siap diambil oleh pasien. Menunggu proses pembayaran di kasir.</p>
            </div>

            <div v-else class="flex items-center gap-3">
                <p class="text-muted-foreground font-medium text-sm">Status akhir resep:</p>
                <span :class="statusColor(prescription.status)" class="text-xs px-2.5 py-0.5 rounded-md font-semibold uppercase tracking-wider border inline-block">
                    {{ prescription.status ? prescription.status.replace(/_/g, ' ') : 'unknown' }}
                </span>
            </div>
        </div>
        <!-- MODAL FORM KONSELING RESEP -->
        <div v-if="showCounselingModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs">
            <div class="bg-card border border-border rounded-xl shadow-xl w-full max-w-xl overflow-hidden animate-in fade-in zoom-in-95 duration-200">
                <div class="px-5 py-4 border-b border-border flex items-center justify-between bg-muted/30">
                    <div>
                        <h2 class="text-base font-bold text-foreground">Catat Konseling Pasien</h2>
                        <p class="text-xs text-muted-foreground">{{ prescription.prescription_number }} — {{ prescription.patient?.name }}</p>
                    </div>
                    <button type="button" @click="showCounselingModal = false" class="text-muted-foreground hover:text-foreground p-1">✕</button>
                </div>

                <form @submit.prevent="submitCounseling" class="p-5 space-y-4 max-h-[80vh] overflow-y-auto">
                    <div class="space-y-3.5">
                        <!-- Tanggal & Pasien Info -->
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-semibold text-foreground mb-1">Tanggal Konseling <span class="text-destructive">*</span></label>
                                <input 
                                    type="date" 
                                    v-model="counselingForm.counseling_date" 
                                    required
                                    class="w-full h-9 px-3 bg-muted/20 border border-border rounded-lg text-xs text-foreground focus:outline-none focus:ring-1 focus:ring-emerald-500"
                                />
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-foreground mb-1">Pasien Penerima</label>
                                <input 
                                    type="text" 
                                    :value="prescription.patient?.name" 
                                    disabled
                                    class="w-full h-9 px-3 bg-muted/40 border border-border rounded-lg text-xs text-muted-foreground cursor-not-allowed"
                                />
                            </div>
                        </div>

                        <!-- Diagnosis -->
                        <div>
                            <label class="block text-xs font-semibold text-foreground mb-1">Diagnosis / Keluhan Pasien</label>
                            <input 
                                type="text" 
                                v-model="counselingForm.diagnosis" 
                                placeholder="Misal: Hipertensi, DM Tipe 2, ISPA, Batuk Alergi"
                                class="w-full h-9 px-3 bg-muted/20 border border-border rounded-lg text-xs text-foreground focus:outline-none focus:ring-1 focus:ring-emerald-500"
                            />
                        </div>

                        <!-- Obat yang Diberikan (Auto-Populated from Prescription Items) -->
                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <label class="block text-xs font-semibold text-foreground">Obat yang Diberikan <span class="text-destructive">*</span></label>
                                <span class="text-[10px] text-emerald-600 dark:text-emerald-400 font-medium">Otomatis dari resep</span>
                            </div>
                            <textarea 
                                v-model="counselingForm.medicines_summary" 
                                rows="3" 
                                required
                                class="w-full p-2.5 bg-muted/20 border border-border rounded-lg text-xs text-foreground focus:outline-none focus:ring-1 focus:ring-emerald-500 font-mono"
                            ></textarea>
                            <p v-if="counselingForm.errors.medicines_summary" class="text-destructive text-[11px] mt-1">{{ counselingForm.errors.medicines_summary }}</p>
                        </div>

                        <!-- Materi Konseling -->
                        <div>
                            <label class="block text-xs font-semibold text-foreground mb-1">Materi Konseling <span class="text-destructive">*</span></label>
                            <textarea 
                                v-model="counselingForm.counseling_material" 
                                rows="3" 
                                required
                                placeholder="Edukasi penggunaan obat: aturan minum (sebelum/sesudah makan), potensi efek samping, cara simpan, pantangan..."
                                class="w-full p-2.5 bg-muted/20 border border-border rounded-lg text-xs text-foreground focus:outline-none focus:ring-1 focus:ring-emerald-500"
                            ></textarea>
                            <p v-if="counselingForm.errors.counseling_material" class="text-destructive text-[11px] mt-1">{{ counselingForm.errors.counseling_material }}</p>
                        </div>

                        <!-- Tindak Lanjut -->
                        <div>
                            <label class="block text-xs font-semibold text-foreground mb-1">Tindak Lanjut (Follow Up)</label>
                            <textarea 
                                v-model="counselingForm.follow_up" 
                                rows="2" 
                                placeholder="Misal: Monitoring kepatuhan, jadwal periksa tensi minggu depan, lapor jika pusing berlanjut..."
                                class="w-full p-2.5 bg-muted/20 border border-border rounded-lg text-xs text-foreground focus:outline-none focus:ring-1 focus:ring-emerald-500"
                            ></textarea>
                        </div>
                    </div>

                    <div class="pt-3 border-t border-border flex items-center justify-end gap-2">
                        <button 
                            type="button" 
                            @click="showCounselingModal = false" 
                            class="h-9 px-4 text-xs font-medium text-muted-foreground hover:bg-muted rounded-lg transition-colors cursor-pointer"
                        >
                            Batal
                        </button>
                        <button 
                            type="submit" 
                            :disabled="counselingForm.processing"
                            class="h-9 px-4 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold rounded-lg shadow-sm transition-all disabled:opacity-50 cursor-pointer"
                        >
                            {{ counselingForm.processing ? 'Menyimpan...' : 'Simpan & Verifikasi Konseling' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <AlertDialog v-model:open="confirmDialog.open">
            <AlertDialogContent class="sm:max-w-[420px] rounded-xl">
                <AlertDialogHeader>
                    <AlertDialogTitle>{{ confirmDialog.title }}</AlertDialogTitle>
                    <AlertDialogDescription>{{ confirmDialog.description }}</AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter class="gap-2 sm:gap-0">
                    <AlertDialogCancel class="rounded-lg">Batal</AlertDialogCancel>
                    <AlertDialogAction class="bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg" @click="executeConfirmDialog">
                        {{ confirmDialog.actionLabel }}
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    </div>
</template>
