<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    widgets: { type: Object, default: null },
});

const LOW_STOCK = 3;

const maxDaily = computed(() =>
    props.widgets ? Math.max(1, ...props.widgets.stats.perDay.map((d) => d.views)) : 1
);

const statusClass = (status) => ({
    pending: 'bg-yellow-100 text-yellow-800',
    processing: 'bg-blue-100 text-blue-800',
    completed: 'bg-green-100 text-green-800',
    cancelled: 'bg-red-100 text-red-800',
}[status] || 'bg-gray-100 text-gray-800');

const stockClass = (product) => {
    if (!product.is_available) return 'bg-gray-100 text-gray-500';
    if (product.stock <= 0) return 'bg-red-100 text-red-800';
    if (product.stock <= LOW_STOCK) return 'bg-yellow-100 text-yellow-800';
    return 'bg-green-100 text-green-800';
};

const formatDate = (value) =>
    new Date(value).toLocaleDateString([], { day: 'numeric', month: 'short' });
const formatMoney = (value) => '$' + parseFloat(value).toFixed(2);
</script>

<template>
    <Head title="Dashboard" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800">Dashboard</h2>
        </template>

        <div class="py-12">
            <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">
                <div v-if="!widgets" class="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                    <div class="p-6 text-gray-900">You're logged in!</div>
                </div>

                <div v-else class="grid grid-cols-1 gap-6 md:grid-cols-2 lg:grid-cols-3">
                    <!-- Statistics -->
                    <section class="bg-white shadow-sm sm:rounded-lg p-6 flex flex-col">
                        <div class="flex items-center justify-between mb-4">
                            <h3 class="text-sm font-semibold text-gray-700 uppercase tracking-wide">Statistics</h3>
                            <Link :href="route('admin.statistics.index')" class="text-sm text-blue-600 hover:text-blue-900">View all</Link>
                        </div>
                        <div class="grid grid-cols-3 gap-2 mb-5">
                            <div>
                                <div class="text-2xl font-semibold text-gray-800">{{ widgets.stats.viewsToday.toLocaleString() }}</div>
                                <div class="text-xs text-gray-500">Views today</div>
                            </div>
                            <div>
                                <div class="text-2xl font-semibold text-gray-800">{{ widgets.stats.views7d.toLocaleString() }}</div>
                                <div class="text-xs text-gray-500">Views, 7 days</div>
                            </div>
                            <div>
                                <div class="text-2xl font-semibold text-gray-800">{{ widgets.stats.visitors7d.toLocaleString() }}</div>
                                <div class="text-xs text-gray-500">Visitors, 7 days</div>
                            </div>
                        </div>
                        <div class="mt-auto">
                            <div class="flex items-end gap-1 h-20">
                                <div
                                    v-for="day in widgets.stats.perDay"
                                    :key="day.label"
                                    class="flex-1 flex flex-col justify-end h-full"
                                    :title="`${day.label}: ${day.views}`"
                                >
                                    <div
                                        class="w-full bg-indigo-500 rounded-t"
                                        :class="{ 'min-h-[2px]': day.views === 0 }"
                                        :style="{ height: (day.views / maxDaily * 100) + '%' }"
                                    ></div>
                                </div>
                            </div>
                            <div class="flex justify-between text-xs text-gray-400 mt-1">
                                <span>{{ widgets.stats.perDay[0].label }}</span>
                                <span>Last 14 days</span>
                                <span>{{ widgets.stats.perDay[widgets.stats.perDay.length - 1].label }}</span>
                            </div>
                        </div>
                    </section>

                    <!-- Latest orders -->
                    <section class="bg-white shadow-sm sm:rounded-lg p-6">
                        <div class="flex items-center justify-between mb-4">
                            <h3 class="text-sm font-semibold text-gray-700 uppercase tracking-wide">Latest orders</h3>
                            <Link :href="route('admin.orders.index')" class="text-sm text-blue-600 hover:text-blue-900">View all</Link>
                        </div>
                        <ul v-if="widgets.latestOrders.length" class="divide-y divide-gray-100">
                            <li v-for="order in widgets.latestOrders" :key="order.id">
                                <Link
                                    :href="route('admin.orders.show', order.id)"
                                    class="flex items-center justify-between gap-3 py-2 -mx-2 px-2 rounded hover:bg-gray-50"
                                >
                                    <span class="min-w-0">
                                        <span class="block text-sm text-gray-800 truncate">{{ order.customer_name }}</span>
                                        <span class="block text-xs text-gray-400">{{ order.order_number }} · {{ formatDate(order.created_at) }}</span>
                                    </span>
                                    <span class="flex flex-col items-end gap-1 flex-shrink-0">
                                        <span class="text-sm font-medium text-gray-800">{{ formatMoney(order.total) }}</span>
                                        <span :class="['px-2 py-0.5 text-xs rounded', statusClass(order.status)]">{{ order.status }}</span>
                                    </span>
                                </Link>
                            </li>
                        </ul>
                        <p v-else class="text-sm text-gray-500">No orders yet.</p>
                    </section>

                    <!-- Random archive image -->
                    <section class="bg-white shadow-sm sm:rounded-lg overflow-hidden flex flex-col md:row-span-2">
                        <div class="flex items-center justify-between p-6 pb-4">
                            <h3 class="text-sm font-semibold text-gray-700 uppercase tracking-wide">From the archive</h3>
                            <Link :href="route('admin.archive.index')" class="text-sm text-blue-600 hover:text-blue-900">Archive</Link>
                        </div>
                        <template v-if="widgets.randomImage">
                            <Link :href="route('admin.archive.edit', widgets.randomImage.id)" class="block flex-1 bg-gray-100">
                                <img
                                    :src="widgets.randomImage.url"
                                    :alt="widgets.randomImage.title"
                                    class="w-full h-full object-cover max-h-[28rem]"
                                />
                            </Link>
                            <div class="p-4">
                                <div class="text-sm text-gray-800 truncate">{{ widgets.randomImage.title }}</div>
                                <div v-if="widgets.randomImage.meta" class="text-xs text-gray-500 mt-0.5">{{ widgets.randomImage.meta }}</div>
                            </div>
                        </template>
                        <p v-else class="px-6 pb-6 text-sm text-gray-500">The archive is empty.</p>
                    </section>

                    <!-- Products -->
                    <section class="bg-white shadow-sm sm:rounded-lg p-6">
                        <div class="flex items-center justify-between mb-4">
                            <h3 class="text-sm font-semibold text-gray-700 uppercase tracking-wide">Products in stock</h3>
                            <Link :href="route('admin.products.index')" class="text-sm text-blue-600 hover:text-blue-900">View all</Link>
                        </div>
                        <ul v-if="widgets.products.length" class="divide-y divide-gray-100 max-h-72 overflow-y-auto -mr-2 pr-2">
                            <li v-for="product in widgets.products" :key="product.id">
                                <Link
                                    :href="route('admin.products.edit', product.id)"
                                    class="flex items-center justify-between gap-3 py-2 -mx-2 px-2 rounded hover:bg-gray-50"
                                >
                                    <span class="min-w-0">
                                        <span class="block text-sm text-gray-800 truncate">{{ product.name }}</span>
                                        <span class="block text-xs text-gray-400 capitalize">{{ product.type }}<template v-if="!product.is_available"> · hidden</template></span>
                                    </span>
                                    <span :class="['px-2 py-0.5 text-xs font-medium rounded flex-shrink-0 tabular-nums', stockClass(product)]">
                                        {{ product.stock }} left
                                    </span>
                                </Link>
                            </li>
                        </ul>
                        <p v-else class="text-sm text-gray-500">No products yet.</p>
                    </section>

                    <!-- Latest messages -->
                    <section class="bg-white shadow-sm sm:rounded-lg p-6">
                        <div class="flex items-center justify-between mb-4">
                            <h3 class="text-sm font-semibold text-gray-700 uppercase tracking-wide">
                                Latest messages
                                <span v-if="widgets.unreadMessages" class="ml-1 px-1.5 py-0.5 text-xs font-medium rounded-full bg-blue-100 text-blue-800 normal-case tracking-normal">
                                    {{ widgets.unreadMessages }} unread
                                </span>
                            </h3>
                            <Link :href="route('admin.contact-messages.index')" class="text-sm text-blue-600 hover:text-blue-900">View all</Link>
                        </div>
                        <ul v-if="widgets.latestMessages.length" class="divide-y divide-gray-100">
                            <li v-for="message in widgets.latestMessages" :key="message.id">
                                <Link
                                    :href="route('admin.contact-messages.show', message.id)"
                                    class="block py-2 -mx-2 px-2 rounded hover:bg-gray-50"
                                >
                                    <span class="flex items-center justify-between gap-3">
                                        <span class="flex items-center gap-2 min-w-0">
                                            <span v-if="!message.is_read" class="w-2 h-2 rounded-full bg-blue-500 flex-shrink-0" title="Unread"></span>
                                            <span :class="['text-sm truncate', message.is_read ? 'text-gray-700' : 'text-gray-900 font-semibold']">
                                                {{ message.subject || message.name }}
                                            </span>
                                        </span>
                                        <span class="text-xs text-gray-400 flex-shrink-0">{{ formatDate(message.created_at) }}</span>
                                    </span>
                                    <span class="block text-xs text-gray-500 truncate mt-0.5">
                                        <template v-if="message.subject">{{ message.name }} — </template>{{ message.excerpt }}
                                    </span>
                                </Link>
                            </li>
                        </ul>
                        <p v-else class="text-sm text-gray-500">No messages yet.</p>
                    </section>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
