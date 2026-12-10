<script setup>
import { computed } from 'vue';

const date = defineModel({ type: String, required: true });
const props = defineProps({ min: { type: String, required: true }, max: { type: String, required: true } });
const parts = computed(() => date.value.split('-').map(Number));
const first = computed(() => props.min.split('-').map(Number));
const last = computed(() => props.max.split('-').map(Number));
const monthName = new Intl.DateTimeFormat('es-VE', { month: 'long', timeZone: 'UTC' });

function range(start, end) {
    return Array.from({ length: end - start + 1 }, (_, index) => start + index);
}

function months(year) {
    return range(year === first.value[0] ? first.value[1] : 1, year === last.value[0] ? last.value[1] : 12);
}

function days(year, month) {
    const start = year === first.value[0] && month === first.value[1] ? first.value[2] : 1;
    const end = year === last.value[0] && month === last.value[1] ? last.value[2] : new Date(Date.UTC(year, month, 0)).getUTCDate();
    return range(start, end);
}

function update(year, month, day) {
    const allowedMonths = months(year);
    month = Math.max(allowedMonths[0], Math.min(month, allowedMonths.at(-1)));
    const allowedDays = days(year, month);
    day = Math.max(allowedDays[0], Math.min(day, allowedDays.at(-1)));
    date.value = [year, month, day].map(value => String(value).padStart(2, '0')).join('-');
}
</script>

<template>
    <fieldset class="transfer-date full-width">
        <legend>Fecha de transferencia</legend>
        <div class="button-row">
            <label>Día
                <select :value="parts[2]" @change="update(parts[0], parts[1], Number($event.target.value))">
                    <option v-for="day in days(parts[0], parts[1])" :key="day" :value="day">{{ day }}</option>
                </select>
            </label>
            <label>Mes
                <select :value="parts[1]" @change="update(parts[0], Number($event.target.value), parts[2])">
                    <option v-for="month in months(parts[0])" :key="month" :value="month">{{ monthName.format(Date.UTC(parts[0], month - 1, 1)) }}</option>
                </select>
            </label>
            <label>Año
                <select :value="parts[0]" @change="update(Number($event.target.value), parts[1], parts[2])">
                    <option v-for="year in range(first[0], last[0])" :key="year" :value="year">{{ year }}</option>
                </select>
            </label>
        </div>
    </fieldset>
</template>
