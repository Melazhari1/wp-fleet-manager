<script setup>
defineProps({ tone: { type: String, default: 'none' } });

const tones = {
    good: ['bg-good', 'text-good'],
    warn: ['bg-warn', 'text-warn'],
    bad: ['bg-bad', 'text-bad'],
    busy: ['bg-brand motion-safe:animate-pulse', 'text-brand'],
    none: ['bg-soft', 'text-soft'],
};
</script>

<template>
    <span class="inline-flex items-center gap-2 text-sm font-medium" :class="tones[tone][1]">
        <span class="size-2 shrink-0 rounded-full" :class="tones[tone][0]" aria-hidden="true"></span>
        <span><slot /></span>
    </span>
</template>
