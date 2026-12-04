<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref, useId, watch } from 'vue';
import { AlertCircle, LoaderCircle, X } from '@lucide/vue';

const props = defineProps({
    title: { type: String, required: true },
    description: { type: String, default: '' },
    busy: { type: Boolean, default: false },
    error: { type: String, default: '' },
    errors: { type: Object, default: () => ({}) },
    submitLabel: { type: String, default: 'Guardar' },
    submitTone: { type: String, default: 'primary' },
    submitDisabled: { type: Boolean, default: false },
    wide: { type: Boolean, default: false },
    readonly: { type: Boolean, default: false },
});

const emitir = defineEmits(['close', 'submit']);
const dialogo = ref(null);
const cuerpo = ref(null);
const botonCerrar = ref(null);
const titleId = useId();
const descId = useId();
let previousFocus = null;

function onBackdropClick(event) {
    if (event.target === dialogo.value && !props.busy) {
        emitir('close');
    }
}

watch(() => props.error, (message) => {
    if (message) {
        cuerpo.value?.scrollTo({ top: 0, behavior: 'smooth' });
    }
});

onMounted(async () => {
    previousFocus = document.activeElement;
    dialogo.value?.showModal();
    await nextTick();
    const firstControl = dialogo.value?.querySelector(
        '.dialog-body input:not([disabled]):not([type="hidden"]), .dialog-body select:not([disabled]), .dialog-body textarea:not([disabled])',
    );
    if (firstControl instanceof HTMLElement) {
        firstControl.focus();
    } else if (botonCerrar.value instanceof HTMLElement) {
        botonCerrar.value.focus();
    } else {
        dialogo.value?.focus();
    }
});

onBeforeUnmount(() => {
    if (previousFocus instanceof HTMLElement && previousFocus.isConnected) {
        previousFocus.focus();
    }
});
</script>

<template>
    <dialog
        ref="dialogo"
        tabindex="-1"
        class="form-dialog"
        :class="{ 'dialog-wide': wide }"
        :aria-labelledby="titleId"
        :aria-describedby="description ? descId : undefined"
        @click="onBackdropClick"
        @cancel.prevent="!busy && emitir('close')"
    >
        <form class="dialog-form" :aria-busy="busy || undefined" @submit.prevent="emitir('submit')">
            <header class="dialog-header">
                <div>
                    <h2 :id="titleId">{{ title }}</h2>
                    <p v-if="description" :id="descId" class="muted">{{ description }}</p>
                </div>
                <button
                    ref="botonCerrar"
                    type="button"
                    class="icon-button"
                    aria-label="Cerrar"
                    :disabled="busy"
                    @click="emitir('close')"
                >
                    <X :size="20" aria-hidden="true" />
                </button>
            </header>
            <div ref="cuerpo" class="dialog-body">
                <div v-if="error" class="alert error" role="alert">
                    <AlertCircle :size="18" aria-hidden="true" />
                    <div class="alert-content">
                        {{ error }}
                        <ul v-if="Object.keys(errors).length">
                            <li v-for="(messages, field) in errors" :key="field">
                                {{ Array.isArray(messages) ? messages.join(' ') : messages }}
                            </li>
                        </ul>
                    </div>
                </div>
                <slot />
            </div>
            <footer class="dialog-footer">
                <button type="button" class="button secondary" :disabled="busy" @click="emitir('close')">
                    {{ readonly ? 'Cerrar' : 'Cancelar' }}
                </button>
                <button
                    v-if="!readonly"
                    type="submit"
                    class="button"
                    :class="submitTone === 'danger' ? 'danger' : 'primary'"
                    :aria-busy="busy || undefined"
                    :disabled="busy || submitDisabled"
                >
                    <LoaderCircle v-if="busy" class="spin" :size="17" aria-hidden="true" />
                    {{ busy ? 'Guardando…' : submitLabel }}
                </button>
            </footer>
        </form>
    </dialog>
</template>
