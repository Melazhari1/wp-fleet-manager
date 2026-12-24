<script setup>
import { computed, ref, watch } from 'vue';
import { Head, Link, router, usePoll } from '@inertiajs/vue3';
import StatusBadge from '../../Components/StatusBadge.vue';
import { activeStatuses, duration, fullDate, statuses } from '../../format';

const props = defineProps({ site: Object, update: Object });
const active = computed(() => activeStatuses.includes(props.update.status));
const { start, stop } = usePoll(1500, { only: ['update'] }, { autoStart: false });
watch(active, (value) => (value ? start() : stop()), { immediate: true });

const stepTones = { running: 'busy', done: 'good', failed: 'bad' };
const asking = ref(false);
const database = ref(false);
const rollBack = () => router.post(`/sites/${props.site.id}/updates/${props.update.id}/rollback`, { database: database.value }, { preserveScroll: true, onSuccess: () => (asking.value = false) });
</script>

<template>
    <Head :title="`${update.name} on ${site.name}`" />
    <div class="mx-auto max-w-3xl">
        <Link :href="`/sites/${site.id}`" class="link text-sm">{{ site.name }}</Link>
        <div class="mt-1 mb-6 flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-2xl font-semibold">{{ update.name }}</h1>
                <p class="text-soft tabular-nums">{{ update.from_version }} → {{ update.to_version }}</p>
            </div>
            <div aria-live="polite"><StatusBadge :tone="statuses[update.status].tone">{{ statuses[update.status].label }}</StatusBadge></div>
        </div>

        <p v-if="update.error" class="mb-6 rounded-md border px-4 py-3 text-sm break-words" :class="statuses[update.status].tone === 'bad' ? 'border-bad/40 bg-bad/5' : 'border-warn/40 bg-warn/5'">{{ update.error }}</p>

        <ol class="panel divide-y divide-line">
            <li v-if="!update.steps.length" class="px-5 py-4 text-sm text-soft">Waiting for the queue worker. If nothing happens, check that it is running.</li>
            <li v-for="(step, index) in update.steps" :key="index" class="px-5 py-4">
                <div class="flex items-baseline justify-between gap-4">
                    <StatusBadge :tone="stepTones[step.status]"><span class="text-base text-ink">{{ step.name }}</span></StatusBadge>
                    <span class="text-sm whitespace-nowrap text-soft tabular-nums">{{ step.finished_at ? duration(step.started_at, step.finished_at) : 'working…' }}</span>
                </div>
                <p v-if="step.detail" class="mt-1 pl-4 text-sm break-words whitespace-pre-line" :class="step.status === 'failed' ? 'text-bad' : 'text-soft'">{{ step.detail }}</p>
            </li>
        </ol>

        <section v-if="update.can_roll_back" class="panel mt-6 p-5">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <p class="text-sm">Found a problem that the check missed?</p>
                <button v-if="!asking" class="btn" @click="asking = true">Go back to {{ update.from_version }}</button>
            </div>
            <div v-if="asking" class="mt-4 space-y-4 border-t border-line pt-4 text-sm">
                <label class="flex items-start gap-3">
                    <input v-model="database" type="checkbox" class="mt-1 size-4 accent-brand" />
                    <span><span class="font-medium">Restore the database too</span>
                        <span class="block text-soft">Everything saved on the site since {{ fullDate(update.started_at) }} will be lost: orders, comments, posts.</span></span>
                </label>
                <div class="flex gap-2">
                    <button class="btn btn-bad" @click="rollBack">{{ database ? 'Restore files and database' : `Restore ${update.from_version}` }}</button>
                    <button class="btn" @click="asking = false">Cancel</button>
                </div>
            </div>
        </section>

        <p class="mt-6 text-xs text-soft">Requested {{ update.user ? `by ${update.user} ` : '' }}on {{ fullDate(update.created_at) }}</p>
    </div>
</template>
