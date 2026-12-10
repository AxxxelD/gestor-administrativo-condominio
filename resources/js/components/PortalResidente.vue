<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import {
    AlertCircle, Building2, CheckCircle2, Download, FileText, Landmark,
    LogOut, Receipt, RefreshCw, Send, X,
} from '@lucide/vue';
import { api, mostrarFecha, mostrarMes, formatearImporte, fechaLocal } from '../api';
import DialogoFormulario from './DialogoFormulario.vue';
import MarcaCondominio from './MarcaCondominio.vue';
import ReportesDePago from './ReportesDePago.vue';
import FechaTransferencia from './FechaTransferencia.vue';
import SelectorInmueble from './SelectorInmueble.vue';

defineProps({ user: { type: Object, required: true }, condominiumName: { type: String, required: true }, bankInstructions: { type: String, default: '' }, sessionError: { type: String, default: '' } });
const emit = defineEmits(['logout', 'settings']);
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
        emit('settings', data.value.settings);
        if (!property.value) propertyId.value = data.value.properties[0]?.id;
    } catch (failure) {
        error.value = failure.message;
    } finally {
        refreshing.value = false;
    }
}

function reportarPago() {
    proof.value = null;
    formError.value = '';
    form.value = { property_id: propertyId.value, paid_on: fechaLocal(), bank_account_id: data.value.banks[0]?.id ?? '', reference: '', amount_bs: '' };
}

