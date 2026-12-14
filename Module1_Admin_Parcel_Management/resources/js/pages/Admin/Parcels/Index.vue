
<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3'
import { ref } from 'vue'

interface Customer {
    id: number
    name: string
    email: string
}

interface Parcel {
    id: number
    user_id: number | null
    user: Customer | null
    tracking_number: string
    recipient_name: string
    recipient_phone: string
    locker_number: string | null
    status: string
    received_at: string | null
}

const props = defineProps<{
    parcels: Parcel[]
    customers: Customer[]
}>()

const showForm = ref(false)
const editingId = ref<number | null>(null)

const emptyForm = () => ({
    user_id: '',
    tracking_number: '',
    recipient_name: '',
    recipient_phone: '',
    locker_number: '',
    status: 'Pending',
})

const form = ref(emptyForm())

// Store validation errors returned by Laravel
const serverErrors = ref<Record<string, string>>({})

function openAddForm() {
    editingId.value = null
    form.value = emptyForm()
    serverErrors.value = {}
    showForm.value = true
}

function openEditForm(parcel: Parcel) {
    editingId.value = parcel.id

    form.value = {
        user_id: parcel.user_id ? String(parcel.user_id) : '',
        tracking_number: parcel.tracking_number,
        recipient_name: parcel.recipient_name,
        recipient_phone: parcel.recipient_phone,
        locker_number: parcel.locker_number || '',
        status: parcel.status,
    }

    serverErrors.value = {}
    showForm.value = true
}

function saveParcel() {
    serverErrors.value = {}

    const data = {
        ...form.value,
        user_id: Number(form.value.user_id),
    }

    if (editingId.value) {
        router.put(`/admin/parcels/${editingId.value}`, data, {
            onSuccess: () => {
                showForm.value = false
                editingId.value = null
                form.value = emptyForm()
                serverErrors.value = {}
            },
            onError: (errors) => {
                serverErrors.value = errors as Record<string, string>
            },
        })
    } else {
        router.post('/admin/parcels', data, {
            onSuccess: () => {
                showForm.value = false
                form.value = emptyForm()
                serverErrors.value = {}
            },
            onError: (errors) => {
                serverErrors.value = errors as Record<string, string>
            },
        })
    }
}

function deleteParcel(id: number) {
    if (confirm('Are you sure you want to delete this parcel?')) {
        router.delete(`/admin/parcels/${id}`)
    }
}
</script>

