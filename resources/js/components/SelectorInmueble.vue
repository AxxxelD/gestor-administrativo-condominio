<script setup>
import { formatearOpcionInmueble } from '../api';

const seleccion = defineModel({ type: [Number, String, null], default: '' });

defineProps({
    properties: {
        type: Array,
        required: true,
    },
    placeholder: {
        type: String,
        default: '',
    },
});
</script>

<template>
    <select v-model="seleccion">
        <option v-if="placeholder" disabled value="">
            {{ placeholder }}
        </option>
        <option v-for="inmueble in properties" :key="inmueble.id" :value="inmueble.id">
            {{ formatearOpcionInmueble(inmueble) }}
        </option>
    </select>
</template>
