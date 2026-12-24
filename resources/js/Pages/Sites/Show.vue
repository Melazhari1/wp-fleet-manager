<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, usePoll } from '@inertiajs/vue3';
import StatusBadge from '../../Components/StatusBadge.vue';
import { ago, fullDate, statuses } from '../../format';

const props = defineProps({ site: Object, components: Array, active: Object, updates: Array });
usePoll(3000, { only: ['site', 'components', 'active', 'updates'] });

const base = computed(() => `/sites/${props.site.id}`);
const syncing = computed(() => props.site.sync_status === 'queued');
const activeOf = (item) => props.active[`${item.type}/${item.slug}`];
const outdated = computed(() => props.components.filter((item) => item.new_version && !activeOf(item)));
const groups = computed(() => [
    { title: 'Plugins', items: props.components.filter((item) => item.type === 'plugin') },
    { title: 'Themes', items: props.components.filter((item) => item.type === 'theme') },
].filter((group) => group.items.length));

const sending = ref(false);
const post = (url, data = {}) => router.post(url, data, { preserveScroll: true, onStart: () => (sending.value = true), onFinish: () => (sending.value = false) });
const update = (items) => post(`${base.value}/updates`, { components: items.map((item) => item.id) });

const copied = ref(false);
async function copyKey() {
    await navigator.clipboard.writeText(props.site.ssh_public_key);
    copied.value = true;
    setTimeout(() => (copied.value = false), 2000);
}
</script>

<template>
    <Head :title="site.name" />
    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold">{{ site.name }}</h1>
            <a :href="site.url" target="_blank" rel="noopener noreferrer" class="link text-sm">{{ site.url }}</a>
            <p v-if="site.synced_at" class="mt-2 text-sm text-soft">
                WordPress {{ site.wp_version }}<span v-if="site.wp_new_version" class="text-warn"> ({{ site.wp_new_version }} is out)</span>,
                PHP {{ site.php_version }}. Read {{ ago(site.synced_at) }}.
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            <Link :href="`${base}/edit`" class="btn">Settings</Link>
            <button class="btn" :disabled="syncing || sending" @click="post(`${base}/sync`)">{{ syncing ? 'Reading…' : site.synced_at ? 'Read versions again' : 'Test the connection' }}</button>
            <button v-if="outdated.length > 1" class="btn btn-main" :disabled="sending" @click="update(outdated)">Update all {{ outdated.length }} safely</button>
        </div>
    </div>

    <div v-if="site.sync_error" role="alert" class="mb-6 rounded-md border border-bad/40 bg-bad/5 px-4 py-3 text-sm">
        <p class="font-medium text-bad">The last connection failed</p>
        <p class="mt-1 break-words">{{ site.sync_error }}</p>
    </div>

    <section v-if="!site.synced_at" class="panel mb-6 p-6">
        <h2 class="font-semibold">Connect this site</h2>
        <p class="mt-1 text-sm text-soft">Add this public key to <code>~/.ssh/authorized_keys</code> of <strong>{{ site.ssh_user }}</strong> on {{ site.ssh_host }}, then test the connection. The key was made for this site only.</p>
        <div class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-start">
            <code class="min-w-0 flex-1 rounded-md bg-page px-3 py-2 text-xs break-all">{{ site.ssh_public_key }}</code>
            <button class="btn" @click="copyKey">{{ copied ? 'Copied' : 'Copy key' }}</button>
        </div>
    </section>

    <div class="grid items-start gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <section v-for="group in groups" :key="group.title" class="panel">
                <h2 class="border-b border-line px-5 py-3 font-semibold">{{ group.title }}</h2>
                <ul class="divide-y divide-line">
                    <li v-for="item in group.items" :key="item.id" class="flex items-center justify-between gap-4 px-5 py-3">
                        <div class="min-w-0">
                            <p class="font-medium break-words">{{ item.name }} <span v-if="item.status === 'inactive'" class="text-sm font-normal text-soft">(inactive)</span></p>
                            <p class="text-sm text-soft tabular-nums">{{ item.version }}<template v-if="item.new_version"> → <span class="font-medium text-warn">{{ item.new_version }}</span></template></p>
                        </div>
                        <Link v-if="activeOf(item)" :href="`${base}/updates/${activeOf(item).id}`"><StatusBadge tone="busy">{{ statuses[activeOf(item).status].label }}</StatusBadge></Link>
                        <button v-else-if="item.new_version" class="btn" :disabled="sending" :aria-label="`Update ${item.name}`" @click="update([item])">Update</button>
                    </li>
                </ul>
            </section>
        </div>

        <section v-if="updates.length" class="panel">
            <h2 class="border-b border-line px-5 py-3 font-semibold">Update history</h2>
            <ul class="divide-y divide-line">
                <li v-for="item in updates" :key="item.id" class="px-5 py-3">
                    <Link :href="`${base}/updates/${item.id}`" class="link">{{ item.name }}</Link>
                    <p class="text-sm text-soft tabular-nums" :title="fullDate(item.created_at)">{{ item.from_version }} → {{ item.to_version }}, {{ ago(item.created_at) }}</p>
                    <StatusBadge :tone="statuses[item.status].tone">{{ statuses[item.status].label }}</StatusBadge>
                </li>
            </ul>
        </section>
    </div>
    <p v-if="site.fingerprint" class="mt-6 text-xs break-all text-soft">Server identity: {{ site.fingerprint }}</p>
</template>
