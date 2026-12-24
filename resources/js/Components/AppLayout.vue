<script setup>
import { Link } from '@inertiajs/vue3';
</script>

<template>
    <div class="min-h-screen">
        <header class="bg-ink text-white">
            <div class="mx-auto flex max-w-6xl flex-wrap items-center gap-x-6 gap-y-2 px-4 py-3 sm:px-6">
                <Link href="/" class="font-semibold">WP Fleet Manager</Link>
                <nav class="flex gap-5 text-sm text-white/80">
                    <Link href="/" class="hover:text-white">Sites</Link>
                    <Link href="/activity" class="hover:text-white">Activity</Link>
                </nav>
                <div class="ml-auto flex items-center gap-4 text-sm text-white/80">
                    <span class="hidden sm:inline">{{ $page.props.user?.name }}</span>
                    <Link href="/logout" method="post" as="button" class="hover:text-white">Log out</Link>
                </div>
            </div>
        </header>
        <main class="mx-auto max-w-6xl px-4 py-8 sm:px-6">
            <p v-if="$page.props.flash" role="status" class="mb-6 rounded-md border border-brand/30 bg-brand/10 px-4 py-3 text-sm">{{ $page.props.flash }}</p>
            <slot />
        </main>
    </div>
</template>
