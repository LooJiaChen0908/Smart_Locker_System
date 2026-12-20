
<script setup>
import { computed, nextTick, ref } from 'vue';
import SecurityDashboard from './SecurityDashboard.vue';
import RecordTable from './RecordTable.vue';
import VerifyForm from './VerifyForm.vue';

const { page, base, data, user, errors, old, status } = window.portal;
const csrf = document.querySelector('meta[name="csrf-token"]').content;

const admin = page === 'security' || [
    'dashboard',
    'parcels',
    'parcel-form',
    'parcel',
    'lockers',
    'notifications'
].includes(page);

const parcel = data.parcel;
const assignment = data.assignment ?? null;
const availableLockers = data.availableLockers ?? [];
const pickupConfirmation = data.confirmation ?? {};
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

const lockerLabels = {
    available: 'Available',
    occupied: 'Occupied',
    maintenance: 'Maintenance',
};

const sizeLabels = {
    small: 'Small',
    medium: 'Medium',
    large: 'Large',
};

const titles = {
    dashboard: 'Dashboard',
    parcels: 'Parcels',
    parcel: 'Parcel details',
    lockers: 'Virtual lockers',
    notifications: 'Notification history',
    security: 'Security monitoring',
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

function trackingLocked(name) {
    return name === 'tracking_number' && parcel?.status === 'ready_for_pickup';
}

function fieldValue(name) {
    if (trackingLocked(name)) return parcel.tracking_number;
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
                <p class="muted">At the pickup location, enter the reference and code from your email. Verification completes pickup and releases the locker.</p>

                <VerifyForm
                    :base="base"
                    :csrf="csrf"
                    :resend-seconds="data.resendSeconds"
                    :initial-reference="data.reference ?? ''"
                />
            </section>

            <!-- Verification & Pickup Confirmation -->
            <section v-if="page === 'verified'" class="card public-card">
                <div class="success-mark" aria-hidden="true">✓</div>
                <h1>Pickup confirmed</h1>
                <p class="muted">Your parcel was collected. The virtual locker has been released.</p>

                <dl v-if="pickupConfirmation.locker_code || pickupConfirmation.tracking_number" class="details confirmation-details">
                    <div v-if="pickupConfirmation.locker_code">
                        <dt>Released locker</dt>
                        <dd class="locker-code-highlight">{{ pickupConfirmation.locker_code }}</dd>
                    </div>

                    <div v-if="pickupConfirmation.locker_location">
                        <dt>Locker location</dt>
                        <dd>{{ pickupConfirmation.locker_location }}</dd>
                    </div>

                    <div v-if="pickupConfirmation.tracking_number">
                        <dt>Tracking number</dt>
                        <dd>{{ pickupConfirmation.tracking_number }}</dd>
                    </div>

                    <div v-if="pickupConfirmation.collected_at">
                        <dt>Collected at</dt>
                        <dd>{{ formatDate(pickupConfirmation.collected_at) }}</dd>
                    </div>
                </dl>

                <p v-if="pickupConfirmation.locker_code" class="notice">
                    You can refresh this receipt for five minutes in this browser. Close it when using a shared device.
                </p>

                <div class="actions" style="margin-top: 1.25rem;">
                    <form method="post" :action="base + '/verify/dismiss'">
                        <input type="hidden" name="_token" :value="csrf">
                        <button class="button primary">Close receipt</button>
                    </form>
                    <a class="button secondary" :href="base + '/'">Return home</a>
                </div>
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

                <div v-if="data.parcels && data.parcels.length" class="form-stack">
                    <article
                        v-for="item in data.parcels"
                        :key="item.id"
                        class="card records customer-parcel-card"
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

                        <p v-if="item.locker_code">
                            <strong>{{ item.status === 'collected' ? 'Released locker' : 'Locker' }}</strong>
                            <span class="reference">{{ item.locker_code }}</span>
                            <span v-if="item.locker_location" class="muted"> — {{ item.locker_location }}</span>
                        </p>

                        <p>
                            <strong>Registered:</strong>
                            {{ formatDate(item.created_at) }}
                        </p>

                        <p v-if="item.collected_at"><strong>Collected</strong> {{ formatDate(item.collected_at) }}</p>

                        <p v-if="item.status === 'ready_for_pickup'">
                            <a class="text-link" :href="base + '/verify?parcel=' + item.id">
                                Verify code &amp; collect parcel →
                            </a>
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
                <a :href="base + '/'">Home</a>
                <a
                    :href="base + '/admin'"
                    :aria-current="['dashboard', 'security'].includes(page) ? 'page' : undefined"
                >
                    Dashboard
                </a>

                <a :href="base + '/verify'">Verify Pickup</a>

                <template v-if="user.role === 'admin'">
                    <a
                        :href="base + '/admin/parcels'"
                        :aria-current="['parcels', 'parcel', 'parcel-form'].includes(page) ? 'page' : undefined"
                    >
                        Parcels
                    </a>

                    <a
                        :href="base + '/admin/lockers'"
                        :aria-current="page === 'lockers' ? 'page' : undefined"
                    >
                        Lockers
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

            <SecurityDashboard v-if="page === 'security'" :data="data" :base="base" :csrf="csrf" />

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
                            :readonly="trackingLocked(field.name)"
                            :maxlength="field.max"
                            :aria-invalid="errors[field.name] ? 'true' : undefined"
                        >

                        <small v-if="trackingLocked(field.name)" class="muted">Locked because pickup instructions have been issued.</small>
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
                        <dt>Assigned locker</dt>
                        <dd v-if="assignment && assignment.locker">
                            <span class="reference">{{ assignment.locker.code }}</span>
                            ({{ sizeLabels[assignment.locker.size] ?? assignment.locker.size }}, {{ assignment.locker.location }})
                            — <span class="status" :data-status="assignment.locker.status">{{ lockerLabels[assignment.locker.status] ?? assignment.locker.status }}</span>
                        </dd>
                        <dd v-else-if="data.previousAssignment?.locker">
                            <span class="reference">{{ data.previousAssignment.locker.code }}</span>
                            {{ data.previousAssignment.locker.location }} &middot; Released {{ formatDate(data.previousAssignment.released_at) }}
                        </dd>
                        <dd v-else class="muted">Not assigned</dd>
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

                <p v-if="errors.retry" role="alert" class="notice error">{{ errors.retry[0] }}</p>
                <form v-if="data.deliveryFailed" class="notice error form-stack" method="post" :action="parcelUrl + '/retry'" @formdata="saving = true">
                    <input type="hidden" name="_token" :value="csrf">
                    <div role="alert">
                        <strong>Pickup email failed.</strong> Check the recipient and mail service. Retry after 60 seconds to send the location, reference and a new code. The previous code will expire immediately.
                    </div>
                    <button class="button secondary" :disabled="saving || !assignment">Resend pickup email</button>
                </form>

                <p v-if="parcel.status === 'ready_for_pickup' && !assignment" class="notice error" role="alert">
                    Assign a locker before this parcel can be collected.
                </p>
                <p v-if="!assignment && !availableLockers.length && ['pending', 'ready_for_pickup'].includes(parcel.status)" class="notice error">
                    No lockers are available. <a class="text-link" :href="base + '/admin/lockers'">Manage lockers</a>
                </p>

                <p v-if="errors.locker_id" role="alert" class="notice error" style="margin-bottom: 1rem;">
                    {{ errors.locker_id[0] }}
                </p>

                <form
                    v-if="['pending', 'ready_for_pickup'].includes(parcel.status) && !assignment"
                    method="post"
                    :action="parcelUrl + '/assign-locker'"
                    class="inline-assign"
                    @formdata="saving = true"
                >
                    <input type="hidden" name="_token" :value="csrf">

                    <label>
                        Assign available virtual locker
                        <select name="locker_id" required :disabled="!availableLockers.length">
                            <option value="">
                                {{ availableLockers.length ? 'Select a locker…' : 'No available lockers' }}
                            </option>
                            <option
                                v-for="locker in availableLockers"
                                :key="locker.id"
                                :value="locker.id"
                                :selected="String(old.locker_id ?? '') === String(locker.id)"
                            >
                                {{ locker.code }} — {{ sizeLabels[locker.size] ?? locker.size }} ({{ locker.location }})
                            </option>
                        </select>
                    </label>

                    <button
                        class="button secondary"
                        :disabled="saving || !availableLockers.length"
                    >
                        Assign locker
                    </button>
                </form>

                <div class="actions">
                    <button
                        v-if="parcel.status === 'pending'"
                        class="button primary"
                        :disabled="saving || (!assignment && !availableLockers.length)"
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
                            ? assignment?.locker
                                ? 'Locker ' + assignment.locker.code + ' is assigned. The recipient will receive pickup instructions and a verification code.'
                                : 'An available virtual locker will be assigned automatically (or select one below), and the recipient will receive pickup instructions and a verification code.'
                            : assignment?.locker
                                ? 'Any active verification code will be invalidated and locker ' + assignment.locker.code + ' will be released back to available.'
                                : 'Any active verification code will be invalidated.'
                        }}
                    </p>

                    <form
                        class="form-stack"
                        method="post"
                        :action="parcelUrl + '/' + confirmation"
                        @formdata="saving = true"
                    >
                        <input type="hidden" name="_token" :value="csrf">

                        <label v-if="confirmation === 'ready' && !assignment && availableLockers.length">
                            Virtual locker (optional)
                            <select name="locker_id">
                                <option value="">Auto-assign next available locker</option>
                                <option
                                    v-for="locker in availableLockers"
                                    :key="locker.id"
                                    :value="locker.id"
                                >
                                    {{ locker.code }} — {{ sizeLabels[locker.size] ?? locker.size }} ({{ locker.location }})
                                </option>
                            </select>
                        </label>

                        <div class="actions">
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
                        </div>
                    </form>
                </dialog>
            </section>

            <!-- Virtual Lockers Management -->
            <template v-if="page === 'lockers'">
                <div class="metrics">
                    <div class="card metric">
                        <span>Total lockers</span>
                        <strong>{{ data.total }}</strong>
                    </div>

                    <div
                        v-for="(label, key) in lockerLabels"
                        :key="key"
                        class="card metric"
                    >
                        <span>{{ label }}</span>
                        <strong>{{ data.counts[key] ?? 0 }}</strong>
                    </div>
                </div>

                <p v-if="errors.status" role="alert" class="notice error">
                    {{ errors.status[0] }}
                </p>

                <section class="card form-card">
                    <h2 style="margin-bottom: 1rem;">Add virtual locker</h2>

                    <form
                        class="locker-grid-form"
                        method="post"
                        :action="base + '/admin/lockers'"
                        @formdata="saving = true"
                    >
                        <input type="hidden" name="_token" :value="csrf">

                        <label>
                            Locker code
                            <input
                                name="code"
                                :value="old.code ?? ''"
                                maxlength="32"
                                placeholder="e.g. L-D01"
                                required
                                :aria-invalid="errors.code ? 'true' : undefined"
                            >
                            <small v-if="errors.code" class="field-error">
                                {{ errors.code[0] }}
                            </small>
                        </label>

                        <label>
                            Location
                            <input
                                name="location"
                                :value="old.location ?? ''"
                                maxlength="100"
                                placeholder="e.g. Lobby North - Zone A"
                                required
                                :aria-invalid="errors.location ? 'true' : undefined"
                            >
                            <small v-if="errors.location" class="field-error">
                                {{ errors.location[0] }}
                            </small>
                        </label>

                        <label>
                            Size
                            <select name="size" :value="old.size ?? 'medium'" required>
                                <option
                                    v-for="(label, key) in sizeLabels"
                                    :key="key"
                                    :value="key"
                                >
                                    {{ label }}
                                </option>
                            </select>
                            <small v-if="errors.size" class="field-error">
                                {{ errors.size[0] }}
                            </small>
                        </label>

                        <label>
                            Notes (optional)
                            <input
                                name="notes"
                                :value="old.notes ?? ''"
                                maxlength="255"
                                placeholder="Optional bay note"
                            >
                            <small v-if="errors.notes" class="field-error">
                                {{ errors.notes[0] }}
                            </small>
                        </label>

                        <div class="actions">
                            <button class="button primary" :disabled="saving">
                                {{ saving ? 'Creating…' : 'Create locker' }}
                            </button>
                        </div>
                    </form>
                </section>

                <section class="card records">
                    <form
                        method="get"
                        :action="base + '/admin/lockers'"
                        class="toolbar"
                    >
                        <label>
                            Search lockers
                            <input
                                name="q"
                                :value="data.search"
                                maxlength="100"
                                placeholder="Locker code or location"
                            >
                        </label>

                        <label>
                            Status
                            <select name="status" :value="data.status">
                                <option value="">All statuses</option>
                                <option
                                    v-for="(label, key) in lockerLabels"
                                    :key="key"
                                    :value="key"
                                >
                                    {{ label }}
                                </option>
                            </select>
                        </label>

                        <button class="button secondary">Apply filters</button>
                    </form>

                    <div v-if="!data.lockers.length" class="empty">
                        No virtual lockers found.
                    </div>

                    <div v-else class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th scope="col">Code</th>
                                    <th scope="col">Size</th>
                                    <th scope="col">Location</th>
                                    <th scope="col">Status</th>
                                    <th scope="col">Assigned parcel</th>
                                    <th scope="col">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="locker in data.lockers" :key="locker.id">
                                    <td class="reference nowrap">{{ locker.code }}</td>
                                    <td class="nowrap">{{ sizeLabels[locker.size] ?? locker.size }}</td>
                                    <td>
                                        {{ locker.location }}
                                        <small v-if="locker.notes" class="muted" style="display: block;">
                                            {{ locker.notes }}
                                        </small>
                                    </td>
                                    <td>
                                        <span class="status" :data-status="locker.status">
                                            {{ lockerLabels[locker.status] ?? locker.status }}
                                        </span>
                                    </td>
                                    <td>
                                        <template v-if="locker.active_assignment && locker.active_assignment.parcel">
                                            <a
                                                class="text-link"
                                                :href="base + '/admin/parcels/' + locker.active_assignment.parcel.id"
                                            >
                                                {{ locker.active_assignment.parcel.tracking_number }}
                                            </a>
                                            <small class="muted" style="display: block;">
                                                {{ locker.active_assignment.parcel.recipient_name }}
                                            </small>
                                        </template>
                                        <span v-else class="muted">—</span>
                                    </td>
                                    <td class="nowrap">
                                        <form
                                            v-if="locker.status !== 'occupied'"
                                            method="post"
                                            :action="base + '/admin/lockers/' + locker.id + '/status'"
                                        >
                                            <input type="hidden" name="_token" :value="csrf">
                                            <input type="hidden" name="_method" value="PATCH">
                                            <input
                                                type="hidden"
                                                name="status"
                                                :value="locker.status === 'available' ? 'maintenance' : 'available'"
                                            >
                                            <button class="button secondary">
                                                {{ locker.status === 'available' ? 'Set maintenance' : 'Set available' }}
                                            </button>
                                        </form>
                                        <span v-else class="muted">In use by parcel</span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </template>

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
