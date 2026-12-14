
<script setup>
import { computed, nextTick, ref } from 'vue';
import RecordTable from './RecordTable.vue';
import VerifyForm from './VerifyForm.vue';

const { page, base, data, user, errors, old, status } = window.portal;
const csrf = document.querySelector('meta[name="csrf-token"]').content;

const admin = page === 'reserved' || [
    'dashboard',
    'parcels',
    'parcel-form',
    'parcel',
    'notifications'
].includes(page);

const parcel = data.parcel;
const drawer = ref(false);
const saving = ref(false);
const dialog = ref(null);
const confirmation = ref('');

const parcelUrl = computed(() =>
    base + '/admin/parcels' + (parcel ? '/' + parcel.id : '')
);

const labels = {
    pending: 'Pending',
    ready_for_pickup: 'Ready for pickup',
    collected: 'Collected',
    cancelled: 'Cancelled',
};

const titles = {
    dashboard: 'Dashboard',
    parcels: 'Parcels',
    parcel: 'Parcel details',
    notifications: 'Notification history',
    reserved: 'Security administrator',
    'parcel-form': parcel ? 'Edit parcel' : 'Register parcel',
};

const fields = [
    { name: 'tracking_number', label: 'Tracking number', max: 100, required: true },
    { name: 'recipient_name', label: 'Recipient name', max: 255, required: true },
    { name: 'recipient_email', label: 'Recipient email', type: 'email', max: 255, required: true },
    { name: 'recipient_phone', label: 'Recipient phone', type: 'tel', max: 32 },
];

const formatDate = value => value
    ? new Intl.DateTimeFormat(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short'
    }).format(new Date(value))
    : '—';

function fieldValue(name) {
    return old[name] ?? parcel?.[name] ?? '';
}

async function confirm(action) {
    confirmation.value = action;
    await nextTick();
    dialog.value.showModal();
}
</script>

