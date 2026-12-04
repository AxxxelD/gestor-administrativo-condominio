<script setup>
import { computed, ref } from 'vue';
import { api } from '../api';

const params = new URLSearchParams(window.location.hash.slice(1));
const invitation = params.get('invitacion');
const token = params.get('token');
const email = ref(params.get('email') ?? '');
if (window.location.hash) window.history.replaceState(null, '', window.location.pathname);
const password = ref('');
const confirmation = ref('');
const busy = ref(false);
const message = ref('');
const error = ref('');
const title = computed(() => invitation ? 'Activar mi cuenta de residente' : token ? 'Elegir mi contraseña' : 'Recuperar mi acceso');

async function submit() {
    if (busy.value) return;
    error.value = '';
    if (token && password.value !== confirmation.value) {
        error.value = 'Las contraseñas deben coincidir.';
        return;
    }
    busy.value = true;
    try {
        let path = '/api/access/recover';
        const body = { email: email.value };
        if (invitation) {
            path = '/api/access/claim';
            body.invitation = invitation;
        } else if (token) {
            path = '/api/access/password';
            Object.assign(body, { token, password: password.value, password_confirmation: confirmation.value });
        }
        const result = await api(path, { method: 'POST', body });
        message.value = result.message;
        password.value = '';
        confirmation.value = '';
    } catch (failure) {
        error.value = Object.values(failure.errors ?? {}).flat().join(' ') || failure.message;
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <main class="account-access login-form-panel">
        <form class="login-form" @submit.prevent="submit">
            <h1>{{ title }}</h1>
            <p v-if="message" class="alert success" role="status">{{ message }}</p>
            <template v-else>
                <p v-if="invitation" class="muted">Escribe el correo que usarás para este TH. Te enviaremos un enlace privado para confirmarlo.</p>
                <p v-if="error" class="alert error" role="alert">{{ error }}</p>
                <label>Correo electrónico<input v-model.trim="email" type="email" autocomplete="email" :readonly="!!token" required></label>
                <template v-if="token">
                    <label>Contraseña (mínimo 12 caracteres)<input v-model="password" type="password" minlength="12" maxlength="72" autocomplete="new-password" required></label>
                    <label>Confirmar contraseña<input v-model="confirmation" type="password" minlength="12" maxlength="72" autocomplete="new-password" required></label>
                </template>
                <button class="button primary" :disabled="busy">{{ busy ? 'Procesando…' : token ? 'Guardar contraseña' : 'Enviar enlace a mi correo' }}</button>
            </template>
            <a href="/login">Volver al inicio de sesión</a>
        </form>
    </main>
</template>
