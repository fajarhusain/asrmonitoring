<script setup>
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import StatusBadge from '../../Components/StatusBadge.vue';
import TrendChart from '../../Components/TrendChart.vue';
import { date, dateTime, longDate, query } from '../../format';

const props = defineProps({ slots: Array, attention: Array, trend: Object });
const todo = computed(() => props.slots.filter((s) => s.state !== 'reported'));
const href = (s) => (s.report_id ? `/laporan/${s.report_id}/ubah` : `/laporan/baru?${query({ date: s.date, shift_id: s.shift_id })}`);
</script>
<template>
    <Head title="Beranda" />
    <div class="head"><div><h1>{{ $page.props.auth.kdmp }}</h1><p class="soft">{{ longDate(new Date().toLocaleDateString('sv-SE')) }}</p></div><Link href="/laporan/baru" class="btn primary">Buat laporan close shift</Link></div>
    <div class="stack">
        <section v-if="attention.length" class="card flush">
            <header><h2>Dikembalikan ASR</h2></header>
            <table><tbody><tr v-for="r in attention" :key="r.id"><td><Link :href="`/laporan/${r.id}`">{{ date(r.date) }}, {{ r.shift }}</Link><div class="small pre">{{ r.note }}</div></td><td class="n"><StatusBadge :status="r.status" /></td></tr></tbody></table>
        </section>
        <section class="card flush">
            <header><h2>Laporan yang belum dikirim</h2><span class="soft small">14 hari terakhir</span></header>
            <p v-if="!todo.length" class="empty">Semua laporan sudah dikirim.</p>
            <table v-else><tbody><tr v-for="s in todo" :key="s.date + s.shift_id">
                <td>{{ date(s.date) }}, {{ s.shift }}<div class="small" :class="s.overdue ? 'neg' : 'soft'">{{ s.overdue ? 'Lewat batas' : 'Batas' }} {{ dateTime(s.deadline) }}</div></td>
                <td class="n"><Link :href="href(s)" class="btn slim">{{ s.report_id ? 'Lanjutkan draft' : 'Isi laporan' }}</Link></td>
            </tr></tbody></table>
        </section>
        <TrendChart :trend="trend" />
    </div>
</template>
