<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import Filters from '../../Components/Filters.vue';
import Pagination from '../../Components/Pagination.vue';
import StatusBadge from '../../Components/StatusBadge.vue';
import { date, dateTime, num, rp } from '../../format';
defineProps({ filters: Object, reports: Object, options: Object });
</script>
<template>
    <Head :title="$page.props.auth.isAsr ? 'Laporan masuk' : 'Riwayat laporan'" />
    <div class="head"><h1>{{ $page.props.auth.isAsr ? 'Laporan masuk' : 'Riwayat laporan' }}</h1><Link v-if="!$page.props.auth.isAsr" href="/laporan/baru" class="btn primary">Buat laporan close shift</Link></div>
    <div class="stack">
        <section class="card"><Filters :filters="filters" :options="options" url="/laporan" /></section>
        <section class="card flush">
            <p v-if="!reports.data.length" class="empty">Tidak ada laporan pada filter ini.</p>
            <div v-else class="scroll"><table>
                <thead><tr><th>Tanggal dan shift</th><th v-if="$page.props.auth.isAsr">KDMP</th><th class="n">Omzet bruto</th><th>Status</th><th>Selisih</th><th>Dikirim</th></tr></thead>
                <tbody><tr v-for="r in reports.data" :key="r.id" class="go" @click="router.visit(`/laporan/${r.id}`)">
                    <td class="nowrap"><Link :href="`/laporan/${r.id}`" @click.stop>{{ date(r.date) }}</Link><div class="soft small">{{ r.shift }}</div></td>
                    <td v-if="$page.props.auth.isAsr">{{ r.kdmp }}<div class="soft small">{{ r.kecamatan }}</div></td>
                    <td class="n">{{ rp(r.gross_total) }}</td>
                    <td><StatusBadge :status="r.status" /><div v-if="r.correction" class="small" style="margin-top: 4px">Koreksi diminta</div></td>
                    <td><span v-if="r.differences" class="neg">{{ r.differences }} pemeriksaan</span><span v-else class="soft">Tidak ada</span></td>
                    <td class="nowrap">{{ dateTime(r.submitted_at) }}</td>
                </tr></tbody>
            </table></div>
            <Pagination :links="reports.links" />
            <p v-if="reports.total" class="soft small" style="padding: 0 20px 14px">{{ num(reports.total) }} laporan</p>
        </section>
    </div>
</template>
