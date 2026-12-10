<script setup>
import { computed, ref } from 'vue';
import {
    CheckCircle2, Clock, Download, ExternalLink, Eye, ImageOff, Receipt, XCircle,
} from '@lucide/vue';
import { api, mostrarFecha, formatearImporte } from '../api';
import DialogoFormulario from './DialogoFormulario.vue';

const props = defineProps({
    reports: { type: Array, required: true },
    properties: { type: Array, required: true },
    banks: { type: Array, required: true },
    canReview: Boolean,
    resident: Boolean,
});
const emit = defineEmits(['reviewed']);
const selected = ref(null);
const decision = ref('');
const reason = ref('');
const details = ref('');
const busy = ref(false);
const error = ref('');
const proofLoading = ref(false);
const proofError = ref(false);
const reasons = ['El pago no corresponde a la cuenta del condominio', 'El pago no llegó a la cuenta', 'Hubo un error en la transacción'];
const labels = { pending: 'Por verificar', approved: 'Aprobado', rejected: 'Rechazado' };
const pendingCount = computed(() => props.reports.filter(item => item.status === 'pending').length);

function codigoInmueble(id) {
    return props.properties.find(p => p.id === id)?.code ?? '—';
}

function nombreBanco(id) {
    return props.banks.find(b => b.id === id)?.name ?? '—';
}

function review(report) {
    selected.value = report;
    decision.value = '';
    reason.value = '';
    details.value = '';
    error.value = '';
    proofError.value = false;
    proofLoading.value = Boolean(report.proof_available);
}

