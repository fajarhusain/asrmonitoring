<script setup>
import { computed } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import Filters from '../../Components/Filters.vue';
import { clean, date, num, query } from '../../format';

const props = defineProps({ available: Object, report: String, filters: Object, options: Object, table: Object });
const isNum = (t) => ['money', 'int', 'count'].includes(t);
const show = (v, t) => (v == null ? '-' : isNum(t) ? num(v) : t === 'date' ? date(v) : t === 'month' ? v.split('-').reverse().join('/') : v);
const file = (f) => `/rekap/${props.report}/${f}?${query(props.filters)}`;
const pick = (e) => router.get('/rekap', clean({ ...props.filters, report: e.target.value }), { preserveState: true });
const hasStatus = computed(() => !['belum-masuk', 'perlu-revisi'].includes(props.report));
</script>
<template>
    <Head title="Rekap dan unduhan" />
    <div class="head"><h1>Rekap dan unduhan</h1><div class="row"><a class="btn primary" :href="file('xlsx')">Unduh Excel</a><a class="btn" :href="file('pdf')">Unduh PDF</a></div></div>
    <div class="stack">
        <section class="card stack" style="gap: 14px">
            <label style="max-width: 420px">Jenis rekap<select :value="report" @change="pick"><option v-for="(l, k) in available" :key="k" :value="k">{{ l }}</option></select></label>
            <Filters :filters="filters" :options="options" :extra="{ report }" :status="hasStatus" url="/rekap" />
        </section>
        <section class="card flush">
            <header><div><h2>{{ table.title }}</h2><p class="soft small">{{ table.subtitle }}. Nominal dalam rupiah.</p></div></header>
            <p v-if="!table.count" class="empty">Tidak ada data pada periode ini.</p>
            <div v-else class="scroll"><table>
                <thead><tr><th v-for="(c, k) in table.columns" :key="k" :class="{ n: isNum(c[1]) }">{{ c[0] }}</th></tr></thead>
                <tbody><tr v-for="(r, i) in table.rows" :key="i"><td v-for="(c, k) in table.columns" :key="k" :class="{ n: isNum(c[1]), neg: k === 'difference' && r[k] < 0, nowrap: c[1] === 'date' }">{{ show(r[k], c[1]) }}</td></tr></tbody>
                <tfoot v-if="table.totals"><tr><td v-for="(c, k, i) in table.columns" :key="k" :class="{ n: isNum(c[1]) }">{{ k in table.totals ? num(table.totals[k]) : i === 0 ? 'Total' : '' }}</td></tr></tfoot>
            </table></div>
            <p v-if="table.count > table.rows.length" class="empty">Menampilkan {{ table.rows.length }} dari {{ num(table.count) }} baris. Total mencakup semua baris. Unduh untuk melihat lengkap.</p>
        </section>
    </div>
</template>
