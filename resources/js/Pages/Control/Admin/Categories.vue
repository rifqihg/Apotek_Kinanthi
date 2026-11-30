<script setup>
import { ref, computed } from 'vue';
import { Head, Link, useForm, router } from '@inertiajs/vue3';
import ControlLayout from '@/Layouts/ControlLayout.vue';
import PaginationBar from '@/Components/PaginationBar.vue';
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
import { 
    AlertDialog, 
    AlertDialogAction, 
    AlertDialogCancel, 
    AlertDialogContent, 
    AlertDialogDescription, 
    AlertDialogFooter, 
    AlertDialogHeader, 
    AlertDialogTitle 
} from '@/Components/ui/alert-dialog';

defineOptions({ layout: ControlLayout });

const props = defineProps({
    categories: {
        type: Object,
        default: () => ({ data: [], total: 0 }),
    },
    stats: {
        type: Object,
        default: () => ({ total: 0, medicine: 0, raw_material: 0, both: 0, totalLinkedMedicines: 0 }),
    },
    filters: {
        type: Object,
        default: () => ({ search: '', type: 'all' }),
    },
});

const search = ref(props.filters?.search || '');
const activeFilterTab = ref(props.filters?.type || 'all');

const applyFilters = () => {
    router.get(
        route('control.admin.categories'),
        { 
            search: search.value || undefined,
            type: activeFilterTab.value !== 'all' ? activeFilterTab.value : undefined,
        },
        { 
            only: ['categories', 'stats', 'filters'],
            preserveState: true, 
            preserveScroll: true,
            replace: true 
        }
    );
};

const selectTab = (tab) => {
    activeFilterTab.value = tab;
    applyFilters();
};

const clearSearch = () => {
    search.value = '';
    applyFilters();
};

// Modal State
const isModalOpen = ref(false);
const editingCategory = ref(null);

const form = useForm({
    name: '',
    type: 'both',
    description: '',
});

const openCreate = () => {
    editingCategory.value = null;
    form.reset();
    form.clearErrors();
    form.type = 'both';
    isModalOpen.value = true;
};

const openEdit = (cat) => {
    editingCategory.value = cat;
    form.name = cat.name;
    form.type = cat.type || 'both';
    form.description = cat.description || '';
    form.clearErrors();
    isModalOpen.value = true;
};

const submitForm = () => {
    if (editingCategory.value) {
        form.put(route('control.admin.categories.update', editingCategory.value.id), {
            preserveScroll: true,
            onSuccess: () => {
                isModalOpen.value = false;
            },
        });
    } else {
        form.post(route('control.admin.categories.store'), {
            preserveScroll: true,
            onSuccess: () => {
                isModalOpen.value = false;
            },
        });
    }
};

// Delete Confirmation
const isDeleteDialogOpen = ref(false);
const categoryToDelete = ref(null);

const confirmDelete = (cat) => {
    categoryToDelete.value = cat;
    isDeleteDialogOpen.value = true;
};

const executeDelete = () => {
    if (!categoryToDelete.value) return;
    router.delete(route('control.admin.categories.destroy', categoryToDelete.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            isDeleteDialogOpen.value = false;
            categoryToDelete.value = null;
        },
    });
};

const getTypeLabel = (type) => {
    switch (type) {
        case 'medicine': return 'Obat Jadi';
        case 'raw_material': return 'Bahan Baku';
        case 'both': return 'Obat & Bahan';
        default: return 'Semua';
    }
};

const getTypeBadgeClass = (type) => {
    switch (type) {
        case 'medicine': return 'bg-blue-50 text-blue-700 dark:bg-blue-950/40 dark:text-blue-400 border-blue-200';
        case 'raw_material': return 'bg-amber-50 text-amber-700 dark:bg-amber-950/40 dark:text-amber-400 border-amber-200';
        default: return 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-400 border-emerald-200';
    }
};
</script>

