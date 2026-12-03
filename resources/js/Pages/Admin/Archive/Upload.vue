<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import { Head, Link } from '@inertiajs/vue3';
import axios from 'axios';
import { computed, reactive, ref } from 'vue';

const props = defineProps({
    cameras: Array,
    films: Array,
    locations: Array,
    maxFileSizeMb: Number,
});

const now = new Date();
const months = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

const form = reactive({
    year: now.getFullYear(),
    month: now.getMonth() + 1,
    camera: '',
    film: '',
    location: '',
});
const errors = ref({});

// Each entry: { file, status: 'queued' | 'uploading' | 'added' | 'exists' | 'failed', progress, message }
const items = ref([]);
const uploading = ref(false);
const finished = ref(false);
const dragging = ref(false);

const folderName = (value) => value.trim().replace(/\s+/g, '_');
const targetFolder = computed(() =>
    `${form.year || '????'}/${String(form.month).padStart(2, '0')}/${folderName(form.camera) || '<camera>'}/${folderName(form.film) || '<film>'}/`,
);

const counts = computed(() => {
    const c = { added: 0, exists: 0, failed: 0 };
    items.value.forEach((item) => item.status in c && c[item.status]++);
    return c;
});
const done = computed(() => items.value.filter((item) => !['queued', 'uploading'].includes(item.status)).length);

const addFiles = (fileList) => {
    if (uploading.value) return;
    if (finished.value) {
        items.value = [];
        finished.value = false;
    }
    const known = new Set(items.value.map((item) => item.file.name));
    for (const file of fileList) {
        if (!file.type.startsWith('image/') || known.has(file.name)) continue;
        items.value.push({ file, status: 'queued', progress: 0, message: '' });
    }
};

const onDrop = (event) => {
    dragging.value = false;
    addFiles(event.dataTransfer.files);
};

const remove = (index) => items.value.splice(index, 1);

const metaFields = ['year', 'month', 'camera', 'film', 'location'];

const upload = async () => {
    errors.value = {};
    if (!form.camera.trim()) errors.value.camera = 'Camera is required.';
    if (!form.film.trim()) errors.value.film = 'Film is required.';
    if (Object.keys(errors.value).length) return;

    uploading.value = true;

    for (const item of items.value) {
        if (item.status !== 'queued' && item.status !== 'failed') continue;

        const data = new FormData();
        Object.entries(form).forEach(([key, value]) => data.append(key, value ?? ''));
        data.append('image', item.file);

        item.status = 'uploading';
        item.message = '';
        try {
            await axios.post(route('admin.archive.upload'), data, {
                onUploadProgress: (e) => (item.progress = e.total ? Math.round((e.loaded / e.total) * 100) : 0),
            });
            item.status = 'added';
        } catch (error) {
            const response = error.response;
            if (response?.status === 409) {
                item.status = 'exists';
                item.message = response.data.message;
                continue;
            }

            const fieldErrors = response?.data?.errors ?? {};
            if (metaFields.some((field) => field in fieldErrors)) {
                // The folder details are wrong; every remaining file would fail the same way.
                errors.value = Object.fromEntries(Object.entries(fieldErrors).map(([k, v]) => [k, v[0]]));
                item.status = 'queued';
                item.progress = 0;
                break;
            }

            item.status = 'failed';
            item.message = fieldErrors.image?.[0]
                ?? response?.data?.message
                ?? (response?.status === 413 ? 'File too large.' : 'Upload failed.');
        }
    }

    uploading.value = false;
    finished.value = items.value.length > 0 && items.value.every((item) => ['added', 'exists'].includes(item.status));
};

const hasPending = computed(() => items.value.some((item) => ['queued', 'failed'].includes(item.status)));

const resultFilters = computed(() => ({
    year: form.year,
    month: form.month,
    camera: form.camera.trim().replace(/\s+/g, ' '),
    film: form.film.trim().replace(/\s+/g, ' '),
}));

const statusClass = {
    queued: 'text-gray-500',
    uploading: 'text-blue-600',
    added: 'text-green-600',
    exists: 'text-amber-600',
    failed: 'text-red-600',
};
const statusLabel = { queued: 'Queued', uploading: 'Uploading', added: 'Added', exists: 'Skipped', failed: 'Failed' };

const formatSize = (bytes) => `${(bytes / 1024 / 1024).toFixed(1)} MB`;
const inputClass = 'mt-1 block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm disabled:bg-gray-100';
</script>

