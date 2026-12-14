
<script setup lang="ts">
import { Head } from '@inertiajs/vue3'

interface Parcel {
    id: number
    tracking_number: string
    recipient_name: string
    locker_number: string | null
    status: string
    received_at: string | null
}

const props = defineProps<{
    parcels: Parcel[]
}>()
</script>

<template>
    <Head title="My Parcels" />

    <div class="min-h-screen bg-gray-100 p-6 md:p-10">
        <div class="mx-auto max-w-6xl">

            <!-- Page Heading -->
            <div class="mb-8">
                <h1 class="text-3xl font-bold text-gray-800">
                    My Parcels
                </h1>

                <p class="mt-2 text-gray-500">
                    View and track your parcel information.
                </p>
            </div>

            <!-- Summary -->
            <div class="mb-8 grid gap-4 md:grid-cols-2">
                <div class="rounded-xl bg-white p-6 shadow">
                    <p class="text-sm text-gray-500">
                        Total Parcels
                    </p>

                    <p class="mt-2 text-3xl font-bold text-blue-900">
                        {{ props.parcels.length }}
                    </p>
                </div>

                <div class="rounded-xl bg-white p-6 shadow">
                    <p class="text-sm text-gray-500">
                        Pending Parcels
                    </p>

                    <p class="mt-2 text-3xl font-bold text-orange-600">
                        {{ props.parcels.filter(parcel => parcel.status === 'Pending').length }}
                    </p>
                </div>
            </div>

            <!-- Parcel List -->
            <div class="overflow-hidden rounded-xl bg-white shadow">
                <div class="border-b p-6">
                    <h2 class="text-xl font-bold text-gray-800">
                        My Parcel Records
                    </h2>

                    <p class="mt-1 text-sm text-gray-500">
                        Your parcel information and collection status.
                    </p>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left">
                        <thead class="bg-gray-50 text-sm text-gray-600">
                            <tr>
                                <th class="p-4">Tracking Number</th>
                                <th class="p-4">Recipient</th>
                                <th class="p-4">Locker Number</th>
                                <th class="p-4">Status</th>
                                <th class="p-4">Received At</th>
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
                                    {{ parcel.recipient_name }}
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
                                    {{ parcel.received_at || '-' }}
                                </td>
                            </tr>

                            <tr v-if="props.parcels.length === 0">
                                <td
                                    colspan="5"
                                    class="p-10 text-center text-gray-500"
                                >
                                    You do not have any parcels yet.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

        </div>
    </div>
</template>
