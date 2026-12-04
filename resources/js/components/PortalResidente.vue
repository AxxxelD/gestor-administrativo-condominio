<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { api, displayDate, displayMonth, formatMoney, localDate } from '../api';
import DialogoFormulario from './DialogoFormulario.vue';
import ReportesDePago from './ReportesDePago.vue';

defineProps({ user: { type: Object, required: true }, sessionError: { type: String, default: '' } });
defineEmits(['logout']);
const data = ref(null);
const propertyId = ref(null);
const property = computed(() => data.value?.properties.find(item => item.id === propertyId.value));
const form = ref(null);
const proof = ref(null);
const rate = ref(null);
const rateError = ref('');
const busy = ref(false);
const refreshing = ref(false);
const notice = ref('');
const error = ref('');
const formError = ref('');

async function refresh() {
    refreshing.value = true;
    error.value = '';
    try {
        data.value = await api('/api/resident');
        if (!property.value) propertyId.value = data.value.properties[0]?.id;
    } catch (failure) {
        error.value = failure.message;
    } finally {
        refreshing.value = false;
    }
}

function reportPayment() {
    proof.value = null;
    formError.value = '';
    form.value = { property_id: propertyId.value, paid_on: localDate(), bank_account_id: data.value.banks[0]?.id ?? '', reference: '', amount_bs: '' };
}

let rateRequest = 0;
async function fetchRate() {
    const request = ++rateRequest;
    const date = form.value?.paid_on;
    rate.value = null;
    rateError.value = '';
    if (!date || date > localDate()) return;
    try {
        const result = await api(`/api/rates/${date}`);
        if (request === rateRequest) rate.value = result;
    } catch (failure) {
        if (request === rateRequest) rateError.value = failure.status === 422 ? 'La tasa de esta fecha aún no está disponible. Puedes reintentar o solicitarla a la administración.' : failure.message;
    }
}
watch(() => form.value?.paid_on, fetchRate);
onMounted(refresh);

