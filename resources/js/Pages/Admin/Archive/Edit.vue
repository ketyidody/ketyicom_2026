<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import FlashMessages from '@/Components/Archive/FlashMessages.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';

const props = defineProps({
    image: Object,
    filters: Object,
    previousId: Number,
    nextId: Number,
    locations: Array,
});

const form = useForm({
    title: props.image.title ?? '',
    location: props.image.location ?? '',
    description: props.image.description ?? '',
});

// Keeps the list filters so previous/next step through the same subset.
const editUrl = (id) => route('admin.archive.edit', { archiveImage: id, ...props.filters });

const submit = (goNext = false) => {
    form.put(route('admin.archive.update', props.image.id), {
        preserveScroll: true,
        onSuccess: () => {
            if (goNext && props.nextId) router.visit(editUrl(props.nextId));
        },
    });
};

const monthName = (m) => new Date(2000, m - 1, 1).toLocaleString('en', { month: 'long' });
const formatSize = (bytes) => (bytes ? `${(bytes / 1024 / 1024).toFixed(1)} MB` : '—');
const inputClass = 'mt-1 block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm';
</script>

<template>
    <Head :title="`Edit ${image.filename}`" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex justify-between items-center gap-4">
                <h2 class="font-semibold text-xl text-gray-800 leading-tight truncate">{{ image.filename }}</h2>
                <div class="flex items-center gap-4 text-sm">
                    <Link v-if="previousId" :href="editUrl(previousId)" class="text-gray-600 hover:text-gray-900">&larr; Previous</Link>
                    <Link v-if="nextId" :href="editUrl(nextId)" class="text-gray-600 hover:text-gray-900">Next &rarr;</Link>
                    <Link :href="route('admin.archive.manage', filters)" class="text-gray-600 hover:text-gray-900">Back to archive</Link>
                </div>
            </div>
        </template>

        <div class="py-8">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
                <FlashMessages />

                <div class="grid lg:grid-cols-3 gap-6">
                    <div class="lg:col-span-2 bg-gray-900 rounded-lg flex items-center justify-center p-4">
                        <a :href="image.original_url" target="_blank">
                            <img :src="image.medium_url" :alt="image.filename" class="max-h-[75vh] w-auto object-contain" />
                        </a>
                    </div>

                    <div class="space-y-6">
                        <div class="bg-white shadow-sm sm:rounded-lg p-6">
                            <dl class="grid grid-cols-3 gap-y-2 text-sm">
                                <dt class="text-gray-500">Date</dt>
                                <dd class="col-span-2">{{ monthName(image.month) }} {{ image.year }}</dd>
                                <dt class="text-gray-500">Camera</dt>
                                <dd class="col-span-2">{{ image.camera }}</dd>
                                <dt class="text-gray-500">Film</dt>
                                <dd class="col-span-2">{{ image.film }}</dd>
                                <dt class="text-gray-500">Size</dt>
                                <dd class="col-span-2">{{ image.width }} × {{ image.height }} · {{ formatSize(image.file_size) }}</dd>
                                <dt class="text-gray-500">Path</dt>
                                <dd class="col-span-2 break-all text-gray-600">{{ image.path }}</dd>
                            </dl>
                            <p class="mt-3 text-xs text-gray-400">Date, camera and film come from the folder structure.</p>
                        </div>

                        <form @submit.prevent="submit(false)" class="bg-white shadow-sm sm:rounded-lg p-6 space-y-4">
                            <div>
                                <InputLabel for="location" value="Location" />
                                <input id="location" v-model="form.location" list="archive-locations" :class="inputClass" placeholder="Where was this taken?" autofocus />
                                <datalist id="archive-locations">
                                    <option v-for="location in locations" :key="location" :value="location" />
                                </datalist>
                                <InputError class="mt-2" :message="form.errors.location" />
                            </div>

                            <div>
                                <InputLabel for="title" value="Title" />
                                <input id="title" v-model="form.title" type="text" :class="inputClass" />
                                <InputError class="mt-2" :message="form.errors.title" />
                            </div>

                            <div>
                                <InputLabel for="description" value="Description" />
                                <textarea id="description" v-model="form.description" rows="4" :class="inputClass"></textarea>
                                <InputError class="mt-2" :message="form.errors.description" />
                            </div>

                            <div class="flex items-center gap-3">
                                <PrimaryButton :disabled="form.processing">Save</PrimaryButton>
                                <button
                                    v-if="nextId"
                                    type="button"
                                    @click="submit(true)"
                                    :disabled="form.processing"
                                    class="px-4 py-2 text-xs font-semibold uppercase tracking-widest text-gray-700 border border-gray-300 rounded-md hover:bg-gray-50 disabled:opacity-50"
                                >
                                    Save &amp; next
                                </button>
                                <span v-if="form.recentlySuccessful" class="text-sm text-green-600">Saved.</span>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
