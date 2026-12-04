<script setup>
import { ref } from 'vue';
import { api, displayDate, formatMoney } from '../api';
import DialogoFormulario from './DialogoFormulario.vue';

defineProps({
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
const reasons = ['El pago no corresponde a la cuenta del condominio', 'El pago no llegó a la cuenta', 'Hubo un error en la transacción'];
const labels = { pending: 'Por verificar', approved: 'Aprobado', rejected: 'Rechazado' };

function review(report) {
    selected.value = report;
    decision.value = '';
    reason.value = '';
    details.value = '';
    error.value = '';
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
        <div class="panel-heading"><h2>{{ resident ? 'Mis pagos reportados' : 'Pagos reportados por residentes' }}</h2></div>
        <div v-if="reports.length" class="table-scroll">
            <table>
                <thead><tr><th>TH y referencia</th><th>Transferencia</th><th>Importe</th><th>Resultado</th><th>Comprobante</th></tr></thead>
                <tbody>
                    <tr v-for="report in reports" :key="report.id">
                        <td><strong>{{ properties.find(p => p.id === report.property_id)?.code }}</strong><small v-if="report.resident" class="cell-subtext">{{ report.resident.name }}</small><small class="cell-subtext">{{ report.reference }}</small></td>
                        <td>{{ displayDate(report.paid_on) }}<small class="cell-subtext">{{ banks.find(b => b.id === report.bank_account_id)?.name }}</small></td>
                        <td>{{ formatMoney(report.amount_bs_cents, 'VES') }}<small class="cell-subtext">{{ formatMoney(report.amount_usd_cents) }} · {{ report.rate_micros / 1000000 }} Bs/USD</small></td>
                        <td>
                            <span class="badge" :class="{ yellow: report.status === 'pending', green: report.status === 'approved' && report.payment?.status !== 'voided', neutral: report.status === 'rejected' || report.payment?.status === 'voided' }">
                                {{ report.payment?.status === 'voided' ? 'Anulado' : labels[report.status] }}
                            </span>
                            <small v-if="report.reason" class="cell-subtext">{{ report.reason }}</small>
                            <button v-if="canReview && report.status === 'pending'" class="button secondary" @click="review(report)">Revisar</button>
                        </td>
                        <td>
                            <span v-if="!report.proof_available">Plazo de conservación vencido</span>
                            <a v-else-if="canReview || resident" :href="`/api/payment-submissions/${report.id}/proof`" class="text-link" target="_blank" rel="noopener">Ver captura</a>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p v-else class="empty-cell">Aún no hay transferencias reportadas.</p>
    </section>
    <DialogoFormulario v-if="selected" title="Verificar transferencia" submit-label="Confirmar decisión" :error="error" :busy="busy" @submit="save" @close="selected = null">
        <div class="form-grid">
            <p class="full-width">{{ properties.find(p => p.id === selected.property_id)?.code }} · {{ selected.reference }} · {{ displayDate(selected.paid_on) }}<br>{{ formatMoney(selected.amount_bs_cents, 'VES') }} · {{ formatMoney(selected.amount_usd_cents) }}</p>
            <div class="full-width button-row">
                <a class="button secondary" :href="`/api/payment-submissions/${selected.id}/proof`" target="_blank" rel="noopener">Abrir captura</a>
                <a class="button secondary" :href="`/api/payment-submissions/${selected.id}/proof`" :download="`comprobante-${selected.id}`">Descargar captura</a>
            </div>
            <label class="full-width">Decisión
                <select v-model="decision" required><option value="" disabled>Seleccionar</option><option value="approved">Aprobar y acreditar al TH</option><option value="rejected">Rechazar pago</option></select>
            </label>
            <label v-if="decision === 'rejected'" class="full-width">Motivo para el residente
                <select v-model="reason" required><option value="" disabled>Seleccionar motivo</option><option v-for="option in reasons" :key="option">{{ option }}</option><option value="other">Otro motivo</option></select>
            </label>
            <label v-if="decision === 'rejected' && reason === 'other'" class="full-width">Explica el motivo
                <textarea v-model.trim="details" required minlength="3" maxlength="500"></textarea>
            </label>
        </div>
    </DialogoFormulario>
</template>
