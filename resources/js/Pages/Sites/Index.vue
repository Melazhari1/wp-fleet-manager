<script setup>
import { computed } from 'vue';
import { Head, Link, usePoll } from '@inertiajs/vue3';
import StatusBadge from '../../Components/StatusBadge.vue';
import { ago } from '../../format';

const props = defineProps({ sites: Array });
usePoll(5000, { only: ['sites'] });

function state(site) {
    if (['rollback_failed', 'interrupted'].includes(site.last_update?.status)) return { tone: 'bad', label: `${site.last_update.name} needs attention` };
    if (site.busy) return { tone: 'busy', label: 'Updating' };
    if (site.sync_status === 'queued') return { tone: 'busy', label: 'Reading versions' };
    if (site.sync_status === 'failed') return { tone: 'bad', label: 'Cannot connect' };
    if (site.sync_status === 'never') return { tone: 'none', label: 'Not connected yet' };
    if (site.outdated) return { tone: 'warn', label: `${site.outdated} ${site.outdated === 1 ? 'update' : 'updates'} available` };
    return { tone: 'good', label: 'Up to date' };
}
const order = { bad: 0, busy: 1, warn: 2, none: 3, good: 4 };
const rows = computed(() => props.sites.map((site) => ({ ...site, state: state(site) })).sort((a, b) => order[a.state.tone] - order[b.state.tone]));
</script>

<template>
    <Head title="Sites" />
    <div class="mb-6 flex items-center justify-between gap-4">
        <h1 class="text-2xl font-semibold">Sites</h1>
        <Link href="/sites/create" class="btn btn-main">Add a site</Link>
    </div>

    <div v-if="!rows.length" class="panel px-6 py-14 text-center">
        <p class="font-medium">No sites yet</p>
        <p class="mt-1 text-sm text-soft">Add a WordPress site that you can reach over SSH.</p>
    </div>

    <div v-else class="panel overflow-x-auto">
        <table class="w-full text-left text-sm">
            <thead class="border-b border-line text-soft">
                <tr>
                    <th class="px-5 py-3 font-medium">Site</th>
                    <th class="px-5 py-3 font-medium">State</th>
                    <th class="hidden px-5 py-3 font-medium sm:table-cell">WordPress</th>
                    <th class="hidden px-5 py-3 font-medium md:table-cell">PHP</th>
                    <th class="hidden px-5 py-3 font-medium md:table-cell">Last read</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-line">
                <tr v-for="site in rows" :key="site.id">
                    <td class="px-5 py-4">
                        <Link :href="`/sites/${site.id}`" class="link text-base">{{ site.name }}</Link>
                        <div class="text-soft">{{ site.url.replace(/^https?:\/\//, '') }}</div>
                    </td>
                    <td class="px-5 py-4"><StatusBadge :tone="site.state.tone">{{ site.state.label }}</StatusBadge></td>
                    <td class="hidden px-5 py-4 tabular-nums sm:table-cell">
                        {{ site.wp_version ?? '–' }}
                        <span v-if="site.wp_new_version" class="block text-warn">{{ site.wp_new_version }} is out</span>
                    </td>
                    <td class="hidden px-5 py-4 tabular-nums md:table-cell">{{ site.php_version ?? '–' }}</td>
                    <td class="hidden px-5 py-4 text-soft md:table-cell">{{ ago(site.synced_at) }}</td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