let rateRequest = 0;
async function consultarTasa() {
    const request = ++rateRequest;
    const date = form.value?.paid_on;
    rate.value = null;
    rateError.value = '';
    if (!date || date < data.value.earliest_paid_on || date > fechaLocal()) return;
    try {
        const result = await api(`/api/rates/${date}`);
        if (request === rateRequest) rate.value = result;
    } catch (failure) {
        if (request === rateRequest) rateError.value = failure.status === 422 ? 'No se pudo verificar la tasa para esa fecha. Reintenta o consulta a la administración.' : failure.message;
    }
}
watch(() => form.value?.paid_on, consultarTasa);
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
    <a href="#resident-main" class="skip-link">Ir al estado de cuenta</a>
    <main id="resident-main" tabindex="-1" class="workspace resident-workspace" :aria-busy="refreshing || undefined">
        <header class="page-heading resident-header">
            <div class="resident-brand">
                <MarcaCondominio compact />
                <div>
                    <p class="eyebrow">{{ condominiumName }}</p>
                    <h1>Mi estado de cuenta</h1>
                    <p class="muted">{{ user.name }} · Residente</p>
                </div>
            </div>
            <div class="button-row">
                <a href="/acceso/clave" class="button secondary">Cambiar contraseña</a>
                <button type="button" class="button secondary" :aria-busy="refreshing || undefined" :disabled="refreshing" @click="refresh">
                    <RefreshCw :size="16" :class="{ spin: refreshing }" aria-hidden="true" />
                    {{ refreshing ? 'Actualizando…' : 'Actualizar' }}
                </button>
                <button type="button" class="button secondary" @click="$emit('logout')">
                    <LogOut :size="16" aria-hidden="true" />
                    Cerrar sesión
                </button>
            </div>
        </header>
        <div v-if="error || sessionError" class="alert error" role="alert">
            <AlertCircle :size="18" aria-hidden="true" />
            <span class="alert-content">{{ error || sessionError }}</span>
            <button v-if="!data && error" type="button" class="button secondary small-button" @click="refresh">
                Reintentar
            </button>
        </div>
        <div v-if="notice" class="alert success" role="status">
            <CheckCircle2 :size="18" aria-hidden="true" />
            <span class="alert-content">{{ notice }}</span>
            <button type="button" class="icon-button" aria-label="Cerrar confirmación" @click="notice = ''">
                <X :size="16" aria-hidden="true" />
            </button>
        </div>
        <div v-if="refreshing && !data" class="skeleton-stack" role="status" aria-live="polite">
            <span class="sr-only">Cargando estado de cuenta…</span>
            <div class="panel skeleton-card">
                <div class="skeleton-line title" />
                <div class="skeleton-line short" />
                <div class="skeleton-line full" />
            </div>
            <div class="panel skeleton-card">
                <div class="skeleton-line title" />
                <div class="skeleton-line full" />
                <div class="skeleton-line medium" />
            </div>
        </div>
        <template v-if="property">
            <div v-if="data.properties.length > 1" class="period-selector">
                <label>
                    Inmueble
                    <SelectorInmueble v-model="propertyId" :properties="data.properties" />
                </label>
            </div>
            <section class="panel">
                <div class="panel-heading">
                    <div class="resident-summary-header">
                        <h2>{{ property.code }}</h2>
                        <span class="badge" :class="property.debt_usd_cents > 0 ? 'yellow' : 'green'">
                            <AlertCircle v-if="property.debt_usd_cents > 0" :size="13" aria-hidden="true" />
                            <CheckCircle2 v-else :size="13" aria-hidden="true" />
                            {{ property.debt_usd_cents > 0 ? 'Saldo pendiente' : 'Solvente' }}
                        </span>
                    </div>
                    <a class="button secondary" :href="property.statement_url" target="_blank" rel="noopener">
                        <Download :size="16" aria-hidden="true" />
                        Descargar estado de cuenta
                    </a>
                </div>
                <div class="statement-summary">
                    <div>
                        <span>Deuda pendiente</span>
                        <strong class="tabular" :class="property.debt_usd_cents > 0 ? 'amount-due' : 'amount-settled'">
                            {{ formatearImporte(property.debt_usd_cents) }}
                        </strong>
                    </div>
                    <div>
                        <span>Saldo a favor</span>
                        <strong class="tabular" :class="property.credit_usd_cents > 0 ? 'amount-credit' : 'amount-settled'">
                            {{ formatearImporte(property.credit_usd_cents) }}
                        </strong>
                    </div>
                </div>
                <div class="bank-instructions-box">
                    <div class="bank-instructions-content">
                        <span class="bank-instructions-icon" aria-hidden="true">
                            <Landmark :size="18" />
                        </span>
                        <div>
                            <p class="bank-instructions-title">Datos para transferencia</p>
                            <p class="bank-instructions">{{ bankInstructions || 'Consulta con la administración los datos bancarios vigentes.' }}</p>
                        </div>
                    </div>
                    <button v-if="property.active && data.banks.length" type="button" class="button primary" @click="reportarPago">
                        <Send :size="16" aria-hidden="true" />
                        Reportar transferencia
                    </button>
                    <p v-else class="muted small">Consulta a la administración para habilitar pagos a este TH.</p>
                </div>
            </section>
            <ReportesDePago resident :reports="data.submissions.filter(item => item.property_id === property.id)" :properties="data.properties" :banks="data.banks" />
            <section class="panel">
                <div class="panel-heading"><h2>Anticipos y cargos</h2></div>
                <div v-if="property.charges.length" class="table-scroll">
                    <table>
                        <thead>
                            <tr>
                                <th>Concepto</th>
                                <th class="numeric">Cuota</th>
                                <th class="numeric">Pendiente</th>
                                <th><span class="sr-only">Anticipo</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="charge in property.charges" :key="charge.id">
                                <td>
                                    <strong>{{ charge.month ? mostrarMes(charge.month) : charge.description }}</strong>
                                    <small class="cell-subtext">{{ mostrarFecha(charge.charged_on) }}</small>
                                </td>
                                <td class="numeric">{{ formatearImporte(charge.amount_usd_cents) }}</td>
                                <td class="numeric" :class="charge.outstanding_usd_cents > 0 ? 'amount-due' : 'amount-credit'">
                                    {{ formatearImporte(charge.outstanding_usd_cents) }}
                                </td>
                                <td>
                                    <div class="row-actions">
                                        <a v-if="charge.document_url" :href="charge.document_url" target="_blank" rel="noopener" class="text-button">
                                            <Download :size="15" aria-hidden="true" />
                                            Descargar PDF
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div v-else class="empty-state">
                    <FileText :size="28" aria-hidden="true" />
                    <h3>Sin cargos registrados</h3>
                    <p>Este TH aún no tiene anticipos o cargos emitidos en su estado de cuenta.</p>
                </div>
            </section>
            <section class="panel">
                <div class="panel-heading"><h2>Historial de abonos</h2></div>
                <div v-if="property.credits.length" class="table-scroll">
                    <table>
                        <thead>
                            <tr>
                                <th>Fecha</th>
                                <th>Referencia</th>
                                <th class="numeric">Tasa Bs/USD</th>
                                <th class="numeric">Abono acreditado</th>
                                <th><span class="sr-only">Recibo</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="credit in property.credits" :key="credit.id">
                                <td>{{ mostrarFecha(credit.credited_on) }}</td>
                                <td>{{ credit.reference ?? 'Saldo inicial' }}</td>
                                <td class="numeric">{{ credit.rate_micros ? credit.rate_micros / 1000000 : '—' }}</td>
                                <td class="numeric amount-credit">{{ formatearImporte(credit.amount_usd_cents) }}</td>
                                <td>
                                    <div class="row-actions">
                                        <a v-if="credit.receipt_url" :href="credit.receipt_url" target="_blank" rel="noopener" class="text-button">
                                            <Download :size="15" aria-hidden="true" />
                                            Descargar PDF
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div v-else class="empty-state">
                    <Receipt :size="28" aria-hidden="true" />
                    <h3>Aún no hay abonos acreditados</h3>
                    <p>Cuando se apruebe una transferencia reportada, el recibo aparecerá aquí.</p>
                </div>
            </section>
        </template>
        <section v-else-if="data" class="panel empty-state">
            <Building2 :size="30" aria-hidden="true" />
            <h3>Sin inmueble asignado</h3>
            <p>Tu cuenta aún no tiene un TH asignado. Contacta a la administración para vincular tu propiedad.</p>
        </section>
    </main>
    <DialogoFormulario
        v-if="form"
        :title="`Reportar transferencia · ${property.code}`"
        description="Adjunta el comprobante bancario en bolívares para su verificación."
        submit-label="Enviar para verificar"
        :busy="busy"
        :submit-disabled="!rate"
        :error="formError"
        @submit="submit"
        @close="form = null"
    >
        <div class="form-grid">
            <FechaTransferencia v-model="form.paid_on" :min="data.earliest_paid_on" :max="fechaLocal()" />
            <label>
                Cuenta de destino
                <select v-model="form.bank_account_id" required>
                    <option v-for="bank in data.banks" :key="bank.id" :value="bank.id">{{ bank.name }}</option>
                </select>
            </label>
            <div class="full-width alert" :class="rateError ? 'error' : 'info'" role="status">
                <AlertCircle v-if="rateError" :size="18" aria-hidden="true" />
                <span v-if="form.paid_on && (form.paid_on < data.earliest_paid_on || form.paid_on > fechaLocal())" class="alert-content">
                    Selecciona una fecha entre el {{ mostrarFecha(data.earliest_paid_on) }} y hoy.
                </span>
                <div v-else-if="rate" class="alert-content">
                    <strong class="tabular">Tasa del {{ mostrarFecha(form.paid_on) }} · {{ rate.rate_micros / 1000000 }} Bs/USD</strong>
                    <small class="cell-subtext">{{ rate.source }} · Referencia del {{ mostrarFecha(rate.reference_date) }}</small>
                    <small v-if="property.debt_usd_cents" class="cell-subtext tabular">
                        Para saldar tu deuda a esta tasa, transfiere {{ formatearImporte(Math.round(property.debt_usd_cents * rate.rate_micros / 1000000), 'VES') }}.
                    </small>
                </div>
                <div v-else-if="rateError" class="alert-content">
                    {{ rateError }}
                    <div class="button-row" style="margin-top: 8px;">
                        <button type="button" class="button secondary small-button" @click="consultarTasa">
                            <RefreshCw :size="14" aria-hidden="true" />
                            Reintentar
                        </button>
                    </div>
                </div>
                <span v-else class="alert-content">{{ form.paid_on ? 'Consultando la tasa…' : 'Selecciona la fecha del pago.' }}</span>
            </div>
            <label>
                Referencia bancaria
                <input v-model.trim="form.reference" maxlength="100" autocomplete="off" required>
            </label>
            <label>
                Importe transferido en Bs
                <input v-model="form.amount_bs" type="number" min="0.01" max="1000000000" step="0.01" required>
            </label>
            <div v-if="rate && form.amount_bs" class="full-width conversion-preview">
                <span>Abono estimado al aprobarse</span>
                <strong class="tabular">{{ formatearImporte(Math.round(Number(form.amount_bs) * 100000000 / rate.rate_micros)) }}</strong>
            </div>
            <label class="full-width">
                Captura del comprobante (JPG o PNG, hasta 2 MB)
                <input required type="file" accept="image/jpeg,image/png" @change="proof = $event.target.files[0]">
            </label>
        </div>
    </DialogoFormulario>
</template>
