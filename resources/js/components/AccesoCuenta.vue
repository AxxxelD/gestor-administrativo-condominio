<script setup>
import { computed, ref } from 'vue';
import {
    AlertCircle, ArrowLeft, ArrowRight, CheckCircle2, Eye, EyeOff, KeyRound,
    LoaderCircle, MailCheck, ShieldCheck,
} from '@lucide/vue';
import MarcaCondominio from './MarcaCondominio.vue';
import IlustracionTerrazas from './IlustracionTerrazas.vue';
import { api } from '../api';

defineProps({ condominiumName: { type: String, required: true } });

const params = new URLSearchParams(window.location.hash.slice(1));
const changePassword = window.location.pathname === '/acceso/clave';
const currentPassword = ref('');
const invitation = params.get('invitacion');
const token = params.get('token');
const choosingPassword = changePassword || Boolean(token);
const email = ref(params.get('email') ?? '');
if (window.location.hash) window.history.replaceState(null, '', window.location.pathname);
const password = ref('');
const confirmation = ref('');
const showPassword = ref(false);
const showConfirmation = ref(false);
const busy = ref(false);
const message = ref('');
const error = ref('');
const title = computed(() => changePassword ? 'Cambiar mi contraseña' : invitation ? 'Activar mi cuenta de residente' : token ? 'Elegir mi contraseña' : 'Recuperar mi acceso');
const subtitle = computed(() => {
    if (changePassword) return 'Confirma tu contraseña actual. Al guardar el cambio, vuelve a iniciar sesión.';
    if (invitation) return 'Escribe el correo que usarás para este TH. Te enviaremos un enlace privado para confirmarlo.';
    if (token) return 'Elige una contraseña segura de al menos 12 caracteres para acceder a tu cuenta.';
    return 'Indica tu correo registrado y te enviaremos un enlace privado para restablecer tu contraseña.';
});
const passwordsMismatch = computed(() => Boolean(choosingPassword && confirmation.value && password.value !== confirmation.value));

async function submit() {
    if (busy.value) return;
    error.value = '';
    if (choosingPassword && password.value !== confirmation.value) {
        error.value = 'Las contraseñas deben coincidir.';
        return;
    }
    busy.value = true;
    try {
        let path = '/api/access/recover';
        const body = { email: email.value };
        if (changePassword) {
            path = '/api/access/change-password';
            Object.assign(body, { current_password: currentPassword.value, password: password.value, password_confirmation: confirmation.value });
        } else if (invitation) {
            path = '/api/access/claim';
            body.invitation = invitation;
        } else if (token) {
            path = '/api/access/password';
            Object.assign(body, { token, password: password.value, password_confirmation: confirmation.value });
        }
        const result = await api(path, { method: 'POST', body });
        message.value = result.message;
        password.value = '';
        currentPassword.value = '';
        confirmation.value = '';
    } catch (failure) {
        error.value = Object.values(failure.errors ?? {}).flat().join(' ') || failure.message;
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <div class="login-screen account-access">
        <section class="login-intro">
            <MarcaCondominio href="/login" size="lg" :label="condominiumName" />
            <div class="login-message">
                <span class="eyebrow">Acceso seguro</span>
                <h1>
                    {{ invitation ? 'Activa tu portal de residente.' : choosingPassword ? 'Protege tu acceso.' : 'Recupera tu ingreso.' }}
                </h1>
                <p>
                    Gestiona tus avisos de cobro, reporta transferencias y consulta tu estado de cuenta en un solo lugar.
                </p>
                <IlustracionTerrazas />
            </div>
            <p class="login-footer">
                Gestión del condominio
            </p>
        </section>
        <main class="login-form-panel">
            <form class="login-form" :aria-busy="busy || undefined" @submit.prevent="submit">
                <span class="login-icon" aria-hidden="true">
                    <MailCheck v-if="invitation" :size="25" />
                    <KeyRound v-else-if="choosingPassword" :size="25" />
                    <ShieldCheck v-else :size="25" />
                </span>
                <h1>{{ title }}</h1>
                <p class="muted">{{ subtitle }}</p>
                <div v-if="message" class="alert success" role="status">
                    <CheckCircle2 :size="18" aria-hidden="true" />
                    <span class="alert-content">{{ message }}</span>
                </div>
                <template v-else>
                    <div v-if="error" class="alert error" role="alert">
                        <AlertCircle :size="18" aria-hidden="true" />
                        <span class="alert-content">{{ error }}</span>
                    </div>
                    <label v-if="changePassword">
                        Contraseña actual
                        <input v-model="currentPassword" type="password" autocomplete="current-password" required>
                    </label>
                    <label v-else>
                        Correo electrónico
                        <input
                            v-model.trim="email"
                            type="email"
                            autocomplete="email"
                            placeholder="nombre@correo.com"
                            :readonly="!!token"
                            required
                        >
                    </label>
                    <template v-if="choosingPassword">
                        <label>
                            Contraseña
                            <div class="password-field">
                                <input
                                    v-model="password"
                                    :type="showPassword ? 'text' : 'password'"
                                    minlength="12"
                                    maxlength="72"
                                    autocomplete="new-password"
                                    placeholder="Mínimo 12 caracteres"
                                    required
                                >
                                <button
                                    type="button"
                                    class="icon-button password-toggle"
                                    :aria-label="showPassword ? 'Ocultar contraseña' : 'Mostrar contraseña'"
                                    :aria-pressed="String(showPassword)"
                                    @click="showPassword = !showPassword"
                                >
                                    <EyeOff v-if="showPassword" :size="17" aria-hidden="true" />
                                    <Eye v-else :size="17" aria-hidden="true" />
                                </button>
                            </div>
                            <span class="form-help">Usa al menos 12 caracteres combinando letras y números.</span>
                        </label>
                        <label>
                            Confirmar contraseña
                            <div class="password-field">
                                <input
                                    v-model="confirmation"
                                    :type="showConfirmation ? 'text' : 'password'"
                                    minlength="12"
                                    maxlength="72"
                                    autocomplete="new-password"
                                    placeholder="Repite tu contraseña"
                                    :aria-invalid="passwordsMismatch ? 'true' : undefined"
                                    required
                                >
                                <button
                                    type="button"
                                    class="icon-button password-toggle"
                                    :aria-label="showConfirmation ? 'Ocultar confirmación' : 'Mostrar confirmación'"
                                    :aria-pressed="String(showConfirmation)"
                                    @click="showConfirmation = !showConfirmation"
                                >
                                    <EyeOff v-if="showConfirmation" :size="17" aria-hidden="true" />
                                    <Eye v-else :size="17" aria-hidden="true" />
                                </button>
                            </div>
                            <span v-if="passwordsMismatch" class="field-error">Las contraseñas no coinciden.</span>
                        </label>
                    </template>
                    <button
                        type="submit"
                        class="button primary login-submit"
                        :aria-busy="busy || undefined"
                        :disabled="busy"
                    >
                        <LoaderCircle v-if="busy" class="spin" :size="18" aria-hidden="true" />
                        {{ busy ? 'Procesando…' : choosingPassword ? 'Guardar contraseña' : 'Enviar enlace a mi correo' }}
                        <ArrowRight v-if="!busy" :size="18" aria-hidden="true" />
                    </button>
                </template>
                <a href="/login" class="login-back-link">
                    <ArrowLeft :size="16" aria-hidden="true" />
                    Volver al inicio de sesión
                </a>
            </form>
        </main>
    </div>
</template>
