<script setup>
import { reactive } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import Pagination from '../../Components/Pagination.vue';
import { clean, dateTime } from '../../format';
const props = defineProps({ filters: Object, actions: Array, logs: Object });
const f = reactive({ action: props.filters.action ?? null, from: props.filters.from ?? '', to: props.filters.to ?? '' });
</script>
<template>
    <Head title="Jejak audit" />
    <div class="head"><h1>Jejak audit</h1></div>
    <div class="stack">
        <form class="card filters" @submit.prevent="router.get('/pengaturan/audit', clean(f))"><label>Tindakan<select v-model="f.action"><option :value="null">Semua</option><option v-for="a in actions" :key="a">{{ a }}</option></select></label><label>Dari tanggal<input v-model="f.from" type="date"></label><label>Sampai tanggal<input v-model="f.to" type="date"></label><button class="btn primary">Terapkan</button></form>
        <section class="card flush"><p v-if="!logs.data.length" class="empty">Tidak ada catatan.</p><div v-else class="scroll"><table><thead><tr><th>Waktu</th><th>Pengguna</th><th>Tindakan</th><th>Objek</th><th>Alamat IP</th></tr></thead><tbody><tr v-for="l in logs.data" :key="l.id"><td class="nowrap">{{ dateTime(l.at) }}</td><td>{{ l.user }}</td><td>{{ l.action }}<details v-if="l.before || l.after" class="small"><summary>Rincian</summary><pre v-if="l.before">Sebelum
{{ JSON.stringify(l.before, null, 1) }}</pre><pre v-if="l.after">Sesudah
{{ JSON.stringify(l.after, null, 1) }}</pre></details></td><td><Link v-if="l.report_id" :href="`/laporan/${l.report_id}`">Laporan #{{ l.report_id }}</Link><template v-else>{{ l.subject ?? '-' }}</template></td><td>{{ l.ip }}</td></tr></tbody></table></div><Pagination :links="logs.links" /></section>
    </div>
</template>