<template>
    <Head title="Kategori Produk & Rak Obat" />

    <div class="space-y-4">
        <!-- ═══ BENTO COCKPIT HEADER ═══ -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-3.5 items-stretch">
            <!-- SISI KIRI: KONSOL OPERASIONAL (lg:col-span-8) -->
            <div class="lg:col-span-8 bg-white dark:bg-card border border-slate-200/80 dark:border-border rounded-xl p-3 sm:p-3.5 shadow-2xs flex flex-col justify-between gap-2.5">
                <!-- Baris 1: Filter Tabs (Pills) & Tombol Desktop -->
                <div class="flex items-center justify-between gap-2 w-full">
                    <div class="flex items-center gap-1.5 overflow-x-auto no-scrollbar w-full sm:w-auto">
                        <button
                            type="button"
                            @click="selectTab('all')"
                            class="h-9 px-2.5 sm:px-3 rounded-lg text-xs font-semibold transition-all flex items-center justify-center gap-1.5 flex-auto sm:flex-none sm:w-auto whitespace-nowrap cursor-pointer"
                            :class="activeFilterTab === 'all' 
                                ? 'bg-slate-900 dark:bg-slate-100 text-white dark:text-slate-900 shadow-xs' 
                                : 'bg-slate-100 dark:bg-muted text-slate-600 dark:text-muted-foreground hover:bg-slate-200/70 dark:hover:bg-muted/80'"
                        >
                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 10h16M4 14h16M4 18h16" />
                            </svg>
                            <span>Semua Kategori</span>
                            <span 
                                v-if="stats.total" 
                                class="px-1.5 py-0.5 rounded-full text-[10px] font-bold"
                                :class="activeFilterTab === 'all' ? 'bg-white/20 dark:bg-slate-900/20 text-white dark:text-slate-900' : 'bg-slate-200 dark:bg-card text-slate-700 dark:text-foreground'"
                            >{{ stats.total }}</span>
                        </button>

                        <button
                            type="button"
                            @click="selectTab('medicine')"
                            class="h-9 px-2.5 sm:px-3 rounded-lg text-xs font-semibold transition-all flex items-center justify-center gap-1.5 flex-auto sm:flex-none sm:w-auto whitespace-nowrap cursor-pointer"
                            :class="activeFilterTab === 'medicine' 
                                ? 'bg-blue-600 text-white shadow-xs' 
                                : 'bg-slate-100 dark:bg-muted text-slate-600 dark:text-muted-foreground hover:bg-slate-200/70 dark:hover:bg-muted/80'"
                        >
                            <svg class="w-3.5 h-3.5" :class="activeFilterTab === 'medicine' ? 'text-white' : 'text-blue-500'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
                            </svg>
                            <span>Obat Jadi</span>
                            <span 
                                v-if="stats.medicine" 
                                class="px-1.5 py-0.5 rounded-full text-[10px] font-bold"
                                :class="activeFilterTab === 'medicine' ? 'bg-white/20 text-white' : 'bg-blue-100 dark:bg-blue-950/60 text-blue-800 dark:text-blue-300'"
                            >{{ stats.medicine }}</span>
                        </button>

                        <button
                            type="button"
                            @click="selectTab('raw_material')"
                            class="h-9 px-2.5 sm:px-3 rounded-lg text-xs font-semibold transition-all flex items-center justify-center gap-1.5 flex-auto sm:flex-none sm:w-auto whitespace-nowrap cursor-pointer"
                            :class="activeFilterTab === 'raw_material' 
                                ? 'bg-amber-600 text-white shadow-xs' 
                                : 'bg-slate-100 dark:bg-muted text-slate-600 dark:text-muted-foreground hover:bg-slate-200/70 dark:hover:bg-muted/80'"
                        >
                            <svg class="w-3.5 h-3.5" :class="activeFilterTab === 'raw_material' ? 'text-white' : 'text-amber-500'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z" />
                            </svg>
                            <span>Bahan Baku</span>
                            <span 
                                v-if="stats.raw_material" 
                                class="px-1.5 py-0.5 rounded-full text-[10px] font-bold"
                                :class="activeFilterTab === 'raw_material' ? 'bg-white/20 text-white' : 'bg-amber-100 dark:bg-amber-950/60 text-amber-800 dark:text-amber-300'"
                            >{{ stats.raw_material }}</span>
                        </button>
                    </div>

                    <!-- Action Button Desktop -->
                    <button 
                        type="button"
                        @click="openCreate"
                        class="hidden sm:inline-flex h-9 px-3 bg-emerald-600 hover:bg-emerald-700 active:scale-[0.98] text-white text-xs font-semibold rounded-lg transition-all shadow-xs items-center justify-center gap-1.5 shrink-0 whitespace-nowrap cursor-pointer"
                    >
                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4" />
                        </svg>
                        <span>Tambah Kategori</span>
                    </button>
                </div>

                <!-- Baris 2: Search Input & Mobile Action Button -->
                <div class="flex items-center gap-2 w-full">
                    <div class="relative flex-1">
                        <svg class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-muted-foreground pointer-events-none" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                        <input 
                            type="text" 
                            v-model="search" 
                            @keydown.enter.prevent="applyFilters"
                            placeholder="Cari kategori atau deskripsi rak..." 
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

                    <button 
                        type="button"
                        @click="openCreate"
                        class="sm:hidden h-9 px-3 bg-emerald-600 hover:bg-emerald-700 active:scale-[0.98] text-white text-xs font-semibold rounded-lg transition-all shadow-xs flex items-center justify-center gap-1.5 shrink-0 whitespace-nowrap cursor-pointer"
                    >
                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4" />
                        </svg>
                        <span>Tambah</span>
                    </button>
                </div>
            </div>

            <!-- SISI KANAN: 2 STAT CARDS (lg:col-span-4) -->
            <div class="lg:col-span-4 grid grid-cols-2 gap-2.5">
                <!-- Card 1: Total Kategori -->
                <div class="bg-white dark:bg-card border border-slate-200/80 dark:border-border rounded-xl p-3 sm:p-3.5 shadow-2xs flex flex-col justify-between h-full">
                    <div class="flex items-center justify-between gap-1">
                        <span class="text-[9.5px] sm:text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:text-muted-foreground truncate">
                            TOTAL KATEGORI
                        </span>
                        <div class="w-6 h-6 rounded-full bg-slate-100 dark:bg-muted flex items-center justify-center text-slate-700 dark:text-foreground shrink-0">
                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"></path>
                                <path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"></path>
                            </svg>
                        </div>
                    </div>
                    <div class="my-1 truncate">
                        <span class="text-2xl sm:text-3xl font-bold tracking-tight leading-none text-slate-900 dark:text-foreground tabular-nums">
                            {{ stats.total }}
                        </span>
                    </div>
                    <p class="text-[11px] font-medium text-slate-400 dark:text-muted-foreground truncate">
                        {{ stats.medicine }} sediaan obat
                    </p>
                </div>

                <!-- Card 2: Produk Terikat -->
                <div class="bg-white dark:bg-card border border-slate-200/80 dark:border-border rounded-xl p-3 sm:p-3.5 shadow-2xs flex flex-col justify-between h-full">
                    <div class="flex items-center justify-between gap-1">
                        <span class="text-[9.5px] sm:text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:text-muted-foreground truncate">
                            PRODUK TERIKAT
                        </span>
                        <div class="w-6 h-6 rounded-full bg-emerald-50 dark:bg-emerald-950/50 flex items-center justify-center text-emerald-600 dark:text-emerald-400 shrink-0">
                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                        </div>
                    </div>
                    <div class="my-1 truncate">
                        <span class="text-2xl sm:text-3xl font-bold tracking-tight leading-none text-emerald-600 dark:text-emerald-400 tabular-nums">
                            {{ stats.totalLinkedMedicines }}
                        </span>
                    </div>
                    <p class="text-[11px] font-medium text-slate-400 dark:text-muted-foreground truncate">
                        Tersimpan dalam rak
                    </p>
                </div>
            </div>
        </div>

        <!-- ═══ TABEL DAFTAR KATEGORI ═══ -->
        <div class="bg-white dark:bg-card border border-slate-200/80 dark:border-border rounded-xl shadow-2xs overflow-hidden">
            <div class="w-full overflow-x-auto">
                <Table class="w-full min-w-[700px] text-left border-collapse">
                    <TableHeader class="bg-muted/50 border-b border-border">
                        <TableRow class="hover:bg-transparent">
                            <TableHead class="w-[5%] min-w-[45px] py-2.5 px-3 text-center text-xs font-semibold text-muted-foreground uppercase tracking-wider whitespace-nowrap">
                                No
                            </TableHead>
                            <TableHead class="w-[28%] min-w-[200px] py-2.5 px-3 text-left text-xs font-semibold text-muted-foreground uppercase tracking-wider whitespace-nowrap">
                                Nama Kategori / Rak
                            </TableHead>
                            <TableHead class="w-[18%] min-w-[130px] py-2.5 px-3 text-center text-xs font-semibold text-muted-foreground uppercase tracking-wider whitespace-nowrap">
                                Peruntukan
                            </TableHead>
                            <TableHead class="w-[31%] min-w-[200px] py-2.5 px-3 text-left text-xs font-semibold text-muted-foreground uppercase tracking-wider whitespace-nowrap">
                                Deskripsi / Catatan Rak
                            </TableHead>
                            <TableHead class="w-[10%] min-w-[90px] py-2.5 px-3 text-center text-xs font-semibold text-muted-foreground uppercase tracking-wider whitespace-nowrap">
                                Terdaftar
                            </TableHead>
                            <TableHead class="w-[8%] min-w-[70px] py-2.5 px-3 text-right text-xs font-semibold text-muted-foreground uppercase tracking-wider whitespace-nowrap">
                                Aksi
                            </TableHead>
                        </TableRow>
                    </TableHeader>

                    <TableBody>
                        <TableRow v-if="categories.data.length === 0">
                            <TableCell colspan="6" class="p-8 text-center text-xs text-muted-foreground">
                                Tidak ada kategori produk yang ditemukan. Klik tombol <strong>Tambah Kategori Baru</strong> untuk membuatnya.
                            </TableCell>
                        </TableRow>

                        <TableRow 
                            v-for="(cat, idx) in categories.data" 
                            :key="cat.id"
                            class="h-10 border-b border-border/40 hover:bg-muted/30 transition-colors"
                        >
                            <TableCell class="py-2.5 px-3 align-middle text-center text-xs font-medium tabular-nums text-muted-foreground whitespace-nowrap">
                                {{ ((categories.current_page - 1) * categories.per_page) + idx + 1 }}
                            </TableCell>
                            <TableCell class="py-2.5 px-3 align-middle text-sm font-medium text-foreground leading-tight">
                                {{ cat.name }}
                            </TableCell>
                            <TableCell class="py-2.5 px-3 align-middle text-center whitespace-nowrap">
                                <div class="flex items-center justify-center">
                                    <span 
                                        class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-medium border"
                                        :class="getTypeBadgeClass(cat.type)"
                                    >
                                        {{ getTypeLabel(cat.type) }}
                                    </span>
                                </div>
                            </TableCell>
                            <TableCell class="py-2.5 px-3 align-middle text-xs text-muted-foreground font-normal">
                                {{ cat.description || '-' }}
                            </TableCell>
                            <TableCell class="py-2.5 px-3 align-middle text-center whitespace-nowrap">
                                <Link 
                                    :href="route('control.admin.products', { category_id: cat.id })" 
                                    class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-slate-100 hover:bg-emerald-50 dark:bg-muted dark:hover:bg-emerald-950/40 text-foreground hover:text-emerald-600 font-semibold text-[11px] tabular-nums transition-colors cursor-pointer"
                                    title="Klik untuk melihat obat di kategori ini"
                                >
                                    {{ cat.medicines_count || 0 }} Obat
                                    <svg class="w-3 h-3 text-muted-foreground" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" /></svg>
                                </Link>
                            </TableCell>
                            <TableCell class="py-2.5 px-3 align-middle text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5 justify-end">
                                    <button 
                                        type="button" 
                                        @click="openEdit(cat)"
                                        class="p-1.5 text-muted-foreground hover:text-blue-600 dark:hover:text-blue-400 rounded-md hover:bg-blue-50 dark:hover:bg-blue-950/40 transition-colors cursor-pointer"
                                        title="Ubah Kategori"
                                    >
                                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                                        </svg>
                                    </button>
                                    <button 
                                        type="button" 
                                        @click="confirmDelete(cat)"
                                        class="p-1.5 text-muted-foreground hover:text-rose-600 dark:hover:text-rose-400 rounded-md hover:bg-rose-50 dark:hover:bg-rose-950/40 transition-colors cursor-pointer"
                                        title="Hapus Kategori"
                                    >
                                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                        </svg>
                                    </button>
                                </div>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </div>
            <PaginationBar
                mode="server"
                :paginator="categories"
                :only="['categories', 'filters']"
                item-label="kategori"
            />
        </div>

        <!-- ═══ MODAL FORM CREATE / EDIT KATEGORI ═══ -->
        <Dialog v-model:open="isModalOpen">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{{ editingCategory ? 'Ubah Kategori Produk' : 'Tambah Kategori Produk Baru' }}</DialogTitle>
                    <DialogDescription>
                        Kategori digunakan untuk pengelompokan rak obat, etalase swalayan, atau indikasi sediaan di apotek.
                    </DialogDescription>
                </DialogHeader>

                <form @submit.prevent="submitForm" class="space-y-3.5 py-2">
                    <div>
                        <label class="block text-xs font-semibold text-foreground uppercase tracking-wider mb-1">
                            Nama Kategori / Rak <span class="text-rose-500">*</span>
                        </label>
                        <input 
                            type="text" 
                            v-model="form.name" 
                            placeholder="Contoh: Saluran Pencernaan, Sirup Anak, Vitamin..."
                            class="w-full h-9 bg-background border border-input rounded-md px-3 text-xs text-foreground focus:outline-none focus:ring-1 focus:ring-emerald-500"
                            required
                        />
                        <span v-if="form.errors.name" class="text-[11px] text-rose-500 mt-1 block">
                            {{ form.errors.name }}
                        </span>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-foreground uppercase tracking-wider mb-1">
                            Peruntukan Kategori
                        </label>
                        <select 
                            v-model="form.type"
                            class="w-full h-9 bg-background border border-input rounded-md px-3 text-xs text-foreground focus:outline-none focus:ring-1 focus:ring-emerald-500"
                        >
                            <option value="both">Obat & Bahan Baku (Keduanya)</option>
                            <option value="medicine">Khusus Produk Obat Jadi</option>
                            <option value="raw_material">Khusus Bahan Baku Racikan</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-foreground uppercase tracking-wider mb-1">
                            Deskripsi / Posisi Rak Fisik
                        </label>
                        <textarea 
                            v-model="form.description" 
                            rows="3"
                            placeholder="Contoh: Rak B3 belakang kasir, lemari es suhu 2-8°C, atau etalase depan..."
                            class="w-full bg-background border border-input rounded-md p-2.5 text-xs text-foreground focus:outline-none focus:ring-1 focus:ring-emerald-500"
                        ></textarea>
                    </div>

                    <DialogFooter class="pt-2">
                        <Button 
                            type="button" 
                            variant="outline" 
                            size="sm" 
                            @click="isModalOpen = false"
                        >
                            Batal
                        </Button>
                        <Button 
                            type="submit" 
                            size="sm"
                            :disabled="form.processing"
                            class="bg-emerald-600 hover:bg-emerald-700 text-white"
                        >
                            {{ form.processing ? 'Menyimpan...' : (editingCategory ? 'Simpan Perubahan' : 'Buat Kategori') }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <!-- ═══ ALERT DIALOG CONFIRM DELETE ═══ -->
        <AlertDialog v-model:open="isDeleteDialogOpen">
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>Hapus Kategori Ini?</AlertDialogTitle>
                    <AlertDialogDescription>
                        Apakah Anda yakin ingin menghapus kategori <strong>"{{ categoryToDelete?.name }}"</strong>? Tindakan ini tidak dapat dibatalkan.
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel @click="isDeleteDialogOpen = false">Batal</AlertDialogCancel>
                    <AlertDialogAction 
                        @click="executeDelete" 
                        class="bg-rose-600 hover:bg-rose-700 text-white"
                    >
                        Ya, Hapus
                    </AlertDialogAction>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    </div>
</template>

