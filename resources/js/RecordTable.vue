<script setup>
defineProps({
    rows: { type: Array, required: true },
    base: { type: String, required: true },
    kind: { type: String, default: 'parcels' },
    paginator: { type: Object, default: null },
});

const labels = {
    pending: 'Pending', ready_for_pickup: 'Ready for pickup', collected: 'Collected',
    cancelled: 'Cancelled', sent: 'Sent', failed: 'Failed',
    initial_otp: 'Initial verification code', replacement_otp: 'Replacement verification code',
};

const formatDate = value => value
    ? new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value))
    : '—';
</script>

<template>
    <div v-if="!rows.length" class="empty">{{ kind === 'parcels' ? 'No parcels found.' : 'No notifications recorded.' }}</div>
    <div v-else class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th scope="col">Tracking number</th>
                    <th scope="col">{{ kind === 'parcels' ? 'Recipient' : 'Email address' }}</th>
                    <th v-if="kind === 'notifications'" scope="col">Notification</th>
                    <th scope="col">Status</th>
                    <th scope="col">{{ kind === 'parcels' ? 'Registered' : 'Created' }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="row in rows" :key="row.id">
                    <td>
                        <a v-if="kind === 'parcels' || row.parcel" :href="base + '/admin/parcels/' + (kind === 'parcels' ? row.id : row.parcel.id)" class="text-link">
                            {{ kind === 'parcels' ? row.tracking_number : row.parcel.tracking_number }}
                        </a>
                        <span v-else>—</span>
                    </td>
                    <td>{{ kind === 'parcels' ? row.recipient_name : row.recipient_email }}</td>
                    <td v-if="kind === 'notifications'">{{ labels[row.type] ?? row.type }}</td>
                    <td>
                        <span class="status" :data-status="row.status">{{ labels[row.status] ?? row.status }}</span>
                        <small v-if="row.failure_reason" class="failure">{{ row.failure_reason }}</small>
                    </td>
                    <td class="nowrap">{{ formatDate(row.created_at) }}</td>
                </tr>
            </tbody>
        </table>
    </div>
    <nav v-if="paginator && paginator.last_page > 1" class="pagination" aria-label="Pagination">
        <a v-if="paginator.prev_page_url" class="button secondary" :href="paginator.prev_page_url">Previous</a>
        <span>Page {{ paginator.current_page }} of {{ paginator.last_page }}</span>
        <a v-if="paginator.next_page_url" class="button secondary" :href="paginator.next_page_url">Next</a>
    </nav>
</template>
