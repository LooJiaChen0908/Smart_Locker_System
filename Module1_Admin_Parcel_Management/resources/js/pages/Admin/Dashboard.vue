
<script setup lang="ts">
import { Head } from '@inertiajs/vue3'

defineProps<{
    totalParcels: number
    pendingParcels: number
    totalCustomers: number
}>()

const menuItems = [
    { name: 'Dashboard', icon: '🏠', link: '/admin/dashboard' },
    { name: 'Parcel Management', icon: '📦', link: '/admin/parcels' },
    { name: 'Customer Management', icon: '👥', link: '#' },
    { name: 'Settings', icon: '⚙️', link: '#' },
]
</script>

<template>
    <Head title="Admin Dashboard" />

    <div class="min-h-screen bg-gray-100">
        <header class="bg-blue-900 px-8 py-5 text-white">
            <h1 class="text-2xl font-bold">
                Smart Parcel Portal
            </h1>
            <p class="mt-1 text-sm text-blue-200">
                Admin Management System
            </p>
        </header>

        <div class="flex">
            <aside class="min-h-screen w-64 bg-white p-6 shadow">
                <h2 class="mb-6 text-lg font-bold text-gray-800">
                    Admin Menu
                </h2>

                <div
                    v-for="item in menuItems"
                    :key="item.name"
                    class="mb-3 rounded-lg p-3 text-gray-700 hover:bg-blue-50"
                >
                    <a :href="item.link" class="block">
                        {{ item.icon }} {{ item.name }}
                    </a>
                </div>
            </aside>

            <main class="flex-1 p-8">
                <h2 class="mb-2 text-2xl font-bold text-gray-800">
                    Admin Dashboard
                </h2>

                <p class="mb-8 text-gray-500">
                    Welcome to the Smart Parcel Management System.
                </p>

                <div class="grid gap-6 md:grid-cols-3">
                    <div class="rounded-xl bg-white p-6 shadow">
                        <p class="text-gray-500">Total Parcels</p>
                        <h3 class="mt-3 text-3xl font-bold text-blue-900">
                            {{ totalParcels }}
                        </h3>
                    </div>

                    <div class="rounded-xl bg-white p-6 shadow">
                        <p class="text-gray-500">Pending Parcels</p>
                        <h3 class="mt-3 text-3xl font-bold text-orange-500">
                            {{ pendingParcels }}
                        </h3>
                    </div>

                    <div class="rounded-xl bg-white p-6 shadow">
                        <p class="text-gray-500">Total Customers</p>
                        <h3 class="mt-3 text-3xl font-bold text-green-600">
                            {{ totalCustomers }}
                        </h3>
                    </div>
                </div>

                <div class="mt-8 rounded-xl bg-white p-6 shadow">
                    <h3 class="mb-3 text-lg font-bold text-gray-800">
                        Parcel Management
                    </h3>

                    <p class="text-gray-500">
                        Manage parcel records, recipient information and parcel status here.
                    </p>

                    <a
                        href="/admin/parcels"
                        class="mt-4 inline-block rounded-lg bg-blue-900 px-5 py-3 text-white hover:bg-blue-800"
                    >
                        Manage Parcels
                    </a>
                </div>
            </main>
        </div>
    </div>
</template>
