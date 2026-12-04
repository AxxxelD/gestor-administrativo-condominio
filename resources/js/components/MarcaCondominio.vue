<script setup>
defineProps({
    size: { type: String, default: 'md' },
    compact: { type: Boolean, default: false },
    href: { type: String, default: '' },
    label: { type: String, default: 'Terrazas del Atlántico' },
});

const emit = defineEmits(['click']);
</script>

<template>
    <component
        :is="href ? 'a' : 'div'"
        :href="href || undefined"
        class="brand"
        :class="`brand-${size}`"
        :aria-label="href ? label : undefined"
        @click="href ? emit('click', $event) : undefined"
    >
        <span class="brand-symbol" aria-hidden="true">
            <svg width="24" height="24" viewBox="0 0 36 36" fill="none">
                <path d="M6 25H30" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" />
                <path d="M9 28.5H27" stroke="currentColor" stroke-opacity="0.55" stroke-width="1.6" stroke-linecap="round" />
                <path d="M8.5 25V16.5H14.75V25" stroke="currentColor" stroke-width="2.1" stroke-linejoin="round" />
                <path d="M14.75 25V9.5H21.75V25" stroke="currentColor" stroke-width="2.1" stroke-linejoin="round" />
                <path d="M21.75 25V14H27.5V25" stroke="currentColor" stroke-width="2.1" stroke-linejoin="round" />
                <path d="M17.25 13.5H19.25M17.25 17.5H19.25M11 20H12.5M23.75 18H25.25" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" />
            </svg>
        </span>
        <span v-if="!compact" class="brand-wordmark">
            <span class="brand-title">Terrazas</span>
            <small>DEL ATLÁNTICO</small>
        </span>
    </component>
</template>