async function save() {
    if (busy.value) return;
    busy.value = true;
    error.value = '';
    try {
        const result = await api(`/api/payment-submissions/${selected.value.id}/review`, {
            method: 'POST',
            body: { status: decision.value, reason: reason.value === 'other' ? details.value : reason.value },
        });
        selected.value = null;
        emit('reviewed', result.message);
    } catch (failure) {
        error.value = failure.message;
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <section class="panel payment-reports">
        <div class="panel-heading">
            <div class="resident-summary-header">
                <h2>{{ resident ? 'Mis pagos reportados' : 'Pagos reportados por residentes' }}</h2>
                <span v-if="pendingCount" class="badge yellow">
                    <Clock :size="13" aria-hidden="true" />
                    {{ pendingCount }} por verificar
                </span>
            </div>
        </div>
        <div v-if="reports.length" class="table-scroll">
            <table>
                <thead>
                    <tr>
                        <th>TH y referencia</th>
                        <th>Transferencia</th>
                        <th class="numeric">Importe</th>
                        <th>Resultado</th>
                        <th>Comprobante</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="report in reports" :key="report.id">
                        <td>
                            <strong class="property-code">{{ codigoInmueble(report.property_id) }}</strong>
                            <small v-if="report.resident" class="cell-subtext">{{ report.resident.name }}</small>
                            <small class="cell-subtext">{{ report.reference }}</small>
                        </td>
                        <td>
                            {{ mostrarFecha(report.paid_on) }}
                            <small class="cell-subtext">{{ nombreBanco(report.bank_account_id) }}</small>
                        </td>
                        <td class="numeric">
                            <strong>{{ formatearImporte(report.amount_bs_cents, 'VES') }}</strong>
                            <small class="cell-subtext">{{ formatearImporte(report.amount_usd_cents) }} · {{ report.rate_micros / 1000000 }} Bs/USD</small>
                        </td>
                        <td>
                            <span
                                class="badge"
                                :class="{
                                    yellow: report.status === 'pending',
                                    green: report.status === 'approved' && report.payment?.status !== 'voided',
                                    danger: report.status === 'rejected',
                                    neutral: report.payment?.status === 'voided',
                                }"
                            >
                                <Clock v-if="report.status === 'pending'" :size="13" aria-hidden="true" />
                                <CheckCircle2 v-else-if="report.status === 'approved' && report.payment?.status !== 'voided'" :size="13" aria-hidden="true" />
                                <XCircle v-else-if="report.status === 'rejected'" :size="13" aria-hidden="true" />
                                {{ report.payment?.status === 'voided' ? 'Anulado' : labels[report.status] }}
                            </span>
                            <small v-if="report.reason" class="cell-subtext">{{ report.reason }}</small>
                            <div v-if="canReview && report.status === 'pending'">
                                <button type="button" class="button secondary small-button" @click="review(report)">
                                    Revisar
                                </button>
                            </div>
                        </td>
                        <td>
                            <span v-if="!report.proof_available" class="muted small">Plazo de conservación vencido</span>
                            <a
                                v-else-if="canReview || resident"
                                :href="`/api/payment-submissions/${report.id}/proof`"
                                class="text-button"
                                target="_blank"
                                rel="noopener"
                            >
                                <Eye :size="15" aria-hidden="true" />
                                Ver captura
                            </a>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <div v-else class="empty-state">
            <Receipt :size="28" aria-hidden="true" />
            <h3>Sin transferencias reportadas</h3>
            <p>{{ resident ? 'Cuando reportes una transferencia, podrás seguir su verificación aquí.' : 'Las transferencias enviadas por los residentes aparecerán aquí para su revisión.' }}</p>
        </div>
    </section>
    <DialogoFormulario
        v-if="selected"
        wide
        title="Verificar transferencia"
        description="Contrasta el comprobante bancario con la referencia y el monto recibido antes de confirmar."
        submit-label="Confirmar decisión"
        :submit-tone="decision === 'rejected' ? 'danger' : 'primary'"
        :error="error"
        :busy="busy"
        @submit="save"
        @close="selected = null"
    >
        <div class="review-layout">
            <div class="proof-viewer">
                <div class="proof-summary-card">
                    <strong class="property-code">{{ codigoInmueble(selected.property_id) }} · {{ selected.reference }}</strong>
                    <span class="muted small">
                        {{ mostrarFecha(selected.paid_on) }} · {{ nombreBanco(selected.bank_account_id) }}
                    </span>
                    <span v-if="selected.resident" class="muted small">Reportado por {{ selected.resident.name }}</span>
                    <div class="proof-summary-amounts">
                        <strong>{{ formatearImporte(selected.amount_bs_cents, 'VES') }}</strong>
                        <span class="amount-credit">{{ formatearImporte(selected.amount_usd_cents) }}</span>
                    </div>
                </div>
                <div class="proof-preview-frame">
                    <div v-if="selected.proof_available && !proofError">
                        <div v-if="proofLoading" class="proof-fallback" role="status">
                            <span>Cargando vista previa del comprobante…</span>
                        </div>
                        <img
                            :src="`/api/payment-submissions/${selected.id}/proof`"
                            :alt="`Comprobante de transferencia ${selected.reference}`"
                            class="proof-preview-image"
                            @load="proofLoading = false"
                            @error="proofLoading = false; proofError = true"
                        />
                    </div>
                    <div v-else class="proof-fallback">
                        <ImageOff :size="26" aria-hidden="true" />
                        <span>
                            {{ selected.proof_available ? 'No se pudo previsualizar la captura aquí.' : 'El plazo de conservación de la captura venció.' }}
                        </span>
                    </div>
                </div>
                <div v-if="selected.proof_available" class="button-row">
                    <a
                        class="button secondary small-button"
                        :href="`/api/payment-submissions/${selected.id}/proof`"
                        target="_blank"
                        rel="noopener"
                    >
                        <ExternalLink :size="15" aria-hidden="true" />
                        Abrir captura
                    </a>
                    <a
                        class="button secondary small-button"
                        :href="`/api/payment-submissions/${selected.id}/proof`"
                        :download="`comprobante-${selected.id}`"
                    >
                        <Download :size="15" aria-hidden="true" />
                        Descargar captura
                    </a>
                </div>
            </div>
            <div class="review-form-panel">
                <label>
                    Decisión
                    <select v-model="decision" required>
                        <option value="" disabled>Seleccionar</option>
                        <option value="approved">Aprobar y acreditar al TH</option>
                        <option value="rejected">Rechazar pago</option>
                    </select>
                </label>
                <label v-if="decision === 'rejected'">
                    Motivo para el residente
                    <select v-model="reason" required>
                        <option value="" disabled>Seleccionar motivo</option>
                        <option v-for="option in reasons" :key="option">{{ option }}</option>
                        <option value="other">Otro motivo</option>
                    </select>
                </label>
                <label v-if="decision === 'rejected' && reason === 'other'">
                    Explica el motivo
                    <textarea v-model.trim="details" rows="4" required minlength="3" maxlength="500" placeholder="Detalla por qué no se pudo aprobar el pago"></textarea>
                </label>
                <p v-if="decision === 'approved'" class="form-help">
                    Se registrará el pago en la cuenta bancaria seleccionada y se enviará el recibo al residente.
                </p>
            </div>
        </div>
    </DialogoFormulario>
</template>