async function submit() {
    if (busy.value || !rate.value) return;
    formError.value = '';
    if (!proof.value || proof.value.size > 2 * 1024 * 1024) {
        formError.value = 'Selecciona una captura JPG o PNG de hasta 2 MB.';
        return;
    }
    busy.value = true;
    try {
        const body = new FormData();
        for (const [key, value] of Object.entries(form.value)) body.append(key, value);
        body.append('proof', proof.value);
        await api('/api/payment-submissions', { method: 'POST', body });
        form.value = null;
        notice.value = 'Transferencia recibida. Podrás ver el resultado en Mis pagos reportados.';
        await refresh();
    } catch (failure) {
        formError.value = failure.message;
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <main class="workspace resident-workspace">
        <header class="page-heading">
            <div><p class="eyebrow">{{ data?.settings.condominium_name }}</p><h1>Mi estado de cuenta</h1><p class="muted">{{ user.name }} · Residente</p></div>
            <div class="button-row">
                <button class="button secondary" :disabled="refreshing" @click="refresh">Actualizar</button>
                <button class="button secondary" @click="$emit('logout')">Cerrar sesión</button>
            </div>
        </header>
        <p v-if="error || sessionError" class="alert error" role="alert">{{ error || sessionError }}</p>
        <p v-if="notice" class="alert success" role="status">{{ notice }}</p>
        <p v-if="refreshing && !data" role="status">Cargando estado de cuenta…</p>
        <template v-if="property">
            <div class="period-selector"><label>Inmueble
                <select v-model="propertyId"><option v-for="item in data.properties" :key="item.id" :value="item.id">{{ item.code }}</option></select>
            </label></div>
            <section class="panel">
                <div class="panel-heading"><h2>{{ property.code }}</h2><a class="button secondary" :href="property.statement_url">Descargar estado de cuenta</a></div>
                <div class="statement-summary">
                    <div><span>Deuda pendiente</span><strong>{{ formatMoney(property.debt_usd_cents) }}</strong></div>
                    <div><span>Saldo a favor</span><strong>{{ formatMoney(property.credit_usd_cents) }}</strong></div>
                </div>
                <div class="panel-heading">
                    <p class="bank-instructions">{{ data.settings.bank_instructions }}</p>
                    <button v-if="property.active && data.banks.length" class="button primary" @click="reportPayment">Reportar transferencia</button>
                    <p v-else class="muted">Consulta a la administración para habilitar pagos a este TH.</p>
                </div>
            </section>
            <ReportesDePago resident :reports="data.submissions.filter(item => item.property_id === property.id)" :properties="data.properties" :banks="data.banks" />
            <section class="panel">
                <div class="panel-heading"><h2>Anticipos y cargos</h2></div>
                <div class="table-scroll"><table><thead><tr><th>Concepto</th><th>Cuota</th><th>Pendiente</th><th>Anticipo</th></tr></thead>
                    <tbody><tr v-for="charge in property.charges" :key="charge.id">
                        <td>{{ charge.month ? displayMonth(charge.month) : charge.description }}<small class="cell-subtext">{{ displayDate(charge.charged_on) }}</small></td>
                        <td>{{ formatMoney(charge.amount_usd_cents) }}</td><td>{{ formatMoney(charge.outstanding_usd_cents) }}</td>
                        <td><a v-if="charge.document_url" :href="charge.document_url">Descargar PDF</a></td>
                    </tr><tr v-if="!property.charges.length"><td colspan="4" class="empty-cell">Este TH aún no tiene cargos.</td></tr></tbody>
                </table></div>
            </section>
            <section class="panel">
                <div class="panel-heading"><h2>Historial de abonos</h2></div>
                <div class="table-scroll"><table><thead><tr><th>Fecha</th><th>Referencia</th><th>Tasa Bs/USD</th><th>Abono acreditado</th><th>Recibo</th></tr></thead>
                    <tbody><tr v-for="credit in property.credits" :key="credit.id">
                        <td>{{ displayDate(credit.credited_on) }}</td><td>{{ credit.reference ?? 'Saldo inicial' }}</td><td>{{ credit.rate_micros ? credit.rate_micros / 1000000 : '—' }}</td>
                        <td>{{ formatMoney(credit.amount_usd_cents) }}</td><td><a v-if="credit.receipt_url" :href="credit.receipt_url">Descargar PDF</a></td>
                    </tr><tr v-if="!property.credits.length"><td colspan="5" class="empty-cell">Aún no hay abonos acreditados.</td></tr></tbody>
                </table></div>
            </section>
        </template>
        <p v-else-if="data" class="empty-cell">Tu cuenta aún no tiene un TH asignado. Contacta a la administración.</p>
    </main>
    <DialogoFormulario v-if="form" :title="`Reportar transferencia · ${property.code}`" submit-label="Enviar para verificar" :busy="busy" :submit-disabled="!rate" :error="formError" @submit="submit" @close="form = null">
        <div class="form-grid">
            <label>Fecha de transferencia<input v-model="form.paid_on" type="date" required :max="localDate()"></label>
            <label>Cuenta de destino<select v-model="form.bank_account_id" required><option v-for="bank in data.banks" :key="bank.id" :value="bank.id">{{ bank.name }}</option></select></label>
            <div class="full-width alert info" role="status">
                <div v-if="rate">Tasa del {{ displayDate(form.paid_on) }} · {{ rate.rate_micros / 1000000 }} Bs/USD
                    <small class="cell-subtext">{{ rate.source }} · Referencia del {{ displayDate(rate.reference_date) }}</small>
                    <small v-if="property.debt_usd_cents" class="cell-subtext">Para saldar tu deuda a esta tasa, transfiere {{ formatMoney(Math.round(property.debt_usd_cents * rate.rate_micros / 1000000), 'VES') }}.</small>
                </div>
                <span v-else-if="rateError">{{ rateError }} <button type="button" class="button secondary" @click="fetchRate">Reintentar</button></span>
                <span v-else>{{ form.paid_on ? 'Consultando la tasa…' : 'Selecciona la fecha del pago.' }}</span>
            </div>
            <label>Referencia bancaria<input v-model.trim="form.reference" maxlength="100" required></label>
            <label>Importe transferido en Bs<input v-model="form.amount_bs" type="number" min="0.01" max="1000000000" step="0.01" required></label>
            <p v-if="rate && form.amount_bs" class="full-width">Abono al aprobarse · {{ formatMoney(Math.round(Number(form.amount_bs) * 100000000 / rate.rate_micros)) }}</p>
            <label class="full-width">Captura del comprobante (JPG o PNG, hasta 2 MB)<input required type="file" accept="image/jpeg,image/png" @change="proof = $event.target.files[0]"></label>
        </div>
    </DialogoFormulario>
</template>
