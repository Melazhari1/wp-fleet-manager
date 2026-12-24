<script setup>
import { ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';

const props = defineProps({ site: Object });
const form = useForm({
    name: props.site?.name ?? '',
    url: props.site?.url ?? '',
    ssh_host: props.site?.ssh_host ?? '',
    ssh_port: props.site?.ssh_port ?? 22,
    ssh_user: props.site?.ssh_user ?? '',
    wp_path: props.site?.wp_path ?? '',
    wp_binary: props.site?.wp_binary ?? 'wp',
    check_paths: props.site?.check_paths ?? '/',
    expected_text: props.site?.expected_text ?? '',
    restore_database: props.site?.restore_database ?? false,
});
const submit = () => (props.site ? form.put(`/sites/${props.site.id}`) : form.post('/sites'));
const pageError = () => Object.entries(form.errors).find(([key]) => key.startsWith('check_paths'))?.[1];
const removing = ref(false);
</script>

<template>
    <Head :title="site ? 'Settings' : 'Add a site'" />
    <div class="mx-auto max-w-2xl">
        <h1 class="mb-6 text-2xl font-semibold">{{ site ? `${site.name}: settings` : 'Add a site' }}</h1>
        <form class="panel space-y-8 p-6" @submit.prevent="submit">
            <fieldset class="space-y-4">
                <legend class="mb-3 font-semibold">Website</legend>
                <label class="grid content-start gap-1.5 text-sm"><span class="font-medium">Name</span>
                    <input v-model="form.name" class="field" required />
                    <span v-if="form.errors.name" class="block text-bad">{{ form.errors.name }}</span></label>
                <label class="grid content-start gap-1.5 text-sm"><span class="font-medium">Address</span>
                    <input v-model="form.url" type="url" class="field" placeholder="https://example.com" required />
                    <span v-if="form.errors.url" class="block text-bad">{{ form.errors.url }}</span></label>
            </fieldset>

            <fieldset class="space-y-4">
                <legend class="mb-3 font-semibold">Server</legend>
                <div class="grid gap-4 sm:grid-cols-4">
                    <label class="grid content-start gap-1.5 text-sm sm:col-span-3"><span class="font-medium">SSH host</span>
                        <input v-model="form.ssh_host" class="field" required />
                        <span v-if="form.errors.ssh_host" class="block text-bad">{{ form.errors.ssh_host }}</span></label>
                    <label class="grid content-start gap-1.5 text-sm"><span class="font-medium">Port</span>
                        <input v-model.number="form.ssh_port" type="number" min="1" max="65535" class="field" required />
                        <span v-if="form.errors.ssh_port" class="block text-bad">{{ form.errors.ssh_port }}</span></label>
                </div>
                <label class="grid content-start gap-1.5 text-sm"><span class="font-medium">SSH user</span>
                    <input v-model="form.ssh_user" class="field" autocomplete="off" required />
                    <span class="block text-soft">A limited user that owns this site's files, not root.</span>
                    <span v-if="form.errors.ssh_user" class="block text-bad">{{ form.errors.ssh_user }}</span></label>
                <label class="grid content-start gap-1.5 text-sm"><span class="font-medium">WordPress folder</span>
                    <input v-model="form.wp_path" class="field" placeholder="/home/client/public_html" required />
                    <span v-if="form.errors.wp_path" class="block text-bad">{{ form.errors.wp_path }}</span></label>
                <label class="grid content-start gap-1.5 text-sm"><span class="font-medium">WP-CLI command</span>
                    <input v-model="form.wp_binary" class="field" required />
                    <span class="block text-soft">Use the full path if the server does not find "wp".</span>
                    <span v-if="form.errors.wp_binary" class="block text-bad">{{ form.errors.wp_binary }}</span></label>
            </fieldset>

            <fieldset class="space-y-4">
                <legend class="mb-3 font-semibold">Safety check</legend>
                <label class="grid content-start gap-1.5 text-sm"><span class="font-medium">Pages to check, one per line</span>
                    <textarea v-model="form.check_paths" rows="3" class="field" required></textarea>
                    <span class="block text-soft">Add the pages that matter most, such as the shop or the contact form.</span>
                    <span v-if="pageError()" class="block text-bad">{{ pageError() }}</span></label>
                <label class="grid content-start gap-1.5 text-sm"><span class="font-medium">Text the first page must contain (optional)</span>
                    <input v-model="form.expected_text" class="field" />
                    <span v-if="form.errors.expected_text" class="block text-bad">{{ form.errors.expected_text }}</span></label>
                <label class="flex items-start gap-3 text-sm">
                    <input v-model="form.restore_database" type="checkbox" class="mt-1 size-4 accent-brand" />
                    <span><span class="font-medium">Also restore the database in an automatic rollback</span>
                        <span class="block text-soft">Orders and comments made during the update would be lost. Leave this off for shops.</span></span>
                </label>
            </fieldset>

            <div class="flex gap-2">
                <button class="btn btn-main" :disabled="form.processing">{{ site ? 'Save settings' : 'Add the site' }}</button>
                <Link :href="site ? `/sites/${site.id}` : '/'" class="btn">Cancel</Link>
            </div>
        </form>

        <section v-if="site" class="panel mt-6 divide-y divide-line">
            <div v-if="site.fingerprint" class="flex flex-wrap items-center justify-between gap-4 p-6">
                <div class="min-w-0 text-sm"><p class="font-medium">Server identity</p><p class="text-soft">Forget it only if you moved or reinstalled the server.</p></div>
                <button class="btn" @click="router.delete(`/sites/${site.id}/host-key`)">Forget identity</button>
            </div>
            <div class="flex flex-wrap items-center justify-between gap-4 p-6">
                <div class="text-sm"><p class="font-medium">Remove from the app</p><p class="text-soft">The website and the backups on its server stay as they are.</p></div>
                <button v-if="!removing" class="btn btn-bad" @click="removing = true">Remove site</button>
                <div v-else class="flex gap-2">
                    <button class="btn btn-bad" @click="router.delete(`/sites/${site.id}`)">Yes, remove {{ site.name }}</button>
                    <button class="btn" @click="removing = false">Keep it</button>
                </div>
            </div>
        </section>
    </div>
</template>
