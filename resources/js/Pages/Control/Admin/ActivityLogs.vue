<script setup>
import { ref, computed, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import ControlLayout from '@/Layouts/ControlLayout.vue';
import { useDebounceFn } from '@vueuse/core';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/Components/ui/table';

defineOptions({ layout: ControlLayout });

const props = defineProps({ 
    audits: { type: Object, default: () => ({ data: [], links: [] }) },
    kpi: { type: Object, default: () => ({ total: 0, today: 0, active_users: 0, critical: 0 }) },
    filters: { type: Object, default: () => ({}) }
});

const search = ref(props.filters?.search || '');
const role = ref(props.filters?.role || '');
const startDate = ref(props.filters?.start_date || '');
const endDate = ref(props.filters?.end_date || '');
const isFiltering = ref(false);

const applyFilters = () => {
    isFiltering.value = true;
    router.get(route('control.admin.audit-trails'), {
        search: search.value || undefined,
        role: role.value || undefined,
        start_date: startDate.value || undefined,
        end_date: endDate.value || undefined,
        page: 1,
    }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        showProgress: false,
        only: ['audits', 'filters'],
        onFinish: () => { isFiltering.value = false; },
    });
};

const debouncedSearch = useDebounceFn(() => {
    applyFilters();
}, 300);

watch(search, (newVal, oldVal) => {
    if (newVal !== oldVal) {
        debouncedSearch();
    }
});

watch([role, startDate, endDate], () => {
    applyFilters();
});

const hasActiveFilters = computed(() => {
    return !!(search.value || role.value || startDate.value || endDate.value);
});

const clearFilters = () => {
    search.value = '';
    role.value = '';
    startDate.value = '';
    endDate.value = '';
    applyFilters();
};

const getActionClass = (a) => {
    if (!a) return 'bg-slate-50 text-slate-600 border-slate-200 dark:bg-slate-900/40 dark:text-slate-400 dark:border-slate-800';
    const action = a.toUpperCase();
    if (action.includes('CREATE') || action.includes('STORE')) {
        return 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-400 dark:border-emerald-800/50';
    }
    if (action.includes('UPDATE') || action.includes('EDIT')) {
        return 'bg-blue-50 text-blue-700 border-blue-200 dark:bg-blue-950/40 dark:text-blue-400 dark:border-blue-800/50';
    }
    if (action.includes('DELETE') || action.includes('DESTROY')) {
        return 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/40 dark:text-rose-400 dark:border-rose-800/50';
    }
    if (action.includes('REJECT') || action.includes('CANCEL')) {
        return 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-950/40 dark:text-amber-400 dark:border-amber-800/50';
    }
    return 'bg-slate-50 text-slate-700 border-slate-200 dark:bg-slate-900/40 dark:text-slate-400 dark:border-slate-800';
};

const getRoleClass = (r) => {
    if (r === 'admin') return 'bg-purple-50 text-purple-700 border-purple-200 dark:bg-purple-950/40 dark:text-purple-300';
    if (r === 'apoteker') return 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300';
    if (r === 'kasir') return 'bg-blue-50 text-blue-700 border-blue-200 dark:bg-blue-950/40 dark:text-blue-300';
    return 'bg-slate-50 text-slate-600 border-slate-200';
};

const formatAuditDate = (dateStr) => {
    if (!dateStr) return '-';
    try {
        return new Date(dateStr).toLocaleString('id-ID', {
            day: 'numeric',
            month: 'short',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit'
        });
    } catch {
        return dateStr;
    }
};
</script>

<template>
<Head title="Log Aktivitas" />

