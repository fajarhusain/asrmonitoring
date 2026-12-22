<script setup>
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import Field from './Field.vue';
import MoneyInput from './MoneyInput.vue';
import Documents from './Documents.vue';
import { rp } from '../format';

const props = defineProps({ form: Object, sections: { type: Array, default: () => ['transfers', 'settlements'] }, report: Object, maxKb: Number, showTransferProof: Boolean });
const accounts = [
    { bank: 'BNI', number: '2047551278', value: 'PT Agrinas Pangan Nusantara - BNI 2047551278' },
    { bank: 'BRI', number: '039001001976308', value: 'PT Agrinas Pangan Nusantara - BRI 039001001976308' },
];
const copied = ref('');
const scanning = ref(null);
const scanMessage = ref('');
const visible = computed(() => [...(props.sections.includes('transfers') ? ['transfers'] : []), ...(props.sections.includes('settlements') ? ['settlements'] : [])]);
const transferTotal = computed(() => props.form.transfers.reduce((sum, row) => sum + (row.amount || 0), 0));
function currentLocalDateTime() {
    const now = new Date();
    now.setMinutes(now.getMinutes() - now.getTimezoneOffset());
    return now.toISOString().slice(0, 16);
}
async function copyAccount(number) {
    try {
        await navigator.clipboard.writeText(number);
        copied.value = number;
        window.setTimeout(() => { if (copied.value === number) copied.value = ''; }, 1800);
    } catch {
        copied.value = 'error';
        window.setTimeout(() => { copied.value = ''; }, 2500);
    }
}
async function scanTransferProof(index, event) {
    const file = event.target.files?.[0];
    event.target.value = '';
    if (!file) return;
    await scanTransferFile(index, file);
}
async function chooseTransferProof(index) {
    if (typeof window.showOpenFilePicker !== 'function') return;
    try {
        const [handle] = await window.showOpenFilePicker({ multiple: false, types: [{ description: 'Bukti transfer', accept: { 'image/jpeg': ['.jpg', '.jpeg'], 'image/png': ['.png'] } }] });
        await scanTransferFile(index, await handle.getFile());
    } catch (error) {
        if (error.name !== 'AbortError') scanMessage.value = `Pemilih berkas gagal dibuka: ${error.message}`;
    }
}
async function scanTransferFile(index, file) {
    if (!/\.(jpe?g|png)$/i.test(file.name) || file.size > props.maxKb * 1024) {
        scanMessage.value = `Pilih gambar JPG/PNG maksimal ${Math.round(props.maxKb / 102.4) / 10} MB.`;
        return;
    }
    scanning.value = index;
    scanMessage.value = '';
    try {
        const data = new FormData();
        data.append('file', file);
        const cookie = document.cookie.split('; ').find((item) => item.startsWith('XSRF-TOKEN='));
        const response = await fetch(`/laporan/${props.report.id}/bukti/scan-transfer`, {
            method: 'POST', body: data, credentials: 'same-origin',
            headers: cookie ? { 'X-XSRF-TOKEN': decodeURIComponent(cookie.slice('XSRF-TOKEN='.length)), Accept: 'application/json' } : { Accept: 'application/json' },
        });
        const result = await response.json();
        if (!response.ok) throw new Error(result.message || result.errors?.file?.[0] || 'Bukti gagal diunggah.');
        if (result.amount !== null) props.form.transfers[index].amount = result.amount;
        if (result.destination) props.form.transfers[index].destination = result.destination;
        if (result.reference) props.form.transfers[index].reference = result.reference;
        const usedCurrentTime = !result.transferred_at;
        props.form.transfers[index].transferred_at = result.transferred_at || currentLocalDateTime();
        scanMessage.value = result.ocr_available
            ? `${result.amount || result.destination || result.reference ? 'Bukti tersimpan. Hasil baca otomatis sudah diisi; silakan periksa semua kolom.' : 'Bukti tersimpan. Data selain waktu tidak terbaca, silakan isi manual.'}${usedCurrentTime ? ' Waktu transfer tidak terbaca, jadi diisi dengan waktu saat ini; silakan sesuaikan jika perlu.' : ''}`
            : 'Bukti tersimpan. OCR tidak tersedia di server; waktu saat ini diisi sebagai sementara, silakan isi data transfer lainnya secara manual.';
        router.reload({ only: ['report'], preserveScroll: true, preserveState: true });
    } catch (error) {
        scanMessage.value = error.message;
    } finally {
        scanning.value = null;
    }
}
const blankTransfer = () => ({ amount: 0, destination: accounts[0].value, reference: '', transferred_at: '' });
const blankSettlement = () => ({ channel: 'qris', gross_amount: 0, fee_amount: 0, settled_on: '', reference: '' });
const err = (s, i, k) => props.form.errors[`${s}.${i}.${k}`];
const settlementTotal = computed(() => props.form.settlements.reduce((a, r) => a + (r.gross_amount || 0), 0));
</script>
<template>
    <section v-for="s in visible" :key="s" class="card">
        <template v-if="s === 'transfers'">
            <header><div><h2>Transfer omzet ke Agrinas</h2><p class="soft small">Isi setelah transfer berhasil dan unggah bukti transfer di bagian ini.</p></div><b v-if="transferTotal" class="n">{{ rp(transferTotal) }}</b></header>
            <div class="note" style="margin-bottom: 14px"><b>Rekening PT Agrinas Pangan Nusantara</b><div class="row" style="margin-top: 8px; flex-wrap: wrap">
                <div v-for="a in accounts" :key="a.bank" class="row" style="gap: 8px"><span>{{ a.bank }} <code>{{ a.number }}</code></span><button type="button" class="btn slim" @click="copyAccount(a.number)">{{ copied === a.number ? 'Tersalin' : 'Salin nomor' }}</button></div>
            </div><p v-if="copied === 'error'" class="small" role="status">Tidak dapat menyalin otomatis. Silakan salin nomor rekening secara manual.</p></div>

            <div class="stack" style="gap: 10px">
                <header><div><h3>Transfer</h3></div><button type="button" class="btn slim" @click="form.transfers.push(blankTransfer())">Tambah transfer</button></header>
                <div v-for="(r, i) in form.transfers" :key="`transfer-${i}`" class="item"><div class="grid">
                    <Field label="Nominal" :error="err('transfers', i, 'amount')"><MoneyInput v-model="r.amount" /></Field>
                    <Field label="Rekening tujuan" :error="err('transfers', i, 'destination')"><select v-model="r.destination" required><option v-for="a in accounts" :key="a.bank" :value="a.value">{{ a.bank }} — {{ a.number }}</option></select></Field>
                    <Field label="Nomor referensi" :error="err('transfers', i, 'reference')"><input v-model="r.reference" maxlength="100"></Field>
                    <Field label="Waktu transfer" :error="err('transfers', i, 'transferred_at')"><input v-model="r.transferred_at" type="datetime-local"><button type="button" class="link small" style="justify-self: start" @click="r.transferred_at = currentLocalDateTime()">Pakai waktu saat ini</button></Field>
                </div><div v-if="showTransferProof && report" class="upload-control"><button type="button" class="btn slim" :disabled="scanning !== null" @click="chooseTransferProof(i)">{{ scanning === i ? 'Mengunggah dan membaca…' : 'Unggah/pilih bukti transfer' }}</button><input :id="`transfer-proof-${report.id}-${i}`" type="file" class="file-control" accept=".jpg,.jpeg,.png" :disabled="scanning !== null" :aria-label="`Pilih bukti transfer ${i + 1}`" @change="scanTransferProof(i, $event)"></div><button type="button" class="link small neg" @click="form.transfers.splice(i, 1)">Hapus transfer</button></div>
            </div>
            <p v-if="scanMessage" class="small" role="status">{{ scanMessage }}</p>
            <div v-if="showTransferProof && report" class="stack" style="margin-top: 16px"><h3>Bukti transfer</h3><Documents :report="report" removable :max-kb="maxKb" :types="['agrinas_transfer']" :required-types="form.transfers.length ? ['agrinas_transfer'] : []" /></div>
        </template>

        <template v-else>
            <header><div><h2>Settlement QRIS dan EDC</h2><p class="soft small">Isi bila dana sudah cair. Nilai bruto dan biaya dicatat terpisah.</p></div><b v-if="settlementTotal" class="n">{{ rp(settlementTotal) }}</b></header>
            <div class="stack" style="gap: 12px">
                <div v-for="(r, i) in form.settlements" :key="`settlement-${i}`" class="item"><div class="grid">
                    <Field label="Kanal" :error="err('settlements', i, 'channel')"><select v-model="r.channel"><option value="qris">QRIS</option><option value="edc">EDC</option></select></Field>
                    <Field label="Nilai bruto" :error="err('settlements', i, 'gross_amount')"><MoneyInput v-model="r.gross_amount" /></Field>
                    <Field label="Biaya" :error="err('settlements', i, 'fee_amount')" :hint="`Bersih ${rp(Math.max(0, r.gross_amount - r.fee_amount))}`"><MoneyInput v-model="r.fee_amount" /></Field>
                    <Field label="Tanggal cair" :error="err('settlements', i, 'settled_on')"><input v-model="r.settled_on" type="date"></Field>
                    <Field label="Referensi (opsional)" :error="err('settlements', i, 'reference')"><input v-model="r.reference" maxlength="100"></Field>
                </div><button type="button" class="link small neg" @click="form.settlements.splice(i, 1)">Hapus baris</button></div>
                <div><button type="button" class="btn slim" @click="form.settlements.push(blankSettlement())">Tambah settlement</button></div>
            </div>
        </template>
    </section>
</template>
