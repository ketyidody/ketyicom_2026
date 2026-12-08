<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import ArchiveFilters from '@/Components/Archive/ArchiveFilters.vue';
import FlashMessages from '@/Components/Archive/FlashMessages.vue';
import Pagination from '@/Components/Archive/Pagination.vue';
import InputError from '@/Components/InputError.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

const props = defineProps({
    images: Object,
    filters: Object,
    options: Object,
});

const selected = ref([]);
watch(() => props.images.data, () => (selected.value = []));

const allSelected = computed(() => props.images.data.length > 0 && selected.value.length === props.images.data.length);
const toggleAll = () => {
    selected.value = allSelected.value ? [] : props.images.data.map((image) => image.id);
};

const bulk = useForm({ ids: [], location: '' });
const applyBulk = () => {
    bulk.ids = selected.value;
    bulk.patch(route('admin.archive.bulk-update'), {
        preserveScroll: true,
        onSuccess: () => bulk.reset('location'),
    });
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

const scanning = ref(false);
const scan = () => {
    router.post(route('admin.archive.scan'), {}, {
        preserveScroll: true,
        onStart: () => (scanning.value = true),
        onFinish: () => (scanning.value = false),
    });
};
</script>

<template>
    <Head title="Archive" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex justify-between items-center gap-4">
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                    Manage Archive
                    <span class="ml-2 text-sm font-normal text-gray-500">{{ images.total }} images</span>
                </h2>
                <div class="flex items-center gap-3">
                    <Link :href="route('admin.archive.index', filters)" class="text-sm text-gray-600 hover:text-gray-900">View archive</Link>
                    <Link :href="route('admin.archive.create')" class="bg-gray-800 hover:bg-gray-700 text-white px-4 py-2 rounded-md text-sm">
                        Upload
                    </Link>
                    <button
                        type="button"
                        @click="scan"
                        :disabled="scanning"
                        class="bg-blue-600 hover:bg-blue-700 disabled:opacity-50 text-white px-4 py-2 rounded-md text-sm"
                    >
                        {{ scanning ? 'Scanning…' : 'Scan for new images' }}
                    </button>
                </div>
            </div>
        </template>

        <div class="py-8">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
                <FlashMessages />

                <div class="bg-white shadow-sm sm:rounded-lg p-4">
                    <ArchiveFilters :filters="filters" :options="options" route-name="admin.archive.manage" />
                </div>

                <div class="bg-white shadow-sm sm:rounded-lg p-4 flex flex-wrap items-center gap-3">
                    <label class="flex items-center gap-2 text-sm text-gray-700">
                        <input type="checkbox" :checked="allSelected" @change="toggleAll" class="rounded border-gray-300 text-blue-600" />
                        Select page
                    </label>
                    <span class="text-sm text-gray-500">{{ selected.length }} selected</span>
                    <form @submit.prevent="applyBulk" class="flex flex-wrap items-center gap-2 ml-auto">
                        <input
                            v-model="bulk.location"
                            list="archive-locations"
                            placeholder="Location for selected (empty clears)"
                            class="w-72 border-gray-300 rounded-md shadow-sm text-sm focus:ring-indigo-500 focus:border-indigo-500"
                        />
                        <button
                            type="submit"
                            :disabled="!selected.length || bulk.processing"
                            class="bg-gray-800 hover:bg-gray-700 disabled:opacity-40 text-white px-4 py-2 rounded-md text-sm"
                        >
                            Set location
                        </button>
                        <InputError :message="bulk.errors.ids || bulk.errors.location" />
                        <button
                            type="button"
                            @click="deleteSelected"
                            :disabled="!selected.length || deleting"
                            class="bg-red-600 hover:bg-red-700 disabled:opacity-40 text-white px-4 py-2 rounded-md text-sm"
                        >
                            {{ deleting ? 'Deleting…' : 'Delete selected' }}
                        </button>
                    </form>
                    <datalist id="archive-locations">
                        <option v-for="location in options.locations" :key="location" :value="location" />
                    </datalist>
                </div>

                <div v-if="images.data.length === 0" class="bg-white shadow-sm sm:rounded-lg p-12 text-center text-gray-500">
                    No images found. Click “Scan for new images” to import from the archive folder.
                </div>

                <div v-else>
                    <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-6 gap-3">
                        <div
                            v-for="image in images.data"
                            :key="image.id"
                            :class="[
                                'relative bg-white border rounded-lg overflow-hidden transition',
                                selected.includes(image.id) ? 'ring-2 ring-blue-500' : 'hover:shadow-md',
                            ]"
                        >
                            <label class="absolute top-2 left-2 z-10 bg-white/90 rounded p-1 cursor-pointer">
                                <input type="checkbox" :value="image.id" v-model="selected" class="rounded border-gray-300 text-blue-600 block" />
                            </label>
                            <Link :href="route('admin.archive.edit', { archiveImage: image.id, ...filters })" class="block">
                                <div class="aspect-square bg-gray-200">
                                    <img :src="image.thumbnail_url" :alt="image.filename" loading="lazy" class="w-full h-full object-cover" />
                                </div>
                                <div class="p-2 text-xs space-y-0.5">
                                    <div class="font-medium text-gray-800 truncate">{{ image.title || image.filename }}</div>
                                    <div class="text-gray-500 truncate">{{ image.year }}/{{ String(image.month).padStart(2, '0') }} · {{ image.camera }}</div>
                                    <div class="text-gray-500 truncate">{{ image.film }}</div>
                                    <div :class="image.location ? 'text-gray-700' : 'text-amber-600'" class="truncate">
                                        {{ image.location || 'No location' }}
                                    </div>
                                </div>
                            </Link>
                        </div>
                    </div>

                    <Pagination :paginator="images" />
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