<template>
    <Head title="Upload to Archive" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex justify-between items-center">
                <h2 class="font-semibold text-xl text-gray-800 leading-tight">Upload to Archive</h2>
                <Link :href="route('admin.archive.manage')" class="text-sm text-gray-600 hover:text-gray-900">Back to archive</Link>
            </div>
        </template>

        <div class="py-8">
            <div class="max-w-4xl mx-auto sm:px-6 lg:px-8 space-y-6">
                <div class="bg-white shadow-sm sm:rounded-lg p-6">
                    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                        <div>
                            <InputLabel for="year" value="Year" />
                            <input id="year" v-model.number="form.year" type="number" min="1900" max="2100" :disabled="uploading" :class="inputClass" />
                            <InputError class="mt-1" :message="errors.year" />
                        </div>
                        <div>
                            <InputLabel for="month" value="Month" />
                            <select id="month" v-model.number="form.month" :disabled="uploading" :class="inputClass">
                                <option v-for="(name, i) in months" :key="i" :value="i + 1">{{ name }}</option>
                            </select>
                            <InputError class="mt-1" :message="errors.month" />
                        </div>
                        <div>
                            <InputLabel for="camera" value="Camera" />
                            <input id="camera" v-model="form.camera" list="upload-cameras" placeholder="e.g. Nikon FM2" :disabled="uploading" :class="inputClass" />
                            <datalist id="upload-cameras">
                                <option v-for="camera in cameras" :key="camera" :value="camera" />
                            </datalist>
                            <InputError class="mt-1" :message="errors.camera" />
                        </div>
                        <div>
                            <InputLabel for="film" value="Film" />
                            <input id="film" v-model="form.film" list="upload-films" placeholder="e.g. Kodak Gold 200" :disabled="uploading" :class="inputClass" />
                            <datalist id="upload-films">
                                <option v-for="film in films" :key="film" :value="film" />
                            </datalist>
                            <InputError class="mt-1" :message="errors.film" />
                        </div>
                        <div class="col-span-2 md:col-span-4">
                            <InputLabel for="location" value="Location (optional, applied to all images)" />
                            <input id="location" v-model="form.location" list="upload-locations" :disabled="uploading" :class="inputClass" />
                            <datalist id="upload-locations">
                                <option v-for="location in locations" :key="location" :value="location" />
                            </datalist>
                            <InputError class="mt-1" :message="errors.location" />
                        </div>
                    </div>
                    <p class="mt-4 text-sm text-gray-500">
                        Saved to <code class="bg-gray-100 px-1 rounded">archive/{{ targetFolder }}</code>
                    </p>
                </div>

                <label
                    @dragover.prevent="dragging = true"
                    @dragleave.prevent="dragging = false"
                    @drop.prevent="onDrop"
                    :class="[
                        'block bg-white border-2 border-dashed rounded-lg p-10 text-center transition',
                        uploading ? 'opacity-50 cursor-not-allowed' : 'cursor-pointer hover:border-indigo-400',
                        dragging ? 'border-indigo-500 bg-indigo-50' : 'border-gray-300',
                    ]"
                >
                    <input type="file" multiple accept="image/jpeg,image/png,image/webp" class="hidden" :disabled="uploading" @change="addFiles($event.target.files); $event.target.value = ''" />
                    <p class="text-gray-700 font-medium">Drop images here or click to choose</p>
                    <p class="mt-1 text-sm text-gray-500">JPG, PNG or WebP, up to {{ maxFileSizeMb }} MB each</p>
                </label>

                <div v-if="items.length" class="bg-white shadow-sm sm:rounded-lg">
                    <div class="flex flex-wrap items-center justify-between gap-3 p-4 border-b">
                        <div class="text-sm text-gray-700">
                            {{ items.length }} file(s)
                            <span v-if="done" class="text-gray-500">
                                · {{ done }}/{{ items.length }} done
                                <span v-if="counts.added" class="text-green-600">· {{ counts.added }} added</span>
                                <span v-if="counts.exists" class="text-amber-600">· {{ counts.exists }} skipped</span>
                                <span v-if="counts.failed" class="text-red-600">· {{ counts.failed }} failed</span>
                            </span>
                        </div>
                        <div class="flex items-center gap-3">
                            <Link
                                v-if="counts.added && !uploading"
                                :href="route('admin.archive.manage', resultFilters)"
                                class="text-sm text-indigo-600 hover:underline"
                            >
                                View uploaded images
                            </Link>
                            <button
                                v-if="hasPending"
                                type="button"
                                @click="upload"
                                :disabled="uploading"
                                class="bg-blue-600 hover:bg-blue-700 disabled:opacity-50 text-white px-4 py-2 rounded-md text-sm"
                            >
                                {{ uploading ? 'Uploading…' : counts.failed ? 'Retry failed' : 'Upload' }}
                            </button>
                        </div>
                    </div>

                    <ul class="divide-y max-h-[28rem] overflow-y-auto">
                        <li v-for="(item, index) in items" :key="item.file.name" class="flex items-center gap-4 px-4 py-2 text-sm">
                            <span class="flex-1 truncate">{{ item.file.name }}</span>
                            <span class="w-20 text-right text-gray-400">{{ formatSize(item.file.size) }}</span>
                            <span class="w-48 text-right" :class="statusClass[item.status]">
                                <template v-if="item.status === 'uploading'">{{ item.progress }}%</template>
                                <template v-else>{{ statusLabel[item.status] }}</template>
                                <span v-if="item.message" class="block text-xs truncate" :title="item.message">{{ item.message }}</span>
                            </span>
                            <button
                                v-if="item.status === 'queued' && !uploading"
                                type="button"
                                @click="remove(index)"
                                class="text-gray-400 hover:text-red-600"
                                aria-label="Remove"
                            >&times;</button>
                            <span v-else class="w-3"></span>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
