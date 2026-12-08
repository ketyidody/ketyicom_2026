<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import ArchiveFilters from '@/Components/Archive/ArchiveFilters.vue';
import FlashMessages from '@/Components/Archive/FlashMessages.vue';
import Pagination from '@/Components/Archive/Pagination.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps({
    images: Object,
    filters: Object,
    options: Object,
});

const monthName = (m) => new Date(2000, m - 1, 1).toLocaleString('en', { month: 'long' });

const activeIndex = ref(null);
const active = computed(() => (activeIndex.value === null ? null : props.images.data[activeIndex.value]));

const selecting = ref(false);
const selected = ref([]);
watch(() => props.images.data, () => (selected.value = []));

const allSelected = computed(() => props.images.data.length > 0 && selected.value.length === props.images.data.length);
const toggleAll = () => {
    selected.value = allSelected.value ? [] : props.images.data.map((image) => image.id);
};
const toggle = (id) => {
    selected.value = selected.value.includes(id) ? selected.value.filter((s) => s !== id) : [...selected.value, id];
};
const stopSelecting = () => {
    selecting.value = false;
    selected.value = [];
};

const deleting = ref(false);
const deleteSelected = () => {
    const count = selected.value.length;
    if (!count || !confirm(`Permanently delete ${count} image(s) from disk? This cannot be undone.`)) return;

    router.delete(route('admin.archive.bulk-destroy'), {
        data: { ids: selected.value },
        preserveScroll: true,
        onStart: () => (deleting.value = true),
        onFinish: () => (deleting.value = false),
    });
};

const onTileClick = (index, image) => (selecting.value ? toggle(image.id) : open(index));

const open = (index) => (activeIndex.value = index);
const close = () => (activeIndex.value = null);
const step = (delta) => {
    if (activeIndex.value === null) return;
    const next = activeIndex.value + delta;
    if (next >= 0 && next < props.images.data.length) activeIndex.value = next;
};

const onKey = (e) => {
    if (activeIndex.value === null) return;
    if (e.key === 'Escape') close();
    if (e.key === 'ArrowRight') step(1);
    if (e.key === 'ArrowLeft') step(-1);
};
onMounted(() => window.addEventListener('keydown', onKey));
onBeforeUnmount(() => window.removeEventListener('keydown', onKey));
</script>

<template>
    <Head title="Archive" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex justify-between items-center">
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                    Photo Archive
                    <span class="ml-2 text-sm font-normal text-gray-500">{{ images.total }} images</span>
                </h2>
                <div class="flex items-center gap-3">
                    <button
                        type="button"
                        @click="selecting ? stopSelecting() : (selecting = true)"
                        class="text-sm text-gray-600 hover:text-gray-900"
                    >
                        {{ selecting ? 'Cancel' : 'Select' }}
                    </button>
                    <Link :href="route('admin.archive.manage', filters)" class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-md text-sm">
                        Manage archive
                    </Link>
                </div>
            </div>
        </template>

        <div class="py-8">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
                <FlashMessages />

                <div class="bg-white shadow-sm sm:rounded-lg p-4">
                    <ArchiveFilters :filters="filters" :options="options" route-name="admin.archive.index" />
                </div>

                <div v-if="selecting" class="sticky top-0 z-20 bg-white shadow-sm sm:rounded-lg p-4 flex flex-wrap items-center gap-3">
                    <label class="flex items-center gap-2 text-sm text-gray-700">
                        <input type="checkbox" :checked="allSelected" @change="toggleAll" class="rounded border-gray-300 text-blue-600" />
                        Select page
                    </label>
                    <span class="text-sm text-gray-500">{{ selected.length }} selected</span>
                    <button
                        type="button"
                        @click="deleteSelected"
                        :disabled="!selected.length || deleting"
                        class="ml-auto bg-red-600 hover:bg-red-700 disabled:opacity-40 text-white px-4 py-2 rounded-md text-sm"
                    >
                        {{ deleting ? 'Deleting…' : 'Delete selected' }}
                    </button>
                </div>

                <div v-if="images.data.length === 0" class="bg-white shadow-sm sm:rounded-lg p-12 text-center text-gray-500">
                    No images match. Run <code class="bg-gray-100 px-1 rounded">php artisan archive:scan</code> to import new ones.
                </div>

                <div v-else>
                    <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-6 gap-2">
                        <button
                            v-for="(image, index) in images.data"
                            :key="image.id"
                            type="button"
                            @click="onTileClick(index, image)"
                            :aria-pressed="selecting ? selected.includes(image.id) : undefined"
                            :class="[
                                'group relative aspect-square bg-gray-200 overflow-hidden rounded focus:outline-none focus:ring-2 focus:ring-indigo-500',
                                selected.includes(image.id) && 'ring-4 ring-blue-500',
                            ]"
                        >
                            <span
                                v-if="selecting"
                                :class="[
                                    'absolute top-2 left-2 z-10 w-5 h-5 rounded border-2 flex items-center justify-center text-xs text-white',
                                    selected.includes(image.id) ? 'bg-blue-600 border-blue-600' : 'bg-white/80 border-gray-400',
                                ]"
                            >
                                <template v-if="selected.includes(image.id)">&check;</template>
                            </span>
                            <img :src="image.thumbnail_url" :alt="image.title || image.filename" loading="lazy" class="w-full h-full object-cover transition group-hover:scale-105" />
                            <div class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/70 to-transparent p-2 text-left text-[11px] text-white opacity-0 group-hover:opacity-100 transition">
                                <div class="truncate">{{ image.camera }} · {{ image.film }}</div>
                                <div class="truncate text-white/70">{{ image.location || image.filename }}</div>
                            </div>
                        </button>
                    </div>

                    <Pagination :paginator="images" />
                </div>
            </div>
        </div>

        <!-- Lightbox -->
        <div v-if="active" class="fixed inset-0 z-50 bg-black/90 flex flex-col" @click.self="close">
            <div class="flex justify-between items-center p-4 text-white text-sm">
                <div>
                    <div class="font-medium">{{ active.title || active.filename }}</div>
                    <div class="text-white/70">
                        {{ monthName(active.month) }} {{ active.year }} · {{ active.camera }} · {{ active.film }}
                        <span v-if="active.location"> · {{ active.location }}</span>
                    </div>
                </div>
                <div class="flex items-center gap-4">
                    <a :href="active.original_url" target="_blank" class="hover:underline">Original</a>
                    <Link :href="route('admin.archive.edit', { archiveImage: active.id, ...filters })" class="hover:underline">Edit</Link>
                    <button type="button" @click="close" class="text-2xl leading-none" aria-label="Close">&times;</button>
                </div>
            </div>
            <div class="flex-1 flex items-center justify-center min-h-0 px-4 pb-4 relative" @click.self="close">
                <button v-if="activeIndex > 0" type="button" @click="step(-1)" class="absolute left-2 text-white/70 hover:text-white text-4xl px-3" aria-label="Previous">&lsaquo;</button>
                <img :src="active.medium_url" :alt="active.title || active.filename" class="max-h-full max-w-full object-contain" />
                <button v-if="activeIndex < images.data.length - 1" type="button" @click="step(1)" class="absolute right-2 text-white/70 hover:text-white text-4xl px-3" aria-label="Next">&rsaquo;</button>
            </div>
            <p v-if="active.description" class="px-4 pb-4 text-center text-sm text-white/80">{{ active.description }}</p>
        </div>
    </AuthenticatedLayout>
</template>
