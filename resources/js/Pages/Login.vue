<script>
export default { layout: null };
</script>

<script setup>
import { Head, useForm } from '@inertiajs/vue3';

const form = useForm({ email: '', password: '' });
const submit = () => form.post('/login', { onError: () => form.reset('password') });
</script>

<template>
    <Head title="Log in" />
    <main class="flex min-h-screen items-center justify-center px-4">
        <form class="panel w-full max-w-sm space-y-5 p-7" @submit.prevent="submit">
            <div>
                <h1 class="text-xl font-semibold">WP Fleet Manager</h1>
                <p class="mt-1 text-sm text-soft">Update all your WordPress sites safely.</p>
            </div>
            <label class="grid content-start gap-1.5 text-sm font-medium">
                <span>Email</span>
                <input v-model="form.email" type="email" class="field" autocomplete="username" required autofocus />
            </label>
            <label class="grid content-start gap-1.5 text-sm font-medium">
                <span>Password</span>
                <input v-model="form.password" type="password" class="field" autocomplete="current-password" required />
            </label>
            <p v-if="form.errors.email" role="alert" class="text-sm text-bad">{{ form.errors.email }}</p>
            <button class="btn btn-main w-full" :disabled="form.processing">Log in</button>
        </form>
    </main>
</template>
