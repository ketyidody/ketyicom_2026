<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({ paginator: Object });
</script>

<template>
    <div v-if="paginator.links && paginator.links.length > 3" class="mt-6 flex flex-wrap justify-center gap-1">
        <component
            v-for="(link, index) in paginator.links"
            :key="index"
            :is="link.url ? Link : 'span'"
            :href="link.url || undefined"
            preserve-scroll
            v-html="link.label"
            :class="[
                'px-3 py-2 text-sm rounded',
                link.active ? 'bg-blue-600 text-white' : 'bg-white text-gray-700 hover:bg-gray-100',
                !link.url ? 'opacity-50 cursor-not-allowed' : '',
            ]"
        />
    </div>
</template>
