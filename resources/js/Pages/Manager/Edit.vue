<script setup>
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import Documents from '../../Components/Documents.vue';
import Field from '../../Components/Field.vue';
import MoneyInput from '../../Components/MoneyInput.vue';
import MoneyRows from '../../Components/MoneyRows.vue';
import Reconciliation from '../../Components/Reconciliation.vue';
import StatusBadge from '../../Components/StatusBadge.vue';
import { longDate, rp } from '../../format';

const props = defineProps({ report: Object, maxKb: Number, hasDifferenceMinutesTemplate: Boolean });
const r = props.report;
const copy = (rows) => rows.map((x) => ({ ...x }));
const form = useForm({
    opened_at: r.opened_at ?? '', closed_at: r.closed_at ?? '', gross_total: r.gross_total, payments: { ...r.payments }, other_description: r.other_description ?? '',
    difference_note: r.difference_note ?? '', notes: r.notes ?? '', deposits: copy(r.deposits), transfers: copy(r.transfers), settlements: copy(r.settlements),
});
// Versi yang terakhir disimpan dari halaman ini. Sengaja tidak ikut berubah saat bukti diunggah.
const version = ref(r.lock_version);
const submitErrors = ref({});
const sending = ref(false);
const sum = computed(() => Object.values(form.payments).reduce((a, b) => a + b, 0));
const gap = computed(() => form.gross_total - sum.value);
const messages = computed(() => Object.values(submitErrors.value));
const hasDifference = computed(() => props.report.reconciliation.some((row) => row.status === 'difference'));
const minutesUploaded = computed(() => props.report.documents.find((doc) => doc.type === 'difference_minutes')?.files.length > 0);