<template>
    <div v-if="!admin" class="public-shell">
        <header class="public-nav">
            <a class="wordmark" :href="base + '/'">
                <span class="brand-icon" aria-hidden="true"></span>
                Parcel Portal
            </a>

            <a
                class="button secondary"
                :href="base + (user ? (user.role === 'customer' ? '/customer/dashboard' : '/admin') : '/login')"
            >
                {{ user ? 'Dashboard' : 'Sign in' }}
            </a>
        </header>

        <main v-if="page === 'home'" class="hero">
            <div>
                <h1>Verify your parcel pickup</h1>
                <p>Use the pickup reference and six-digit code in your email to verify your parcel.</p>
                <a class="button primary" :href="base + '/verify'">
                    Verify pickup <span aria-hidden="true">→</span>
                </a>
            </div>

            <div class="hero-art" aria-hidden="true">
                <div class="parcel-art"><i></i></div>
                <div class="art-check">✓</div>
            </div>
        </main>

        <main v-else class="public-content">

            <!-- Login Page -->
            <section v-if="page === 'login'" class="card public-card">
                <h1>Sign in</h1>
                <p class="muted">Sign in to access your Parcel Portal account.</p>

                <form
                    class="form-stack"
                    method="post"
                    :action="base + '/login'"
                    @formdata="saving = true"
                >
                    <input type="hidden" name="_token" :value="csrf">

                    <label>
                        Email address
                        <input
                            type="email"
                            name="email"
                            autocomplete="username"
                            :value="old.email"
                            required
                        >
                        <small v-if="errors.email" class="field-error">
                            {{ errors.email[0] }}
                        </small>
                    </label>

                    <label>
                        Password
                        <input
                            type="password"
                            name="password"
                            autocomplete="current-password"
                            required
                        >
                        <small v-if="errors.password" class="field-error">
                            {{ errors.password[0] }}
                        </small>
                    </label>

                    <button class="button primary" :disabled="saving">
                        {{ saving ? 'Signing in…' : 'Sign in' }}
                    </button>
                </form>
            </section>

            <!-- OTP Verification -->
            <section v-if="page === 'verify'" class="card public-card">
                <h1>Verify pickup</h1>
                <p class="muted">Enter the details from your parcel email.</p>

                <VerifyForm
                    :base="base"
                    :csrf="csrf"
                    :resend-seconds="data.resendSeconds"
                />
            </section>

            <!-- Verification Success -->
            <section v-if="page === 'verified'" class="card public-card">
                <div class="success-mark" aria-hidden="true">✓</div>
                <h1>Pickup code verified</h1>
                <p class="muted">Your verification code has been accepted.</p>
                <a class="button primary" :href="base + '/'">Return home</a>
            </section>

            <!-- Customer Dashboard -->
            <section
                v-if="page === 'customer-dashboard'"
                class="card public-card"
            >
                <h1>My Parcels</h1>

                <p class="muted">
                    Welcome, {{ user.name }}. Here are your parcels.
                </p>

                <div v-if="data.parcels && data.parcels.length">
                    <article
                        v-for="item in data.parcels"
                        :key="item.id"
                        class="card records"
                    >
                        <h2>{{ item.tracking_number }}</h2>

                        <p>
                            <strong>Recipient:</strong>
                            {{ item.recipient_name }}
                        </p>

                        <p>
                            <strong>Status:</strong>
                            <span
                                class="status"
                                :data-status="item.status"
                            >
                                {{ labels[item.status] || item.status }}
                            </span>
                        </p>

                        <p>
                            <strong>Registered:</strong>
                            {{ formatDate(item.created_at) }}
                        </p>
                    </article>
                </div>

                <p v-else class="muted">
                    You do not have any parcels yet.
                </p>

                <form method="post" :action="base + '/logout'">
                    <input type="hidden" name="_token" :value="csrf">
                    <button class="button secondary">Sign out</button>
                </form>
            </section>

        </main>
    </div>

    <!-- Admin and Security Admin Pages -->
    <div v-else class="admin-shell">
        <header class="mobile-nav">
            <a class="wordmark" :href="base + '/admin'">
                <span class="brand-icon" aria-hidden="true"></span>
                Parcel Portal
            </a>

            <button
                class="button secondary"
                :aria-expanded="drawer"
                aria-controls="admin-sidebar"
                @click="drawer = !drawer"
            >
                Menu
            </button>
        </header>

        <aside
            id="admin-sidebar"
            class="sidebar"
            :class="{ open: drawer }"
        >
            <a class="wordmark desktop-brand" :href="base + '/admin'">
                <span class="brand-icon" aria-hidden="true"></span>
                Parcel Portal
            </a>

            <nav aria-label="Admin navigation">
                <a
                    :href="base + '/admin'"
                    :aria-current="['dashboard', 'reserved'].includes(page) ? 'page' : undefined"
                >
                    Dashboard
                </a>

                <template v-if="user.role === 'admin'">
                    <a
                        :href="base + '/admin/parcels'"
                        :aria-current="['parcels', 'parcel', 'parcel-form'].includes(page) ? 'page' : undefined"
                    >
                        Parcels
                    </a>

                    <a
                        :href="base + '/admin/notifications'"
                        :aria-current="page === 'notifications' ? 'page' : undefined"
                    >
                        Notifications
                    </a>
                </template>
            </nav>

            <div class="account">
                <span>{{ user.name }}</span>

                <form method="post" :action="base + '/logout'">
                    <input type="hidden" name="_token" :value="csrf">
                    <button class="button secondary">Sign out</button>
                </form>
            </div>
        </aside>

        <main class="workspace">
            <header class="page-header">
                <div>
                    <a
                        v-if="['parcel', 'parcel-form'].includes(page)"
                        class="text-link"
                        :href="base + '/admin/parcels'"
                    >
                        ← Parcels
                    </a>

                    <a
                        v-if="page === 'notifications' && parcel"
                        class="text-link"
                        :href="parcelUrl"
                    >
                        ← {{ parcel.tracking_number }}
                    </a>

                    <h1>{{ titles[page] }}</h1>
                </div>

                <a
                    v-if="['dashboard', 'parcels'].includes(page)"
                    class="button primary"
                    :href="base + '/admin/parcels/create'"
                >
                    Register parcel
                </a>
            </header>

            <p v-if="status" role="status" class="notice">
                {{ status }}
            </p>

            <p v-if="page === 'reserved'" class="muted">
                This account is reserved for security monitoring.
            </p>

            <!-- Admin Dashboard -->
            <template v-if="page === 'dashboard'">
                <div class="metrics">
                    <div class="card metric">
                        <span>Total parcels</span>
                        <strong>{{ data.total }}</strong>
                    </div>

                    <div
                        v-for="(label, key) in labels"
                        :key="key"
                        class="card metric"
                    >
                        <span>{{ label }}</span>
                        <strong>{{ data.counts[key] ?? 0 }}</strong>
                    </div>
                </div>

                <section class="card records">
                    <header>
                        <h2>Recent parcels</h2>
                        <a class="text-link" :href="base + '/admin/parcels'">
                            View parcels
                        </a>
                    </header>

                    <RecordTable :rows="data.parcels" :base="base"/>
                </section>

                <section class="card records">
                    <header>
                        <h2>Recent email notifications</h2>
                        <a class="text-link" :href="base + '/admin/notifications'">
                            View history
                        </a>
                    </header>

                    <RecordTable
                        :rows="data.notifications"
                        :base="base"
                        kind="notifications"
                    />
                </section>
            </template>

            <!-- Parcel List -->
            <section v-if="page === 'parcels'" class="card records">
                <form
                    method="get"
                    :action="base + '/admin/parcels'"
                    class="toolbar"
                >
                    <label>
                        Search parcels
                        <input
                            name="q"
                            :value="data.search"
                            maxlength="100"
                            placeholder="Tracking number, name, or email"
                        >
                    </label>

                    <label>
                        Status
                        <select name="status" :value="data.status">
                            <option value="">All statuses</option>
                            <option
                                v-for="(label, key) in labels"
                                :key="key"
                                :value="key"
                            >
                                {{ label }}
                            </option>
                        </select>
                    </label>

                    <button class="button secondary">Apply filters</button>
                </form>

                <RecordTable
                    :rows="data.parcels.data"
                    :base="base"
                    :paginator="data.parcels"
                />
            </section>

            <!-- Parcel Form -->
            <section v-if="page === 'parcel-form'" class="card form-card">
                <form
                    class="form-stack"
                    method="post"
                    :action="parcelUrl"
                    @formdata="saving = true"
                >
                    <input type="hidden" name="_token" :value="csrf">

                    <input
                        v-if="parcel"
                        type="hidden"
                        name="_method"
                        value="PUT"
                    >

                    <label v-for="field in fields" :key="field.name">
                        {{ field.label }}

                        <input
                            :type="field.type ?? 'text'"
                            :name="field.name"
                            :value="fieldValue(field.name)"
                            :required="field.required"
                            :maxlength="field.max"
                            :aria-invalid="errors[field.name] ? 'true' : undefined"
                        >

                        <small v-if="errors[field.name]" class="field-error">
                            {{ errors[field.name][0] }}
                        </small>
                    </label>

                    <label>
                        Description

                        <textarea
                            name="description"
                            rows="4"
                            maxlength="4000"
                            :value="fieldValue('description')"
                        ></textarea>

                        <small v-if="errors.description" class="field-error">
                            {{ errors.description[0] }}
                        </small>
                    </label>

                    <div class="actions">
                        <button class="button primary" :disabled="saving">
                            {{ saving ? 'Saving…' : parcel ? 'Save changes' : 'Register parcel' }}
                        </button>

                        <a class="button secondary" :href="parcelUrl">
                            Cancel
                        </a>
                    </div>
                </form>
            </section>

            <!-- Parcel Details -->
            <section v-if="page === 'parcel'" class="card form-card">
                <div class="detail-heading">
                    <h2>{{ parcel.tracking_number }}</h2>

                    <span class="status" :data-status="parcel.status">
                        {{ labels[parcel.status] }}
                    </span>
                </div>

                <dl class="details">
                    <div>
                        <dt>Recipient</dt>
                        <dd>{{ parcel.recipient_name }}</dd>
                    </div>

                    <div>
                        <dt>Email address</dt>
                        <dd>{{ parcel.recipient_email }}</dd>
                    </div>

                    <div>
                        <dt>Phone number</dt>
                        <dd>{{ parcel.recipient_phone || '—' }}</dd>
                    </div>

                    <div>
                        <dt>Registered by</dt>
                        <dd>{{ parcel.registrar.name }}</dd>
                    </div>

                    <div>
                        <dt>Registered</dt>
                        <dd>{{ formatDate(parcel.created_at) }}</dd>
                    </div>

                    <div>
                        <dt>Last updated</dt>
                        <dd>{{ formatDate(parcel.updated_at) }}</dd>
                    </div>

                    <div v-if="parcel.ready_at">
                        <dt>Ready since</dt>
                        <dd>{{ formatDate(parcel.ready_at) }}</dd>
                    </div>

                    <div v-if="parcel.cancelled_at">
                        <dt>Cancelled</dt>
                        <dd>{{ formatDate(parcel.cancelled_at) }}</dd>
                    </div>

                    <div v-if="parcel.collected_at">
                        <dt>Collected</dt>
                        <dd>{{ formatDate(parcel.collected_at) }}</dd>
                    </div>

                    <div class="wide">
                        <dt>Pickup reference</dt>
                        <dd class="reference">{{ parcel.pickup_reference }}</dd>
                    </div>

                    <div class="wide">
                        <dt>Description</dt>
                        <dd class="description">
                            {{ parcel.description || '—' }}
                        </dd>
                    </div>
                </dl>

                <div class="actions">
                    <button
                        v-if="parcel.status === 'pending'"
                        class="button primary"
                        @click="confirm('ready')"
                    >
                        Mark ready for pickup
                    </button>

                    <a
                        v-if="['pending', 'ready_for_pickup'].includes(parcel.status)"
                        class="button secondary"
                        :href="parcelUrl + '/edit'"
                    >
                        Edit parcel
                    </a>

                    <a
                        class="button secondary"
                        :href="parcelUrl + '/notifications'"
                    >
                        Notification history
                    </a>

                    <button
                        v-if="['pending', 'ready_for_pickup'].includes(parcel.status)"
                        class="button danger"
                        @click="confirm('cancel')"
                    >
                        Cancel parcel
                    </button>
                </div>

                <dialog ref="dialog" aria-labelledby="confirm-title">
                    <h2 id="confirm-title">
                        {{ confirmation === 'ready' ? 'Mark ready for pickup?' : 'Cancel this parcel?' }}
                    </h2>

                    <p class="muted">
                        {{ confirmation === 'ready'
                            ? 'The recipient will receive pickup instructions and a verification code.'
                            : 'Any active verification code will be invalidated.'
                        }}
                    </p>

                    <form
                        class="actions"
                        method="post"
                        :action="parcelUrl + '/' + confirmation"
                        @formdata="saving = true"
                    >
                        <input type="hidden" name="_token" :value="csrf">

                        <button
                            type="button"
                            class="button secondary"
                            autofocus
                            @click="dialog.close()"
                        >
                            Go back
                        </button>

                        <button
                            :class="['button', confirmation === 'ready' ? 'primary' : 'danger']"
                            :disabled="saving"
                        >
                            {{ saving
                                ? 'Saving…'
                                : confirmation === 'ready'
                                    ? 'Mark ready'
                                    : 'Cancel parcel'
                            }}
                        </button>
                    </form>
                </dialog>
            </section>

            <!-- Notification History -->
            <section v-if="page === 'notifications'" class="card records">
                <RecordTable
                    :rows="data.notifications.data"
                    :base="base"
                    kind="notifications"
                    :paginator="data.notifications"
                />
            </section>
        </main>
    </div>
</template>
