<script setup>
import { computed, ref, watch } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import Filters from '../../Components/Filters.vue';
import TrendChart from '../../Components/TrendChart.vue';
import { date, num, query, rp } from '../../format';

const props = defineProps({ title: String, filters: Object, options: Object, compliance: Object, statusCounts: Object, totals: Object, differences: Array, trend: Object });
const selectedKdmps = ref([]);
const kdmpSearch = ref('');
const kdmpKecamatan = ref('');
const kdmpStatus = ref('');
const kdmpPage = ref(1);
const kdmpPerPage = ref(10);
const blastQueue = ref([]);
const blastIndex = ref(0);
const chatOpened = ref(false);
const link = (path, x = {}) => `${path}?${query({ ...props.filters, ...x })}`;
const period = computed(() => (props.filters.from === props.filters.to ? date(props.filters.from) : `${date(props.filters.from)} sampai ${date(props.filters.to)}`));
const methods = computed(() => [['Tunai', 'cash', '--s1'], ['QRIS', 'qris', '--s2'], ['EDC', 'edc', '--s3'], ['Lainnya', 'other', '--s4']].map(([label, k, c]) => ({ label, value: props.totals[k], color: `var(${c})`, share: props.totals.gross_total ? (props.totals[k] / props.totals.gross_total) * 100 : 0 })));
const pct = (v) => `${v.toLocaleString('id-ID', { maximumFractionDigits: 1 })}%`;
const waHref = (k, manager) => {
    let phone = (manager.phone ?? '').replace(/\D/g, '');
    if (phone.startsWith('0')) phone = `62${phone.slice(1)}`;
    else if (phone.startsWith('8')) phone = `62${phone}`;
    const count = Number(k.missing ?? 0);
    const latest = k.last_missing ? ` Terakhir yang belum dilaporkan: shift ${k.last_missing.shift}, tanggal ${date(k.last_missing.date)}.` : '';
    const message = `Halo ${manager.name}, pengingat laporan close shift ${k.name} (${k.kecamatan}). Masih ada ${count} shift yang belum dilaporkan.${latest} Mohon segera lengkapi melalui aplikasi.`;
    return `https://wa.me/${phone}?text=${encodeURIComponent(message)}`;
};
const filteredKdmps = computed(() => {
    const search = kdmpSearch.value.trim().toLocaleLowerCase('id-ID');
    return props.compliance.list.filter((k) => {
        const matchesSearch = !search || `${k.name} ${k.kecamatan} ${k.managers.map((manager) => manager.name).join(' ')}`.toLocaleLowerCase('id-ID').includes(search);
        const matchesKecamatan = !kdmpKecamatan.value || String(k.kecamatan_id) === kdmpKecamatan.value || k.kecamatan === kdmpKecamatan.value;
        const state = k.missing ? 'missing' : k.reported ? 'complete' : 'upcoming';
        return matchesSearch && matchesKecamatan && (!kdmpStatus.value || state === kdmpStatus.value);
    });
});
const kdmpPageCount = computed(() => Math.max(1, Math.ceil(filteredKdmps.value.length / Number(kdmpPerPage.value))));
const pagedKdmps = computed(() => filteredKdmps.value.slice((kdmpPage.value - 1) * Number(kdmpPerPage.value), kdmpPage.value * Number(kdmpPerPage.value)));
const visibleEligibleKdmps = computed(() => filteredKdmps.value.filter((k) => k.missing && k.managers.some((manager) => manager.phone)));
const eligibleKdmps = computed(() => props.compliance.list.filter((k) => k.missing && k.managers.some((manager) => manager.phone)));
const selectedRecipientCount = computed(() => eligibleKdmps.value.filter((k) => selectedKdmps.value.includes(k.id)).reduce((count, k) => count + k.managers.filter((manager) => manager.phone).length, 0));
watch([kdmpSearch, kdmpKecamatan, kdmpStatus, kdmpPerPage], () => { kdmpPage.value = 1; });
watch(() => props.compliance.list, () => { kdmpPage.value = 1; selectedKdmps.value = []; });
function selectAllMissing() {
    const selected = new Set(selectedKdmps.value);
    visibleEligibleKdmps.value.forEach((k) => selected.add(k.id));
    selectedKdmps.value = [...selected];
}
function toggleKdmp(id, checked) {
    selectedKdmps.value = checked ? [...selectedKdmps.value, id] : selectedKdmps.value.filter((selected) => selected !== id);
}
function startBlast() {
    blastQueue.value = eligibleKdmps.value.filter((k) => selectedKdmps.value.includes(k.id)).flatMap((k) => k.managers.filter((manager) => manager.phone).map((manager) => ({
        name: manager.name,
        kdmp: k.name,
        href: waHref(k, manager),
    })));
    blastIndex.value = 0;
    chatOpened.value = false;
}
function openBlastChat() {
    const recipient = blastQueue.value[blastIndex.value];
    if (!recipient) return;
    window.open(recipient.href, '_blank', 'noopener,noreferrer');
    chatOpened.value = true;
}
function nextBlastRecipient() {
    if (blastIndex.value + 1 >= blastQueue.value.length) {
        blastQueue.value = [];
        return;
    }
    blastIndex.value += 1;
    chatOpened.value = false;
}
</script>
<template>
    <Head title="Dashboard" />
    <div class="head"><div><h1>{{ title }}</h1><p class="soft">{{ period }}</p></div></div>
    <div class="stack">
        <section class="card"><Filters :filters="filters" :options="options" url="/dashboard" /></section>

        <div class="kpis">
            <div><span>Seluruh KDMP</span><b>{{ num(compliance.total) }}</b><small>{{ compliance.upcoming ? `${num(compliance.upcoming)} belum waktunya lapor` : 'aktif' }}</small></div>
            <div><span>Sudah close shift</span><b>{{ num(compliance.complete) }}</b><small>semua shift dilaporkan</small></div>
            <Link :href="link('/rekap', { report: 'belum-masuk', status: null })"><span>Belum melapor</span><b>{{ num(compliance.missing) }}</b><small>{{ num(compliance.missingSlots) }} shift</small></Link>
            <Link :href="link('/laporan', { status: 'submitted' })"><span>Menunggu verifikasi</span><b>{{ num(statusCounts.submitted ?? 0) }}</b><small>laporan</small></Link>
            <Link :href="link('/laporan', { status: 'revision' })"><span>Perlu revisi</span><b>{{ num(statusCounts.revision ?? 0) }}</b><small>laporan</small></Link>
        </div>

        <div class="two">
            <section class="card">
                <h2>Total omzet bruto</h2>
                <div class="big">{{ rp(totals.gross_total) }}</div>
                <p class="soft small">Dari {{ num(totals.reports) }} laporan {{ filters.status ? `berstatus ${options.statuses[filters.status].toLowerCase()}` : 'menunggu verifikasi dan terverifikasi' }}</p>
                <div v-if="totals.gross_total" class="bar" aria-hidden="true"><template v-for="m in methods" :key="m.label"><i v-if="m.value" :style="{ flex: m.share, background: m.color }"></i></template></div>
                <dl class="lines"><div v-for="m in methods" :key="m.label"><dt><i class="dot" :style="{ background: m.color }"></i>{{ m.label }}</dt><dd>{{ rp(m.value) }} <span class="soft small">{{ pct(m.share) }}</span></dd></div></dl>
            </section>
            <section class="card">
                <header><h2>Uang yang sudah bergerak</h2></header>
                <dl class="lines">
                    <div><dt>Setor tunai</dt><dd>{{ rp(totals.deposited) }}</dd></div>
                    <div><dt>Transfer ke Agrinas</dt><dd>{{ rp(totals.transferred) }}</dd></div>
                    <div><dt>Settlement QRIS</dt><dd>{{ rp(totals.qris_net) }}<div class="soft small">bruto {{ rp(totals.qris_gross) }}, biaya {{ rp(totals.qris_fee) }}</div></dd></div>
                    <div><dt>Settlement EDC</dt><dd>{{ rp(totals.edc_net) }}<div class="soft small">bruto {{ rp(totals.edc_gross) }}, biaya {{ rp(totals.edc_fee) }}</div></dd></div>
                </dl>
            </section>
        </div>

        <TrendChart :trend="trend" />

        <section class="card flush">
            <header><h2>Rekap selisih transaksi</h2><Link :href="link('/rekap', { report: 'selisih' })">Lihat rincian</Link></header>
            <div class="scroll"><table>
                <thead><tr><th>Pemeriksaan</th><th class="n">Laporan selisih</th><th class="n">Total kurang</th><th class="n">Total lebih</th><th class="n">Belum jatuh tempo</th><th class="n">Tanpa kebijakan</th></tr></thead>
                <tbody><tr v-for="d in differences" :key="d.item"><td>{{ d.label }}</td><td class="n">{{ num(d.cases) }}</td><td class="n" :class="{ neg: d.short }">{{ rp(d.short) }}</td><td class="n">{{ rp(d.over_amount) }}</td><td class="n">{{ num(d.waiting) }}</td><td class="n">{{ num(d.no_policy) }}</td></tr></tbody>
            </table></div>
        </section>

        <section class="card flush">
            <header><div><h2>Daftar KDMP wilayah ASR</h2><p class="soft small">Pilih KDMP yang tertunggak untuk mengingatkan manajernya melalui WhatsApp.</p></div><div class="row"><button type="button" class="btn slim" @click="selectAllMissing">Pilih semua tertunggak</button><button type="button" class="btn primary slim" :disabled="!selectedRecipientCount" @click="startBlast">Mulai blast ({{ selectedRecipientCount }})</button><Link v-if="compliance.missing" :href="link('/rekap', { report: 'belum-masuk', status: null })">Lihat shift tertunggak</Link></div></header>
            <p v-if="!compliance.list.length" class="empty">Belum ada KDMP aktif pada wilayah dan filter ini.</p>
            <template v-else>
            <div class="kdmp-toolbar">
                <label class="kdmp-search">Cari KDMP<input v-model="kdmpSearch" type="search" placeholder="Nama KDMP, kecamatan, manajer"></label>
                <label>Kecamatan<select v-model="kdmpKecamatan"><option value="">Semua kecamatan</option><option v-for="k in options.kecamatans" :key="k.id" :value="k.name">{{ k.name }}</option></select></label>
                <label>Status<select v-model="kdmpStatus"><option value="">Semua status</option><option value="missing">Tertunggak</option><option value="complete">Lengkap</option><option value="upcoming">Belum waktunya</option></select></label>
                <label>Baris per halaman<select v-model.number="kdmpPerPage"><option :value="10">10</option><option :value="25">25</option><option :value="50">50</option></select></label>
            </div>
            <p v-if="!filteredKdmps.length" class="empty">Tidak ada KDMP yang cocok dengan filter ini.</p>
            <div v-else class="scroll"><table>
                <thead><tr><th>Pilih</th><th>KDMP</th><th>Kecamatan</th><th class="n">Laporan masuk</th><th class="n">Shift tertunggak</th><th>Status</th><th>Terakhir tertunggak</th><th>Hubungi</th></tr></thead>
                <tbody><tr v-for="k in pagedKdmps" :key="k.id"><td><input v-if="k.missing && k.managers.some((m) => m.phone)" type="checkbox" :checked="selectedKdmps.includes(k.id)" :aria-label="`Pilih ${k.name} untuk pengingat WhatsApp`" @change="toggleKdmp(k.id, $event.target.checked)"></td><td>{{ k.name }}</td><td>{{ k.kecamatan }}</td><td class="n">{{ num(k.reported) }}</td><td class="n">{{ num(k.missing) }}</td><td>{{ k.missing ? 'Tertunggak' : k.reported ? 'Lengkap' : 'Belum waktunya' }}</td><td v-if="k.last_missing">{{ date(k.last_missing.date) }}, {{ k.last_missing.shift }} <span class="soft small">{{ k.last_missing.draft ? 'masih draft' : '' }} {{ k.last_missing.overdue ? 'lewat batas' : '' }}</span></td><td v-else>—</td><td><template v-if="k.missing"><div v-for="m in k.managers" :key="m.name" class="stack" style="gap: 4px; margin-bottom: 4px"><a v-if="m.phone" class="btn slim" :href="waHref(k, m)" target="_blank" rel="noopener">Ingatkan via WhatsApp · {{ m.name }}</a><span v-else class="soft small">{{ m.name }}: <Link href="/pengaturan/pengguna">isi nomor WA</Link></span></div><span v-if="!k.managers.length" class="soft small">Belum ada akun manajer</span></template><span v-else>—</span></td></tr></tbody>
            </table></div>
            <div v-if="filteredKdmps.length" class="kdmp-pagination"><span>Menampilkan {{ num((kdmpPage - 1) * Number(kdmpPerPage) + 1) }}–{{ num(Math.min(kdmpPage * Number(kdmpPerPage), filteredKdmps.length)) }} dari {{ num(filteredKdmps.length) }} KDMP</span><div class="row"><button type="button" class="btn slim" :disabled="kdmpPage <= 1" @click="kdmpPage--">Sebelumnya</button><span class="small">Halaman {{ kdmpPage }} dari {{ kdmpPageCount }}</span><button type="button" class="btn slim" :disabled="kdmpPage >= kdmpPageCount" @click="kdmpPage++">Berikutnya</button></div></div>
            </template>
        </section>
    </div>
    <aside v-if="blastQueue.length" class="blast-panel" role="dialog" aria-label="Blast pengingat WhatsApp">
        <button type="button" class="link blast-close" aria-label="Tutup blast" @click="blastQueue = []">×</button>
        <b>Blast pengingat WhatsApp</b>
        <p class="soft small">Penerima {{ blastIndex + 1 }} dari {{ blastQueue.length }}: {{ blastQueue[blastIndex].name }} · {{ blastQueue[blastIndex].kdmp }}</p>
        <p class="small">WhatsApp menyiapkan pesan untuk Anda. Kirim di WhatsApp, lalu lanjut ke chat berikutnya.</p>
        <div class="row"><button v-if="!chatOpened" type="button" class="btn primary" @click="openBlastChat">Buka chat WhatsApp</button><button v-else type="button" class="btn primary" @click="nextBlastRecipient">{{ blastIndex + 1 === blastQueue.length ? 'Selesai' : 'Sudah dikirim · berikutnya' }}</button><button type="button" class="btn" @click="blastQueue = []">Akhiri blast</button></div>
    </aside>
</template>
