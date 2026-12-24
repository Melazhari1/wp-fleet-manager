<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { fullDate } from '../format';

defineProps({ activities: Object });
</script>

<template>
    <Head title="Activity" />
    <h1 class="mb-6 text-2xl font-semibold">Activity</h1>
    <p v-if="!activities.data.length" class="panel px-6 py-14 text-center text-soft">Nothing has happened yet.</p>
    <ul v-else class="panel divide-y divide-line text-sm">
        <li v-for="item in activities.data" :key="item.id" class="flex flex-wrap items-baseline gap-x-4 gap-y-1 px-5 py-3">
            <time class="w-40 text-soft tabular-nums">{{ fullDate(item.created_at) }}</time>
            <Link v-if="item.site_id" :href="`/sites/${item.site_id}`" class="link">{{ item.site_name }}</Link>
            <span v-else class="font-medium">{{ item.site_name }}</span>
            <span class="min-w-0 break-words">{{ item.message }}</span>
        </li>
    </ul>
    <div class="mt-4 flex gap-2">
        <Link v-if="activities.prev_page_url" :href="activities.prev_page_url" class="btn">Newer</Link>
        <Link v-if="activities.next_page_url" :href="activities.next_page_url" class="btn">Older</Link>
    </div>
</template>
