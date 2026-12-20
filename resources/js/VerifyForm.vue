<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';

const props = defineProps({
    initialReference: { type: String, default: '' },
    base: { type: String, required: true },
    csrf: { type: String, required: true },
    resendSeconds: { type: Number, required: true },
});

const reference = ref(props.initialReference);
const otp = ref('');
const busy = ref('');
const error = ref('');
const notice = ref('');
const seconds = ref(0);
let endsAt = 0;
let timer;

const validReference = computed(() => /^[A-Fa-f0-9]{32}$/.test(reference.value.trim()));

function tick() {
    seconds.value = Math.max(0, Math.ceil((endsAt - Date.now()) / 1000));
}

onMounted(() => { timer = window.setInterval(tick, 500); });
onUnmounted(() => window.clearInterval(timer));

async function submit(action) {
    if (busy.value) return;

    error.value = '';
    notice.value = '';

    if (!validReference.value) {
        error.value = 'Enter the 32-character pickup reference from your email.';
        return;
    }

    if (action === 'verify' && !/^[0-9]{6}$/.test(otp.value)) {
        error.value = 'Enter the six-digit verification code.';
        return;
    }

    busy.value = action;

    try {
        const response = await fetch(props.base + (action === 'verify' ? '/verify' : '/verify/resend'), {
            method: 'POST',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': props.csrf },
            body: JSON.stringify({ pickup_reference: reference.value.trim(), ...(action === 'verify' ? { otp: otp.value } : {}) }),
        });

        if (response.status === 429) {
            error.value = 'Too many requests. Please wait and try again.';
            return;
        }

        if (response.status === 419) {
            error.value = 'Your session expired. Refresh this page and try again.';
            return;
        }

        const result = await response.json();
        if (!response.ok) {
            error.value = response.status === 422 ? result.message : 'The request could not be completed. Try again shortly.';
        } else if (action === 'verify') {
            window.location.assign(result.redirect);
        } else {
            notice.value = result.message;
            endsAt = Date.now() + props.resendSeconds * 1000;
            tick();
        }
    } catch {
        error.value = 'The request could not be completed. Try again shortly.';
    } finally {
        busy.value = '';
    }
}
</script>

<template>
    <form class="form-stack" @submit.prevent="submit('verify')">
        <label>
            Pickup reference
            <input v-model="reference" type="text" maxlength="32" spellcheck="false" autocomplete="off" required>
        </label>
        <label>
            Verification code
            <input v-model="otp" class="otp-input" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6"
                   pattern="[0-9]{6}" placeholder="000000" required>
        </label>
        <p v-if="error" role="alert" class="notice error">{{ error }}</p>
        <p v-if="notice" role="status" class="notice">{{ notice }}</p>
        <button class="button primary" type="submit" :disabled="Boolean(busy)">{{ busy === 'verify' ? 'Confirming pickup…' : 'Verify & release locker' }}</button>
        <button class="button secondary" type="button" :disabled="Boolean(busy) || seconds > 0" @click="submit('resend')">
            {{ busy === 'resend' ? 'Requesting…' : seconds > 0 ? 'Resend available in ' + seconds + 's' : 'Resend code' }}
        </button>
    </form>
</template>
