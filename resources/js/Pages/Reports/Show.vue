<script setup>
import { computed, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import Documents from '../../Components/Documents.vue';
import Field from '../../Components/Field.vue';
import MoneyRows from '../../Components/MoneyRows.vue';
import Reconciliation from '../../Components/Reconciliation.vue';
import StatusBadge from '../../Components/StatusBadge.vue';
import { date, dateTime, longDate, rp } from '../../format';

const props = defineProps({ report: Object, can: Object, reuse: Object, history: Array, maxKb: Number, hasDifferenceMinutesTemplate: Boolean });
const methods = [['cash', 'Tunai'], ['qris', 'QRIS'], ['edc', 'EDC'], ['other', 'Lainnya']];
const verdict = useForm({ decision: '', note: '' });
const normalization = useForm({
    gross_total: props.report.gross_total,
    payments: { cash: props.report.payments.cash ?? 0, qris: props.report.payments.qris ?? 0, edc: props.report.payments.edc ?? 0, other: props.report.payments.other ?? 0 },
    normalization_note: props.report.normalization?.note ?? '',
});
const normalize = () => normalization.transform((d) => ({ ...d, lock_version: props.report.lock_version })).post(`/laporan/${props.report.id}/normalisasi`, { preserveScroll: true });
const decide = (decision) => verdict.transform((d) => ({ ...d, decision, lock_version: props.report.lock_version })).post(`/laporan/${props.report.id}/verifikasi`, { preserveScroll: true, onSuccess: () => verdict.reset() });
const correction = useForm({ reason: '' });
const ruling = useForm({ decision_note: '' });
const rule = (c, approve) => ruling.transform((d) => ({ ...d, approve })).post(`/koreksi/${c.id}`, { preserveScroll: true, onSuccess: () => ruling.reset() });
const adding = ref(false);
const late = useForm({ deposits: [], transfers: [], settlements: [] });
const sendLate = () => late.post(`/laporan/${props.report.id}/susulan`, { preserveScroll: true, onSuccess: () => { late.reset(); adding.value = false; } });
const cstatus = { pending: 'Menunggu keputusan', approved: 'Disetujui', rejected: 'Ditolak' };
const hasDifference = computed(() => props.report.reconciliation.some((row) => row.status === 'difference'));
</script>
<template>
    <Head :title="`${report.kdmp}, ${date(report.date)}`" />
    <div class="head">
        <div><h1>{{ report.kdmp }}</h1><p class="soft">{{ longDate(report.date) }}, {{ report.shift }}. Kecamatan {{ report.kecamatan }}.</p></div>
        <div class="row"><StatusBadge :status="report.status" /><a class="btn" :href="`/laporan/${report.id}/pdf`">Unduh PDF</a><Link v-if="can.edit" class="btn primary" :href="`/laporan/${report.id}/ubah`">{{ report.status === 'revision' ? 'Perbaiki laporan' : 'Lanjutkan isi' }}</Link></div>
    </div>
    <div class="two">
        <div class="stack">
            <section class="card">
                <h2>Omzet bruto</h2><div class="big">{{ rp(report.gross_total) }}</div>
                <dl class="lines" style="margin-top: 10px"><div v-for="[k, l] in methods" :key="k"><dt>{{ l }}<template v-if="k === 'other' && report.other_description"> ({{ report.other_description }})</template></dt><dd>{{ rp(report.payments[k]) }}</dd></div></dl>
            </section>
            <section class="card flush"><header><h2>Pemeriksaan selisih</h2></header><Reconciliation :rows="report.reconciliation" />
                <div v-if="hasDifference || report.normalization" class="stack" style="padding: 0 20px 20px; gap: 12px">
                    <h3>Berita acara selisih</h3>
                    <p class="soft small">Format mengikuti berita acara kesalahan input. Identitas, nomor surat, kronologi, angka sebelum dan sesudah koreksi ASR, catatan, dan foto bukti pada laporan terisi otomatis sebagai lampiran.</p>
                    <a v-if="hasDifferenceMinutesTemplate" class="btn slim" style="justify-self: start" :href="`/laporan/${report.id}/template-berita-acara`">Unduh berita acara terisi otomatis</a>
                    <p v-else class="note warn">Template belum tersedia. Minta admin mengunggah template berita acara.</p>
                    <Documents :report="report" :editable="can.late" :max-kb="maxKb" :types="['difference_minutes']" />
                    <p v-if="!report.documents.find((doc) => doc.type === 'difference_minutes')?.files.length" class="note warn">Berita acara belum diunggah.</p>
                </div>
            </section>
            <section v-if="report.difference_note || report.notes" class="card stack">
                <div v-if="report.difference_note"><h3>Catatan selisih dari manajer</h3><p class="pre">{{ report.difference_note }}</p></div>
                <div v-if="report.notes"><h3>Keterangan tambahan</h3><p class="pre">{{ report.notes }}</p></div>
            </section>

            <section class="card flush">
                <header><h2>Transfer Agrinas & settlement</h2><button v-if="can.late && !adding" type="button" class="btn slim" @click="adding = true">Tambah pembayaran susulan</button></header>
                <p v-if="!report.deposits.length && !report.transfers.length && !report.settlements.length" class="empty">Belum ada yang dicatat.</p>
                <div v-else class="scroll"><table>
                    <thead><tr><th>Jenis</th><th>Waktu</th><th>Referensi</th><th class="n">Nominal</th></tr></thead>
                    <tbody>
                        <tr v-for="(d, i) in report.deposits" :key="'d' + i"><td>Setoran tunai lama<div class="soft small">{{ d.destination }}</div></td><td>{{ dateTime(d.deposited_at) }}</td><td>{{ d.reference || '-' }}</td><td class="n">{{ rp(d.amount) }}</td></tr>
                        <tr v-for="(d, i) in report.transfers" :key="'t' + i"><td>Transfer ke Agrinas<div class="soft small">{{ d.destination }}</div></td><td>{{ dateTime(d.transferred_at) }}</td><td>{{ d.reference }}</td><td class="n">{{ rp(d.amount) }}</td></tr>
                        <tr v-for="(d, i) in report.settlements" :key="'s' + i"><td>Settlement {{ d.channel.toUpperCase() }}</td><td>{{ date(d.settled_on) }}</td><td>{{ d.reference || '-' }}</td><td class="n">{{ rp(d.net_amount) }}<div class="soft small">bruto {{ rp(d.gross_amount) }}, biaya {{ rp(d.fee_amount) }}</div></td></tr>
                    </tbody>
                </table></div>
                <div v-if="report.transfers.length || can.late" style="padding: 0 20px 16px">
                    <h3>Bukti transfer Agrinas</h3>
                    <Documents :report="report" :editable="can.late" :max-kb="maxKb" :types="['agrinas_transfer']" :required-types="report.transfers.length || late.transfers.length ? ['agrinas_transfer'] : []" />
                </div>
            </section>
            <form v-if="adding" class="stack" @submit.prevent="sendLate">
                <p class="note">Baris yang ditambahkan di sini tidak bisa diubah lagi oleh Anda. Unggah juga buktinya di bagian bawah.</p>
                <MoneyRows :form="late" />
                <div class="row"><button class="btn primary" :disabled="late.processing">Tambahkan ke laporan</button><button type="button" class="btn" @click="adding = false">Batal</button></div>
            </form>

            <section class="card"><header><h2>Bukti transaksi</h2></header><Documents :report="report" :editable="can.late" :max-kb="maxKb" :exclude-types="['agrinas_transfer', 'difference_minutes']" /></section>
        </div>

        <div class="stack">
            <div v-if="reuse && (reuse.references.length || reuse.files.length)" class="note warn"><b>Perlu dicek</b><ul>
                <li v-for="x in reuse.references" :key="'r' + x.id + x.reference">Nomor referensi {{ x.reference }} juga dipakai di <Link :href="`/laporan/${x.id}`">{{ x.label }}</Link></li>
                <li v-for="x in reuse.files" :key="'f' + x.id + x.name">Berkas yang sama ({{ x.name }}) juga ada di <Link :href="`/laporan/${x.id}`">{{ x.label }}</Link></li>
            </ul></div>

            <section v-if="can.verify" class="card">
                <header><h2>Keputusan ASR</h2></header>
                <div class="stack" style="gap: 12px">
                    <section v-if="hasDifference && report.status === 'submitted'" class="item" style="background: #fffaf2; border-color: #f2c47c">
                        <div><h3>Normalisasi angka laporan</h3><p class="soft small">Periksa bukti, lalu masukkan angka yang benar. Nilai awal tetap tersimpan dan kedua angka dicantumkan di berita acara.</p></div>
                        <div class="grid">
                            <Field label="Omzet bruto yang benar" :error="normalization.errors.gross_total"><input v-model.number="normalization.gross_total" type="number" min="0" step="1"></Field>
                            <Field v-for="[key, label] in methods" :key="key" :label="`${label} yang benar`" :error="normalization.errors[`payments.${key}`]"><input v-model.number="normalization.payments[key]" type="number" min="0" step="1"></Field>
                        </div>
                        <Field label="Dasar koreksi" hint="Contoh: disesuaikan dengan total kas pada struk POS dan bukti transaksi." :error="normalization.errors.normalization_note"><textarea v-model="normalization.normalization_note" maxlength="2000"></textarea></Field>
                        <p v-if="normalization.errors.normalization" class="note bad">{{ normalization.errors.normalization }}</p>
                        <div><button type="button" class="btn" :disabled="normalization.processing" @click="normalize">Simpan normalisasi</button></div>
                    </section>
                    <p v-if="report.normalization" class="note warn">Angka dinormalisasi oleh {{ report.normalization.by }} pada {{ dateTime(report.normalization.at) }}. Dasar: {{ report.normalization.note }}</p>
                    <Field label="Catatan pemeriksaan" :error="verdict.errors.note"><textarea v-model="verdict.note" maxlength="2000"></textarea></Field>
                    <p v-if="verdict.errors.decision" class="note bad" role="alert">{{ verdict.errors.decision }}</p>
                    <div class="row"><template v-if="report.status === 'submitted'"><button type="button" class="btn primary" :disabled="verdict.processing" @click="decide('approved')">Setujui</button><button type="button" class="btn" :disabled="verdict.processing" @click="decide('revision')">Minta revisi</button><button type="button" class="btn danger" :disabled="verdict.processing" @click="decide('rejected')">Tolak</button></template><button v-else type="button" class="btn" :disabled="verdict.processing" @click="decide('revision')">Buka kembali untuk revisi</button></div>
                </div>
            </section>

            <section v-if="report.corrections.length || can.correct" class="card">
                <header><h2>Koreksi laporan terverifikasi</h2></header>
                <ul v-if="report.corrections.length" class="log"><li v-for="c in report.corrections" :key="c.id">
                    <b>{{ cstatus[c.status] }}</b><span class="pre">{{ c.reason }}</span><span class="soft small">Diajukan {{ c.by }}, {{ dateTime(c.at) }}. Omzet saat itu {{ rp(c.before_total) }}.</span>
                    <span v-if="c.decision_note" class="small pre">Keputusan {{ c.decider }}, {{ dateTime(c.decided_at) }}: {{ c.decision_note }}</span>
                    <form v-if="c.status === 'pending' && can.decideCorrection" class="stack" style="gap: 10px; margin-top: 8px" @submit.prevent="rule(c, true)">
                        <Field label="Catatan keputusan" :error="ruling.errors.decision_note"><textarea v-model="ruling.decision_note" maxlength="2000"></textarea></Field>
                        <div class="row"><button class="btn primary" :disabled="ruling.processing">Setujui koreksi</button><button type="button" class="btn danger" :disabled="ruling.processing" @click="rule(c, false)">Tolak koreksi</button></div>
                    </form>
                </li></ul>
                <form v-if="can.correct && !report.corrections.some((c) => c.status === 'pending')" class="stack" style="gap: 12px" @submit.prevent="correction.post(`/laporan/${report.id}/koreksi`, { preserveScroll: true, onSuccess: () => correction.reset() })">
                    <Field label="Alasan koreksi" hint="Laporan ini terkunci. Jika ASR menyetujui, laporan dibuka lagi lalu diverifikasi ulang." :error="correction.errors.reason"><textarea v-model="correction.reason" maxlength="2000"></textarea></Field>
                    <div><button class="btn" :disabled="correction.processing">Ajukan koreksi</button></div>
                </form>
            </section>

            <section class="card">
                <header><h2>Waktu</h2></header>
                <dl class="lines"><div><dt>Mulai operasional</dt><dd>{{ dateTime(report.opened_at) }}</dd></div><div><dt>Tutup shift</dt><dd>{{ dateTime(report.closed_at) }}</dd></div><div><dt>Dikirim</dt><dd>{{ report.submitted ? dateTime(report.submitted.at) : '-' }}<div v-if="report.submitted" class="soft small">{{ report.submitted.by }}</div></dd></div></dl>
            </section>
            <section v-if="report.verifications.length" class="card">
                <header><h2>Riwayat verifikasi</h2></header>
                <ul class="log"><li v-for="v in report.verifications" :key="v.id"><div><StatusBadge :status="v.decision" /></div><span class="pre">{{ v.note }}</span><span class="soft small">{{ v.by }}, {{ dateTime(v.at) }}</span></li></ul>
            </section>
            <details class="card"><summary><b>Jejak perubahan</b> <span class="soft small">{{ history.length }} catatan</span></summary><ul class="log" style="margin-top: 14px; gap: 8px"><li v-for="h in history" :key="h.id" class="small"><span>{{ h.action }}</span><span class="soft">{{ h.user }}, {{ dateTime(h.at) }}</span></li></ul></details>
        </div>
    </div>
</template>
