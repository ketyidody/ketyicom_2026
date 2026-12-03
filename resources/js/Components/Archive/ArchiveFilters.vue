<script setup>
import { router } from '@inertiajs/vue3';
import { computed, reactive, watch } from 'vue';

const props = defineProps({
    filters: Object,
    options: Object,
    routeName: String,
});

const months = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

const form = reactive({
    year: props.filters.year ?? '',
    month: props.filters.month ?? '',
    camera: props.filters.camera ?? '',
    film: props.filters.film ?? '',
    location: props.filters.location ?? '',
    search: props.filters.search ?? '',
});

const hasFilters = computed(() => Object.values(form).some((v) => v !== ''));

let searchTimer;
const apply = () => {
    const query = Object.fromEntries(Object.entries(form).filter(([, v]) => v !== ''));
    router.get(route(props.routeName), query, { preserveState: true, preserveScroll: true, replace: true });
};

watch(() => [form.year, form.month, form.camera, form.film, form.location], apply);
watch(() => form.search, () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(apply, 300);
});

const reset = () => Object.keys(form).forEach((key) => (form[key] = ''));

const selectClass = 'block w-full border-gray-300 rounded-md shadow-sm text-sm focus:ring-indigo-500 focus:border-indigo-500';
</script>

<template>
    <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-7 gap-3 items-end">
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Year</label>
            <select v-model="form.year" :class="selectClass">
                <option value="">All</option>
                <option v-for="year in options.years" :key="year" :value="String(year)">{{ year }}</option>
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Month</label>
            <select v-model="form.month" :class="selectClass">
                <option value="">All</option>
                <option v-for="(name, i) in months" :key="i" :value="String(i + 1)">{{ name }}</option>
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Camera</label>
            <select v-model="form.camera" :class="selectClass">
                <option value="">All</option>
                <option v-for="camera in options.cameras" :key="camera" :value="camera">{{ camera }}</option>
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Film</label>
            <select v-model="form.film" :class="selectClass">
                <option value="">All</option>
                <option v-for="film in options.films" :key="film" :value="film">{{ film }}</option>
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Location</label>
            <select v-model="form.location" :class="selectClass">
                <option value="">All</option>
                <option value="__none__">— Not set —</option>
                <option v-for="location in options.locations" :key="location" :value="location">{{ location }}</option>
            </select>
        </div>
        <div class="col-span-2 md:col-span-1 lg:col-span-1">
            <label class="block text-xs font-medium text-gray-600 mb-1">Search</label>
            <input v-model="form.search" type="search" placeholder="Filename, title…" :class="selectClass" />
        </div>
        <div>
            <button
                v-if="hasFilters"
                type="button"
                @click="reset"
                class="w-full px-3 py-2 text-sm text-gray-600 border border-gray-300 rounded-md hover:bg-gray-50"
            >
                Clear filters
            </button>
        </div>
    </div>
</template>
