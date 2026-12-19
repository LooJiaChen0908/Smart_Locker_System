<script setup>
import { computed } from 'vue';

const { data, base, csrf } = defineProps(['data', 'base', 'csrf']);
const refresh = () => window.location.reload();
const errors = window.portal.errors;
const peak = computed(() => Math.max(0, ...data.hours.map(h => h.value)));
const label = value => value?.replace(/[._]/g, ' ').replace(/^./, c => c.toUpperCase());
const confirmRelease = (e, block) => {
    if (!window.confirm('Remove the ' + block.scope + ' block on ' + block.ip + '?')) e.preventDefault();
};
</script>

<template>
    <section class="monitor">
        <div class="line">
            <p>24 hourly intervals including this hour · UTC · Snapshot at page load</p>
            <button type="button" class="text-link" @click="refresh">Refresh overview ↻</button>
        </div>
        <div class="metrics">
            <div class="card metric" v-for="(count, key) in data.metrics" :key="key">
                <span>{{ key }}</span><strong :class="{ danger: count && key === 'High alerts' }">{{ count }}</strong>
            </div>
        </div>
        <div class="split">
            <section class="card box">
                <div class="line"><h2>Event volume</h2><span>Peak {{ peak }} / hour</span></div>
                <p v-if="!peak" class="empty">No activity during this period.</p>
                <div v-else class="plot">
                    <div class="slot" v-for="(hour, i) in data.hours" :key="hour.label"
                        :title="hour.label + ':00 UTC · ' + hour.value + ' events'">
                        <b v-if="hour.value">{{ hour.value }}</b>
                        <i v-show="hour.value" :style="{ height: hour.value / (peak || 1) * 70 + '%' }"></i>
                        <small>{{ i % 4 === 0 ? hour.label : '' }}</small>
                    </div>
                </div>
            </section>
            <section class="card box">
                <h2>Recent high alerts</h2>
                <p v-if="!data.alerts.length">No high alerts in this period.</p>
                <div v-for="a in data.alerts" :key="a.id" class="entry">
                    <strong>{{ label(a.event) }} · {{ a.reason }}</strong>
                    <p>{{ a.ip }} · {{ a.created_at.slice(5) }} UTC</p>
                </div>
            </section>
        </div>
        <section class="card box" v-if="data.blocks.total">
            <h2>Temporary blocks</h2>
            <form v-for="b in data.blocks.data" :key="b.id" method="post" class="line entry"
                :action="base + '/admin/security/blocks/' + b.id + '/release'" @submit="confirmRelease($event, b)">
                <input type="hidden" name="_token" :value="csrf">
                <input type="hidden" name="expires_at" :value="b.expires_at">
                <strong>{{ b.ip }} · {{ label(b.scope) }}</strong>
                <span>Expires {{ b.expires_at }} UTC</span>
                <button class="button secondary">Remove block</button>
            </form>
            <a class="text-link" v-if="data.blocks.prev_page_url" :href="data.blocks.prev_page_url">Previous blocks </a>
            <a class="text-link" v-if="data.blocks.next_page_url" :href="data.blocks.next_page_url">Next blocks</a>
        </section>
        <section id="audit" class="card box">
            <div class="line"><h2>Activity log</h2><span>{{ data.logs.total }} matching events · All dates unless filtered</span></div>
            <form method="get" :action="base + '/admin#audit'" class="filters">
                <select aria-label="Severity" name="severity">
                    <option value="">All severities</option>
                    <option v-for="s in ['high','warning','info']" :selected="data.filters.severity === s" :value="s">{{ label(s) }}</option>
                </select>
                <select aria-label="Event" name="event">
                    <option value="">All events</option>
                    <option v-for="s in data.events" :selected="data.filters.event === s" :value="s">{{ label(s) }}</option>
                </select>
                <input type="date" aria-label="UTC date" name="date" :value="data.filters.date">
                <input placeholder="Exact IP address" aria-label="IP address" name="ip" :value="data.filters.ip">
                <button class="button primary">Filter</button>
                <a class="text-link" :href="base + '/admin#audit'">Reset</a>
            </form>
            <p role="alert" class="danger" v-for="messages in errors">{{ messages[0] }}</p>
            <div class="scroll">
                <table>
                    <thead><tr><th>Time (UTC)</th><th>Event</th><th>Severity</th><th>IP address</th><th>Details</th></tr></thead>
                    <tbody>
                        <tr v-for="l in data.logs.data" :key="l.id">
                            <td>{{ l.created_at }}</td><td>{{ label(l.event) }}</td>
                            <td><span :class="['level', l.severity]">{{ label(l.severity) }}</span></td>
                            <td>{{ l.ip || '—' }}</td>
                            <td>{{ [label(l.reason), l.actor_id && 'User #' + l.actor_id, l.parcel_id && 'Parcel #' + l.parcel_id, l.locker_id && 'Locker #' + l.locker_id].filter(Boolean).join(' · ') || '—' }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p v-if="!data.logs.data.length">No events match these filters.</p>
            <div class="line pager">
                <span>Page {{ data.logs.current_page }} of {{ data.logs.last_page }}</span>
                <a v-if="data.logs.prev_page_url" class="text-link" :href="data.logs.prev_page_url + '#audit'">Previous</a>
                <a v-if="data.logs.next_page_url" class="text-link" :href="data.logs.next_page_url + '#audit'">Next</a>
            </div>
        </section>
    </section>
</template>

<style scoped>
.monitor,.split { display:grid; gap:1rem; grid-template-columns:minmax(0,1fr) }
.line,.filters {display:flex;align-items:center;justify-content:space-between;gap:.6rem;flex-wrap:wrap}
.monitor {font-size:.875rem;color:var(--muted)}
strong,h2 {color:#14233d}
.box {padding:1.15rem;min-width:0}
.entry {border-top:1px solid var(--line);margin-top:.65rem;padding-top:.65rem;overflow-wrap:anywhere}
.empty {padding:3rem 0;text-align:center}
.plot {display:flex;height:170px;gap:1%;margin-top:1rem;background:repeating-linear-gradient(0deg,transparent 0 41px,#edf2f8 41px 42px)}
.slot {flex:1;min-width:0;display:flex;align-items:center;justify-content:flex-end;flex-direction:column;font-size:.72rem}
.slot i {width:100%;border-radius:4px 4px 0 0;background:#2560cd;min-height:2px}
.slot small {height:20px;padding-top:4px;font-size:.72rem}
.filters {justify-content:start;margin:1rem 0}
.filters input,.filters select {background:white;min-width:0;width:auto;max-width:100%;border:1px solid var(--line);padding:.6rem;border-radius:.5rem}
.scroll {overflow:auto}
table {width:100%;font-size:.84rem;white-space:nowrap}
th,td {text-align:left;padding:.78rem .55rem;border-bottom:1px solid var(--line)}
th {background:#f4f7fb}
.level {padding:.22rem .55rem;border-radius:1rem;font-weight:650;font-size:.77rem}
.info {background:#e2f6ef;color:#14614c}
.warning {background:#fff1cd;color:#875209}
.high,.danger {color:#b02445}
.high {background:#ffe5ec}
.pager {margin-top:1rem}
@media(min-width:1100px){.split{grid-template-columns:minmax(0,1.7fr) minmax(275px,1fr)}}
</style>