<div class="space-y-6">
    <!-- LAYER 1: FILTER PARAMETER & SEARCH TERPADU (SELARAS DENGAN LAPORAN PEMBELIAN & KARTU STOK) -->
    <div class="bg-card rounded-xl border border-border p-3.5 sm:p-4 shadow-sm">
        <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-center">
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

            <!-- Filter Dropdown Role Pengguna (md:col-span-3 lg:col-span-3) -->
            <div class="md:col-span-3 lg:col-span-3 relative w-full">
                <select 
                    v-model="role"
                    class="w-full h-9.5 pl-3 pr-8 appearance-none rounded-lg border border-input bg-background text-xs sm:text-sm font-medium text-foreground focus:outline-none focus:ring-1 focus:ring-emerald-500 transition-colors cursor-pointer truncate"
                >
                    <option value="">Semua Role Pengguna</option>
                    <option value="admin">Administrator</option>
                    <option value="apoteker">Apoteker</option>
                    <option value="kasir">Kasir</option>
                </select>
                <div class="pointer-events-none absolute right-2.5 top-1/2 -translate-y-1/2 text-muted-foreground">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                    </svg>
                </div>
            </div>

            <!-- Integrated Search Bar (md:col-span-4 lg:col-span-5) -->
            <div class="md:col-span-4 lg:col-span-5 relative w-full flex items-center gap-2">
                <div class="relative w-full">
                    <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-muted-foreground pointer-events-none" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                    </svg>
                    <input 
                        type="text" 
                        v-model="search"
                        placeholder="Cari aktivitas, tindakan, atau nama pengguna..."
                        class="h-9.5 pl-9 pr-8 w-full rounded-lg border border-input bg-background text-xs sm:text-sm text-foreground placeholder:text-muted-foreground focus:outline-none focus:ring-1 focus:ring-emerald-500 transition-colors"
                    />
                    <button 
                        v-if="search" 
                        type="button" 
                        @click="search = ''" 
                        class="absolute right-2.5 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground text-xs p-1"
                        title="Hapus pencarian"
                    >
                        ✕
                    </button>
                </div>

                <button 
                    v-if="hasActiveFilters" 
                    type="button" 
                    @click="clearFilters" 
                    class="h-9.5 px-3 text-xs font-semibold text-destructive hover:bg-destructive/10 border border-destructive/20 rounded-lg transition-colors cursor-pointer shrink-0"
                >
                    Reset
                </button>
            </div>
        </div>
    </div>

    <!-- LAYER 2: 4 KARTU STAT KPI PRESISI & SIMETRIS (SESUAI STANDAR LAPORAN PEMBELIAN) -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <!-- Card 1: Total Log Aktivitas (Highlight Emerald) -->
        <div class="bg-card p-5 rounded-xl border border-emerald-200/70 dark:border-emerald-800/40 bg-emerald-50/20 dark:bg-emerald-950/10 shadow-sm flex flex-col justify-center">
            <p class="text-xs font-semibold text-emerald-700 dark:text-emerald-400 uppercase tracking-wider mb-2">Total Log Aktivitas</p>
            <p class="text-2xl sm:text-3xl font-bold tracking-tight text-emerald-600 dark:text-emerald-400 tabular-nums">{{ (kpi.total || 0).toLocaleString('id-ID') }}</p>
            <p class="text-[11px] text-muted-foreground mt-1">
                Seluruh riwayat aksi di database
            </p>
        </div>

        <!-- Card 2: Aktivitas Hari Ini -->
        <div class="bg-card p-5 rounded-xl border border-border shadow-sm flex flex-col justify-center">
            <p class="text-xs font-semibold text-muted-foreground uppercase tracking-wider mb-2">Aktivitas Hari Ini</p>
            <p class="text-2xl sm:text-3xl font-bold tracking-tight text-foreground tabular-nums">{{ (kpi.today || 0).toLocaleString('id-ID') }} <span class="text-sm font-medium text-muted-foreground">Aksi</span></p>
            <p class="text-[11px] text-muted-foreground mt-1">
                Entri baru sejak jam 00:00
            </p>
        </div>

        <!-- Card 3: Pengguna Terlibat (Informasi Staf Aktif) -->
        <div class="bg-card p-5 rounded-xl border border-border shadow-sm flex flex-col justify-center">
            <p class="text-xs font-semibold text-muted-foreground uppercase tracking-wider mb-2">Pengguna Terlibat</p>
            <p class="text-2xl sm:text-3xl font-bold tracking-tight text-foreground tabular-nums">{{ (kpi.active_users || 0).toLocaleString('id-ID') }} <span class="text-sm font-medium text-muted-foreground">Akun</span></p>
            <p class="text-[11px] text-muted-foreground mt-1">
                Staf & administrator aktif
            </p>
        </div>

        <!-- Card 4: Aksi Kritis / Perubahan -->
        <div class="bg-card p-5 rounded-xl border border-border shadow-sm flex flex-col justify-center">
            <p class="text-xs font-semibold text-muted-foreground uppercase tracking-wider mb-2">Aksi Kritis / Perubahan</p>
            <p class="text-2xl sm:text-3xl font-bold tracking-tight text-rose-600 dark:text-rose-400 tabular-nums">{{ (kpi.critical || 0).toLocaleString('id-ID') }}</p>
            <p class="text-[11px] text-muted-foreground mt-1">
                Penghapusan, penolakan, & harga
            </p>
        </div>
    </div>

    <!-- LAYER 3: DATA TABLE SECTION -->
    <div class="bg-card rounded-xl border border-border shadow-sm overflow-hidden flex flex-col">
        <!-- Subheader Status Data -->
        <div class="px-5 py-3 border-b border-border bg-muted/20 flex items-center justify-between text-xs font-medium text-muted-foreground">
            <span>
                Menampilkan <span class="text-foreground font-semibold">{{ audits.data?.length || 0 }}</span> data pada halaman ini
            </span>
            <span v-if="audits.total">
                Total Keseluruhan: <span class="text-foreground font-semibold">{{ audits.total }}</span> data
            </span>
        </div>

        <!-- Table -->
        <div class="relative w-full overflow-x-auto">
            <Table class="w-full text-left border-collapse min-w-[1050px]">
                <TableHeader class="bg-muted/50 border-b border-border">
                    <TableRow class="hover:bg-transparent">
                        <TableHead class="w-[160px] min-w-[150px] py-2.5 px-3 text-left text-xs font-semibold text-muted-foreground uppercase tracking-wider whitespace-nowrap">Waktu</TableHead>
                        <TableHead class="w-[170px] min-w-[160px] py-2.5 px-3 text-left text-xs font-semibold text-muted-foreground uppercase tracking-wider whitespace-nowrap">Pengguna</TableHead>
                        <TableHead class="w-[140px] min-w-[130px] py-2.5 px-3 text-center text-xs font-semibold text-muted-foreground uppercase tracking-wider whitespace-nowrap">Tindakan</TableHead>
                        <TableHead class="min-w-[320px] py-2.5 px-4 text-left text-xs font-semibold text-muted-foreground uppercase tracking-wider">Deskripsi Aktivitas</TableHead>
                        <TableHead class="w-[140px] min-w-[130px] py-2.5 px-3 text-center text-xs font-semibold text-muted-foreground uppercase tracking-wider whitespace-nowrap">Modul Target</TableHead>
                        <TableHead class="w-[90px] min-w-[80px] py-2.5 px-3 text-center text-xs font-semibold text-muted-foreground uppercase tracking-wider whitespace-nowrap">Record ID</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-if="!audits.data || !audits.data.length">
                        <TableCell colspan="6" class="py-12 px-3 text-center text-muted-foreground">
                            <div class="flex flex-col items-center gap-2">
                                <svg class="w-8 h-8 text-muted-foreground/40" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                                <span class="text-xs font-medium">Belum terdapat catatan log aktivitas pada filter yang dipilih.</span>
                            </div>
                        </TableCell>
                    </TableRow>
                    <TableRow v-for="a in (audits.data || [])" :key="a.id" class="h-10 border-b border-border/40 hover:bg-muted/30 transition-colors">
                        <!-- Waktu -->
                        <TableCell class="py-2.5 px-3 align-middle text-foreground text-xs font-medium tabular-nums whitespace-nowrap">
                            {{ formatAuditDate(a.performed_at) }}
                        </TableCell>

                        <!-- Pengguna -->
                        <TableCell class="py-2.5 px-3 align-middle whitespace-nowrap">
                            <div class="flex items-center gap-2">
                                <span class="text-xs font-medium text-foreground">{{ a.user?.name || 'Sistem Otomatis' }}</span>
                                <span :class="getRoleClass(a.user?.role)" class="px-1.5 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider border">
                                    {{ a.user?.role || 'SYSTEM' }}
                                </span>
                            </div>
                        </TableCell>

                        <!-- Tindakan -->
                        <TableCell class="py-2.5 px-3 align-middle text-center whitespace-nowrap">
                            <span :class="getActionClass(a.action)" class="px-2 py-0.5 rounded text-xs font-semibold border inline-flex items-center justify-center font-mono tracking-tight">
                                {{ a.action }}
                            </span>
                        </TableCell>

                        <!-- Deskripsi -->
                        <TableCell class="py-2.5 px-4 align-middle text-foreground font-normal break-words">
                            <span class="text-xs text-foreground leading-relaxed block">{{ a.description }}</span>
                        </TableCell>

                        <!-- Modul Target -->
                        <TableCell class="py-2.5 px-3 align-middle text-center text-xs text-muted-foreground font-mono whitespace-nowrap">
                            {{ a.auditable_type ? a.auditable_type.split('\\').pop() : '-' }}
                        </TableCell>

                        <!-- Record ID -->
                        <TableCell class="py-2.5 px-3 align-middle text-center text-xs font-mono text-muted-foreground whitespace-nowrap">
                            {{ a.auditable_id || '-' }}
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </div>

        <!-- Pagination (10 baris per halaman) -->
        <div v-if="audits.links && audits.links.length > 3" class="px-4 py-3 border-t border-border flex items-center justify-between gap-2 bg-muted/20">
            <span class="text-xs text-muted-foreground">
                Menampilkan <strong class="text-foreground">{{ audits.from || 0 }}</strong> - <strong class="text-foreground">{{ audits.to || 0 }}</strong> dari <strong class="text-foreground">{{ audits.total || 0 }}</strong> data
            </span>
            <div class="flex items-center gap-1">
                <template v-for="(l, index) in audits.links" :key="index">
                    <Link 
                        v-if="l.url" 
                        :href="l.url" 
                        preserve-scroll 
                        preserve-state 
                        :class="l.active 
                            ? 'bg-slate-900 text-white dark:bg-slate-100 dark:text-slate-900 font-semibold' 
                            : 'bg-background border border-input text-foreground hover:bg-accent font-medium'" 
                        class="h-7 min-w-[28px] px-2 flex items-center justify-center rounded text-xs transition-colors" 
                        v-html="l.label" 
                    />
                    <span 
                        v-else 
                        class="h-7 min-w-[28px] px-2 flex items-center justify-center text-muted-foreground/60 text-xs font-medium" 
                        v-html="l.label" 
                    />
                </template>
            </div>
        </div>
    </div>
</div>
</template>
