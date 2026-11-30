<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';

const props = defineProps({
    mode: {
        type: String,
        default: 'client', // 'client' | 'server'
    },
    currentPage: {
        type: Number,
        default: 1,
    },
    totalPages: {
        type: Number,
        default: 1,
    },
    totalItems: {
        type: Number,
        default: 0,
    },
    perPage: {
        type: Number,
        default: 15,
    },
    paginator: {
        type: Object,
        default: null,
    },
    only: {
        type: Array,
        default: () => [],
    },
    extraQuery: {
        type: String,
        default: '',
    },
    itemLabel: {
        type: String,
        default: 'data',
    },
});

const emit = defineEmits(['update:page']);

const isServer = computed(() => props.mode === 'server');

const shouldShow = computed(() => {
    if (isServer.value) {
        return Array.isArray(props.paginator?.links) && props.paginator.links.length > 3;
    }
    return props.totalPages > 1;
});

const resolvedCurrentPage = computed(() => {
    if (isServer.value) return Number(props.paginator?.current_page || 1);
    return props.currentPage;
});

const resolvedTotalPages = computed(() => {
    if (isServer.value) return Number(props.paginator?.last_page || 1);
    return props.totalPages;
});

const resolvedTotalItems = computed(() => {
    if (isServer.value) return Number(props.paginator?.total || 0);
    return props.totalItems;
});

const goTo = (page) => {
    if (page < 1 || page > props.totalPages || page === props.currentPage) return;
    emit('update:page', page);
};

const formatServerLabel = (label) => {
    if (!label) return '';
    const lower = String(label).toLowerCase();
    if (lower.includes('previous')) return '&laquo; Sebelumnya';
    if (lower.includes('next')) return 'Berikutnya &raquo;';
    return label;
};

const buildServerUrl = (url) => {
    if (!url || !props.extraQuery) return url;
    const cleanExtra = props.extraQuery.replace(/^[?&]+/, '');
    if (!cleanExtra) return url;
    const key = cleanExtra.split('=')[0];
    if (url.includes(`${key}=`)) return url;
    return url.includes('?') ? `${url}&${cleanExtra}` : `${url}?${cleanExtra}`;
};
</script>

<template>
    <div
        v-if="shouldShow"
        class="px-4 sm:px-5 py-3 bg-muted/20 border-t border-border flex flex-col sm:flex-row items-center justify-between gap-3"
    >
        <div class="text-xs text-muted-foreground tabular-nums">
            Halaman <strong class="text-foreground">{{ resolvedCurrentPage }}</strong> dari <strong class="text-foreground">{{ resolvedTotalPages }}</strong>
            (Total <strong class="text-foreground">{{ Number(resolvedTotalItems).toLocaleString('id-ID') }}</strong> {{ itemLabel }})
        </div>

        <!-- Client-side pagination controls -->
        <div v-if="!isServer" class="flex items-center gap-1 flex-wrap justify-center">
            <button
                type="button"
                :disabled="currentPage <= 1"
                @click="goTo(currentPage - 1)"
                class="px-3 py-1.5 text-xs font-medium rounded-md border border-border bg-card text-foreground hover:bg-muted disabled:opacity-40 disabled:cursor-not-allowed transition-colors cursor-pointer"
            >
                &laquo; Sebelumnya
            </button>

            <template v-for="p in totalPages" :key="p">
                <button
                    v-if="p === 1 || p === totalPages || Math.abs(p - currentPage) <= 1"
                    type="button"
                    @click="goTo(p)"
                    class="w-8 h-8 flex items-center justify-center text-xs font-semibold rounded-md border transition-colors cursor-pointer tabular-nums"
                    :class="p === currentPage
                        ? 'bg-primary text-primary-foreground border-primary shadow-2xs'
                        : 'bg-card border-border text-foreground hover:bg-muted'"
                >
                    {{ p }}
                </button>
                <span
                    v-else-if="(p === 2 && currentPage > 3) || (p === totalPages - 1 && currentPage < totalPages - 2)"
                    class="px-1.5 text-xs text-muted-foreground select-none"
                >
                    ...
                </span>
            </template>

            <button
                type="button"
                :disabled="currentPage >= totalPages"
                @click="goTo(currentPage + 1)"
                class="px-3 py-1.5 text-xs font-medium rounded-md border border-border bg-card text-foreground hover:bg-muted disabled:opacity-40 disabled:cursor-not-allowed transition-colors cursor-pointer"
            >
                Berikutnya &raquo;
            </button>
        </div>

        <!-- Server-side Inertia pagination controls -->
        <div v-else class="flex items-center gap-1 flex-wrap justify-center">
            <template v-for="(link, i) in (paginator?.links || [])" :key="i">
                <Link
                    v-if="link.url"
                    :href="buildServerUrl(link.url)"
                    preserve-state
                    preserve-scroll
                    :only="only.length ? only : undefined"
                    class="min-w-[32px] h-8 px-2.5 flex items-center justify-center text-xs rounded-md border transition-colors tabular-nums"
                    :class="link.active
                        ? 'bg-primary text-primary-foreground border-primary font-semibold shadow-2xs'
                        : 'bg-card border-border text-foreground hover:bg-muted font-medium'"
                    v-html="formatServerLabel(link.label)"
                />
                <span
                    v-else
                    class="min-w-[32px] h-8 px-2.5 flex items-center justify-center text-xs rounded-md border border-border bg-card text-muted-foreground opacity-40 cursor-not-allowed tabular-nums"
                    v-html="formatServerLabel(link.label)"
                />
            </template>
        </div>
    </div>
</template>
