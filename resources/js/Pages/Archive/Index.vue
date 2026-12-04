<script setup>
import { computed, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import axios from 'axios';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import LazyImage from '@/Components/Gallery/LazyImage.vue';
import Lightbox from '@/Components/Gallery/Lightbox.vue';

const props = defineProps({
    path: Object,
    breadcrumbs: Array,
    filters: Object,
    facets: Object,
    categories: Array,
    nextLevel: String,
    showPhotos: Boolean,
    photos: Object,
    total: Number,
});

const facetLabels = { year: 'All years', month: 'All months', camera: 'All cameras', film: 'All films' };
const levelNames = { year: 'years', month: 'months', camera: 'cameras', film: 'films' };

const currentUrl = computed(() => props.breadcrumbs[props.breadcrumbs.length - 1].url);
const title = computed(() => (props.breadcrumbs.length > 1 ? props.breadcrumbs[props.breadcrumbs.length - 1].label : 'Archive'));
const hasFilters = computed(() => Object.keys(props.filters).length > 0);

const selected = ref({ ...props.filters });
watch(() => props.filters, (filters) => (selected.value = { ...filters }));

const visit = (params) =>
    router.get(currentUrl.value, params, { preserveScroll: true, preserveState: true });

const applyFilters = () => {
    const params = Object.fromEntries(Object.entries(selected.value).filter(([, v]) => v !== '' && v !== null && v !== undefined));
    if (hasFilters.value && !props.showPhotos && Object.keys(params).length) params.view = 'categories';
    visit(params);
};

const clearFilters = () => visit(props.showPhotos && props.nextLevel ? { view: 'photos' } : {});

const setView = (view) => visit({ ...props.filters, view });

// Photos are appended client-side ("Load more") without changing the URL.
const loaded = ref([]);
const nextPageUrl = ref(null);
const loadingMore = ref(false);

watch(
    () => props.photos,
    (photos) => {
        loaded.value = photos ? [...photos.data] : [];
        nextPageUrl.value = photos?.next_page_url ?? null;
    },
    { immediate: true },
);

const loadMore = async () => {
    if (!nextPageUrl.value || loadingMore.value) return;
    loadingMore.value = true;
    try {
        const { data } = await axios.get(nextPageUrl.value, { headers: { Accept: 'application/json' } });
        loaded.value.push(...data.data);
        nextPageUrl.value = data.next_page_url;
    } finally {
        loadingMore.value = false;
    }
};

const showLightbox = ref(false);
const currentIndex = ref(0);

const openLightbox = (index) => {
    currentIndex.value = index;
    showLightbox.value = true;
};

const navigate = (index) => {
    currentIndex.value = index;
    if (index >= loaded.value.length - 3) loadMore();
};

const plural = (count, word) => `${count} ${count === 1 ? word : `${word}s`}`;
</script>

<template>
    <Head :title="breadcrumbs.length > 1 ? `${breadcrumbs.slice(1).map((c) => c.label).join(' · ')} – Archive` : 'Archive'" />

    <PublicLayout>
        <!-- Header -->
        <div class="border-b border-gray-200 py-12 px-4 sm:px-6 lg:px-8">
            <div class="max-w-7xl mx-auto">
                <nav class="flex flex-wrap items-center gap-2 text-sm text-gray-500 tracking-wide uppercase">
                    <template v-for="(crumb, i) in breadcrumbs" :key="crumb.url">
                        <span v-if="i > 0" class="text-gray-300">/</span>
                        <Link v-if="i < breadcrumbs.length - 1" :href="crumb.url" class="hover:text-gray-900 transition-colors">
                            {{ crumb.label }}
                        </Link>
                        <span v-else class="text-gray-900">{{ crumb.label }}</span>
                    </template>
                </nav>
                <h1 class="text-4xl md:text-5xl font-light tracking-wide text-gray-900 mt-4 mb-3" :class="{ uppercase: breadcrumbs.length === 1 }">
                    {{ title }}
                </h1>
                <p v-if="breadcrumbs.length === 1" class="text-gray-600 text-lg">Film photographs, sorted by date, camera and film</p>
                <p class="text-gray-500 text-sm mt-4 tracking-wide uppercase">{{ plural(total, 'photo') }}</p>
            </div>
        </div>

        <!-- Filters -->
        <div class="border-b border-gray-200 px-4 sm:px-6 lg:px-8 py-4">
            <div class="max-w-7xl mx-auto flex flex-wrap items-center gap-3">
                <select
                    v-for="(options, facet) in facets"
                    :key="facet"
                    v-model="selected[facet]"
                    @change="applyFilters"
                    class="border-gray-300 focus:border-gray-900 focus:ring-0 text-sm font-light tracking-wide pr-10"
                    :class="selected[facet] ? 'text-gray-900 border-gray-900' : 'text-gray-500'"
                >
                    <option :value="undefined">{{ facetLabels[facet] }}</option>
                    <option v-for="option in options" :key="option.value" :value="option.value">
                        {{ option.label }} ({{ option.count }})
                    </option>
                </select>

                <button
                    v-if="hasFilters"
                    type="button"
                    @click="clearFilters"
                    class="text-sm font-light tracking-wide text-gray-500 hover:text-gray-900 underline underline-offset-4"
                >
                    Clear filters
                </button>

                <div v-if="nextLevel" class="ml-auto flex text-sm font-light tracking-wide border border-gray-300">
                    <button
                        type="button"
                        @click="setView('categories')"
                        class="px-4 py-2 transition-colors"
                        :class="!showPhotos ? 'bg-gray-900 text-white' : 'text-gray-600 hover:text-gray-900'"
                    >
                        BY {{ levelNames[nextLevel].toUpperCase() }}
                    </button>
                    <button
                        type="button"
                        @click="setView('photos')"
                        class="px-4 py-2 transition-colors"
                        :class="showPhotos ? 'bg-gray-900 text-white' : 'text-gray-600 hover:text-gray-900'"
                    >
                        ALL PHOTOS
                    </button>
                </div>
            </div>
        </div>

        <div class="px-4 sm:px-6 lg:px-8 py-12">
            <div class="max-w-7xl mx-auto">
                <!-- Empty state -->
                <div v-if="total === 0" class="text-center py-24">
                    <h3 class="text-xl font-light text-gray-700 mb-4">No photos match these filters</h3>
                    <button v-if="hasFilters" type="button" @click="clearFilters" class="text-sm tracking-wide text-gray-500 hover:text-gray-900 underline underline-offset-4">
                        Clear filters
                    </button>
                </div>

                <!-- Sub-categories -->
                <div v-else-if="!showPhotos" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-8">
                    <Link v-for="category in categories" :key="category.url" :href="category.url" class="group">
                        <div class="relative overflow-hidden bg-gray-100 aspect-[4/3] mb-4">
                            <LazyImage
                                v-if="category.cover"
                                :src="category.cover"
                                :alt="category.label"
                                class-name="w-full h-full object-cover transition-transform duration-700 group-hover:scale-110"
                            />
                            <div class="absolute inset-0 bg-white bg-opacity-0 group-hover:bg-opacity-70 transition-all duration-300 flex items-center justify-center">
                                <div class="transform translate-y-4 opacity-0 group-hover:translate-y-0 group-hover:opacity-100 transition-all duration-300 text-center px-6">
                                    <h2 class="text-gray-900 text-2xl font-light tracking-wide mb-2">{{ category.label }}</h2>
                                    <p class="text-gray-600 text-xs tracking-wider uppercase">{{ plural(category.count, 'photo') }}</p>
                                </div>
                            </div>
                        </div>
                        <h3 class="text-xl font-light tracking-wide text-gray-900 group-hover:text-gray-600 transition-colors">
                            {{ category.label }}
                        </h3>
                        <p class="text-sm text-gray-500 mt-1">{{ plural(category.count, 'photo') }}</p>
                    </Link>
                </div>

                <!-- Photos -->
                <template v-else>
                    <div class="columns-1 sm:columns-2 lg:columns-3 gap-4 space-y-4">
                        <div
                            v-for="(photo, index) in loaded"
                            :key="photo.id"
                            @click="openLightbox(index)"
                            class="group cursor-pointer break-inside-avoid"
                        >
                            <div
                                class="relative overflow-hidden bg-gray-100"
                                :style="photo.width && photo.height ? { aspectRatio: `${photo.width} / ${photo.height}` } : {}"
                            >
                                <LazyImage
                                    :src="photo.medium_url"
                                    :alt="photo.title || `${photo.camera}, ${photo.film}`"
                                    class-name="w-full h-full object-cover transition-all duration-500 group-hover:scale-105"
                                />
                                <div class="absolute inset-0 bg-white bg-opacity-0 group-hover:bg-opacity-70 transition-opacity duration-300 flex items-center justify-center p-6">
                                    <div class="opacity-0 group-hover:opacity-100 transition-opacity duration-300 text-gray-900 text-center">
                                        <h3 v-if="photo.title" class="font-light text-lg tracking-wide mb-2">{{ photo.title }}</h3>
                                        <p class="text-sm text-gray-700">{{ photo.camera }} · {{ photo.film }}</p>
                                        <p class="text-xs text-gray-600 tracking-wider mt-2 uppercase">
                                            {{ photo.month_name }} {{ photo.year }}<template v-if="photo.location"> · {{ photo.location }}</template>
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div v-if="nextPageUrl" class="mt-12 text-center">
                        <button
                            type="button"
                            @click="loadMore"
                            :disabled="loadingMore"
                            class="border border-gray-900 px-8 py-3 text-sm font-light tracking-wider hover:bg-gray-900 hover:text-white transition-colors disabled:opacity-50"
                        >
                            {{ loadingMore ? 'LOADING…' : `LOAD MORE (${loaded.length} / ${total})` }}
                        </button>
                    </div>
                </template>
            </div>
        </div>

        <Lightbox
            :photos="loaded"
            :total="total"
            :current-index="currentIndex"
            :show="showLightbox"
            :image-src="(photo) => photo.medium_url"
            @close="showLightbox = false"
            @navigate="navigate"
        >
            <template #info="{ photo }">
                <h3 v-if="photo.title" class="text-xl font-semibold mb-1">{{ photo.title }}</h3>
                <p class="text-sm text-gray-300">
                    {{ photo.camera }} · {{ photo.film }} · {{ photo.month_name }} {{ photo.year }}<template v-if="photo.location"> · {{ photo.location }}</template>
                </p>
                <p v-if="photo.description" class="text-sm text-gray-400 mt-1">{{ photo.description }}</p>
            </template>
        </Lightbox>
    </PublicLayout>
</template>