function save(after) {
    submitErrors.value = {};
    form.transform((d) => ({ ...d, lock_version: version.value })).put(`/laporan/${r.id}`, {
        preserveScroll: true, preserveState: true,
        onSuccess: (page) => {
            version.value = page.props.report.lock_version;
            form.defaults();
            after?.(page);
        },
    });
}
function submit() {
    save((page) => {
        const fresh = page.props.report;
        const hasDifference = fresh.reconciliation.some((row) => row.status === 'difference');
        const hasMinutes = (fresh.documents.find((doc) => doc.type === 'difference_minutes')?.files.length ?? 0) > 0;
        if (hasDifference && !hasMinutes) {
            submitErrors.value = { attachments: 'Ada selisih. Unggah berita acara yang sudah diisi sebelum mengirim laporan.' };
            return;
        }
        sending.value = true;
        router.post(`/laporan/${r.id}/kirim`, { lock_version: version.value }, { preserveState: true, onError: (e) => (submitErrors.value = e), onFinish: () => (sending.value = false) });
    });
}
function setCloseTimeNow() {
    const now = new Date();
    now.setMinutes(now.getMinutes() - now.getTimezoneOffset());
    form.closed_at = now.toISOString().slice(0, 16);
}
function downloadMinutes() {
    save(() => { window.location.href = `/laporan/${r.id}/template-berita-acara`; });
}
const last = computed(() => props.report.verifications[0]);
const correction = computed(() => props.report.corrections.find((c) => c.status === 'approved'));
</script>
<template>
    <Head title="Isi laporan" />
    <div class="head"><div><h1>Close shift {{ longDate(report.date) }}</h1><p class="soft">{{ report.kdmp }}, {{ report.shift }}</p></div><StatusBadge :status="report.status" /></div>
    <form class="stack" @submit.prevent="submit">
        <div v-if="report.status === 'revision'" class="note warn"><b>Catatan ASR</b><p class="pre">{{ correction && (!last || correction.decided_at >= last.at) ? correction.decision_note : last?.note }}</p></div>

        <section class="card">
            <header><h2>Waktu operasional</h2></header>
            <div class="grid">
                <Field label="Mulai operasional" :error="form.errors.opened_at"><input v-model="form.opened_at" type="datetime-local"></Field>
                <Field label="Tutup shift" hint="Bisa diisi dengan tanggal dan waktu saat ini." :error="form.errors.closed_at ?? submitErrors.closed_at"><input v-model="form.closed_at" type="datetime-local"><button type="button" class="link small" style="justify-self: start" @click="setCloseTimeNow">Pakai waktu saat ini</button></Field>
            </div>
        </section>

        <section class="card">
            <header><div><h2>Omzet bruto</h2><p class="soft small">Isi nilai transaksi sebelum dipotong biaya QRIS atau EDC.</p></div></header>
            <div class="grid">
                <Field label="Total omzet" :error="form.errors.gross_total ?? submitErrors.gross_total"><MoneyInput v-model="form.gross_total" /></Field>
                <Field label="Tunai" :error="form.errors['payments.cash']"><MoneyInput v-model="form.payments.cash" /></Field>
                <Field label="QRIS" :error="form.errors['payments.qris']"><MoneyInput v-model="form.payments.qris" /></Field>
                <Field label="EDC" :error="form.errors['payments.edc']"><MoneyInput v-model="form.payments.edc" /></Field>
                <Field label="Metode lain (opsional)" :error="form.errors['payments.other']"><MoneyInput v-model="form.payments.other" /></Field>
                <Field v-if="form.payments.other" label="Nama metode lain" :error="form.errors.other_description ?? submitErrors.other_description"><input v-model="form.other_description" maxlength="150"></Field>
            </div>
            <p v-if="form.gross_total || sum" class="note" :class="gap ? 'bad' : 'good'" style="margin-top: 14px" role="status">{{ gap ? `Rincian pembayaran ${rp(sum)}. ${gap > 0 ? 'Kurang' : 'Lebih'} ${rp(Math.abs(gap))} dari total omzet.` : 'Total omzet sama dengan rincian pembayaran.' }}</p>
        </section>

        <MoneyRows :form="form" :report="report" :max-kb="maxKb" show-transfer-proof />

        <section class="card">
            <header><div><h2>Bukti transaksi</h2><p class="soft small">JPG, JPEG, PNG, atau PDF, maksimal {{ Math.round(maxKb / 102.4) / 10 }} MB. Berkas langsung tersimpan setelah dipilih. Daftar yang wajib diperbarui setiap draft disimpan.</p></div></header>
            <Documents :report="report" editable removable :max-kb="maxKb" :exclude-types="['agrinas_transfer', 'difference_minutes']" />
        </section>

        <section class="card flush"><header><div><h2>Pemeriksaan selisih</h2><p class="soft small">Dihitung dari draft terakhir yang disimpan.</p></div></header><Reconciliation :rows="report.reconciliation" />
            <div v-if="hasDifference" class="stack" style="padding: 0 20px 20px; gap: 12px">
                <h3>Berita acara selisih</h3>
                <p class="soft small">Isi template sesuai rincian selisih di atas, lalu unggah berita acara sebelum mengirim laporan.</p>
                <p v-if="hasDifferenceMinutesTemplate" class="small"><button type="button" class="btn slim" :disabled="form.processing || sending" @click="downloadMinutes">Unduh berita acara terisi otomatis</button></p>
                <p v-else class="note warn">Template belum tersedia. Minta admin mengunggah template berita acara.</p>
                <Documents :report="report" editable removable :max-kb="maxKb" :types="['difference_minutes']" />
                <p v-if="!minutesUploaded" class="note warn">Berita acara wajib diunggah sebelum laporan bisa dikirim ke ASR.</p>
                <Field label="Catatan selisih" hint="Jelaskan penyebab selisih. Catatan ini akan dimasukkan ke berita acara." :error="form.errors.difference_note ?? submitErrors.difference_note"><textarea v-model="form.difference_note" maxlength="2000"></textarea></Field>
            </div>
        </section>

        <section class="card">
            <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(260px, 1fr))">
                <Field label="Keterangan tambahan (opsional)" :error="form.errors.notes"><textarea v-model="form.notes" maxlength="2000"></textarea></Field>
            </div>
        </section>

        <div v-if="messages.length" class="note bad" role="alert"><b>Laporan belum bisa dikirim</b><ul><li v-for="m in messages" :key="m">{{ m }}</li></ul></div>
        <div v-else-if="form.hasErrors" class="note bad" role="alert">Beberapa isian belum benar. Periksa kolom yang ditandai merah.</div>

        <div class="actions"><span class="soft small">{{ form.isDirty ? 'Ada perubahan yang belum disimpan' : 'Semua perubahan tersimpan' }}</span><div class="row" style="flex: 0 1 auto"><button type="button" class="btn" :disabled="form.processing || sending" @click="save()">Simpan draft</button><button class="btn primary" :disabled="form.processing || sending || (hasDifference && !minutesUploaded)">Kirim ke ASR</button></div></div>
    </form>
</template>