<template>
    <Head title="Parcel Management" />

    <div class="min-h-screen bg-gray-100 p-8">
        <div class="mx-auto max-w-7xl">

            <div class="mb-8 flex items-center justify-between">
                <div>
                    <h1 class="text-3xl font-bold text-gray-800">
                        Parcel Management
                    </h1>
                    <p class="mt-2 text-gray-500">
                        Manage parcel records and recipient information.
                    </p>
                </div>

                <button
                    @click="openAddForm"
                    class="rounded-lg bg-blue-900 px-5 py-3 font-semibold text-white hover:bg-blue-800"
                >
                    + Add Parcel
                </button>
            </div>

            <div v-if="showForm" class="mb-8 rounded-xl bg-white p-6 shadow">
                <h2 class="mb-5 text-xl font-bold text-gray-800">
                    {{ editingId ? 'Edit Parcel' : 'Add New Parcel' }}
                </h2>

                <form @submit.prevent="saveParcel" class="grid gap-4 md:grid-cols-2">

                    <div>
                        <select
                            v-model="form.user_id"
                            required
                            class="w-full rounded-lg border p-3"
                        >
                            <option value="" disabled>
                                Select Customer
                            </option>

                            <option
                                v-for="customer in props.customers"
                                :key="customer.id"
                                :value="String(customer.id)"
                            >
                                {{ customer.name }} ({{ customer.email }})
                            </option>
                        </select>

                        <p v-if="serverErrors.user_id" class="mt-1 text-sm text-red-600">
                            {{ serverErrors.user_id }}
                        </p>
                    </div>

                    <div>
                        <input
                            v-model="form.tracking_number"
                            placeholder="Tracking Number"
                            required
                            class="w-full rounded-lg border p-3"
                        />

                        <p v-if="serverErrors.tracking_number" class="mt-1 text-sm text-red-600">
                            {{ serverErrors.tracking_number }}
                        </p>
                    </div>

                    <div>
                        <input
                            v-model="form.recipient_name"
                            placeholder="Recipient Name"
                            required
                            class="w-full rounded-lg border p-3"
                        />

                        <p v-if="serverErrors.recipient_name" class="mt-1 text-sm text-red-600">
                            {{ serverErrors.recipient_name }}
                        </p>
                    </div>

                    <div>
                        <input
                            v-model="form.recipient_phone"
                            placeholder="Recipient Phone"
                            required
                            class="w-full rounded-lg border p-3"
                        />

                        <p v-if="serverErrors.recipient_phone" class="mt-1 text-sm text-red-600">
                            {{ serverErrors.recipient_phone }}
                        </p>
                    </div>

                    <div>
                        <input
                            v-model="form.locker_number"
                            placeholder="Locker Number (Optional)"
                            class="w-full rounded-lg border p-3"
                        />

                        <p v-if="serverErrors.locker_number" class="mt-1 text-sm text-red-600">
                            {{ serverErrors.locker_number }}
                        </p>
                    </div>

                    <div>
                        <select
                            v-model="form.status"
                            class="w-full rounded-lg border p-3"
                        >
                            <option value="Pending">Pending</option>
                            <option value="Collected">Collected</option>
                        </select>

                        <p v-if="serverErrors.status" class="mt-1 text-sm text-red-600">
                            {{ serverErrors.status }}
                        </p>
                    </div>

                    <div
                        v-if="Object.keys(serverErrors).length > 0"
                        class="rounded-lg bg-red-50 p-4 text-sm text-red-700 md:col-span-2"
                    >
                        <p class="font-semibold">
                            Please correct the following errors:
                        </p>

                        <ul class="mt-2 list-inside list-disc">
                            <li v-for="(error, field) in serverErrors" :key="field">
                                {{ error }}
                            </li>
                        </ul>
                    </div>

                    <div class="flex gap-3 md:col-span-2">
                        <button
                            type="submit"
                            :disabled="props.customers.length === 0"
                            class="rounded-lg bg-green-600 px-5 py-3 font-semibold text-white hover:bg-green-700 disabled:cursor-not-allowed disabled:bg-gray-400"
                        >
                            {{ editingId ? 'Update Parcel' : 'Save Parcel' }}
                        </button>

                        <button
                            type="button"
                            @click="showForm = false"
                            class="rounded-lg bg-gray-200 px-5 py-3 font-semibold text-gray-700 hover:bg-gray-300"
                        >
                            Cancel
                        </button>
                    </div>
                </form>

                <p
                    v-if="props.customers.length === 0"
                    class="mt-4 text-sm text-red-600"
                >
                    No customer accounts found. Please register a customer first.
                </p>
            </div>

            <div class="overflow-hidden rounded-xl bg-white shadow">
                <div class="border-b p-6">
                    <h2 class="text-xl font-bold text-gray-800">
                        Parcel Records
                    </h2>
                    <p class="mt-1 text-sm text-gray-500">
                        Total: {{ props.parcels.length }} parcels
                    </p>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left">
                        <thead class="bg-gray-50 text-sm text-gray-600">
                            <tr>
                                <th class="p-4">Tracking Number</th>
                                <th class="p-4">Customer</th>
                                <th class="p-4">Recipient</th>
                                <th class="p-4">Phone</th>
                                <th class="p-4">Locker</th>
                                <th class="p-4">Status</th>
                                <th class="p-4">Action</th>
                            </tr>
                        </thead>

                        <tbody>
                            <tr
                                v-for="parcel in props.parcels"
                                :key="parcel.id"
                                class="border-t text-sm"
                            >
                                <td class="p-4 font-medium">
                                    {{ parcel.tracking_number }}
                                </td>

                                <td class="p-4">
                                    {{ parcel.user?.name || 'Not assigned' }}
                                </td>

                                <td class="p-4">
                                    {{ parcel.recipient_name }}
                                </td>

                                <td class="p-4">
                                    {{ parcel.recipient_phone }}
                                </td>

                                <td class="p-4">
                                    {{ parcel.locker_number || '-' }}
                                </td>

                                <td class="p-4">
                                    <span
                                        class="rounded-full px-3 py-1 text-xs font-semibold"
                                        :class="parcel.status === 'Collected'
                                            ? 'bg-green-100 text-green-700'
                                            : 'bg-orange-100 text-orange-700'"
                                    >
                                        {{ parcel.status }}
                                    </span>
                                </td>

                                <td class="p-4">
                                    <div class="flex gap-3">
                                        <button
                                            @click="openEditForm(parcel)"
                                            class="font-medium text-blue-600 hover:text-blue-800"
                                        >
                                            Edit
                                        </button>

                                        <button
                                            @click="deleteParcel(parcel.id)"
                                            class="font-medium text-red-600 hover:text-red-800"
                                        >
                                            Delete
                                        </button>
                                    </div>
                                </td>
                            </tr>

                            <tr v-if="props.parcels.length === 0">
                                <td colspan="7" class="p-8 text-center text-gray-500">
                                    No parcels found. Click "Add Parcel" to add one.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="mt-6">
                <a
                    href="/admin/dashboard"
                    class="font-medium text-blue-900 hover:underline"
                >
                    ← Back to Dashboard
                </a>
            </div>

        </div>
    </div>
</template>
