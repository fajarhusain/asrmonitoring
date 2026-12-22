<script setup>
import { computed, ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import Field from '../../Components/Field.vue';
import MoneyInput from '../../Components/MoneyInput.vue';
import { date, dateTime, rp } from '../../format';
const props = defineProps({ policies: Array, kinds: Object, bases: Object, kdmps: Array, differenceMinutesTemplate: Object, maxKb: Number });
const today = new Date().toLocaleDateString('sv-SE');
const dlg = ref(null);
const endDlg = ref(null);
const ending = ref(null);
const form = useForm({ kind: 'qris_settlement', kdmp_id: null, base: null, percent: null, retained_amount: 0, due_days: 1, tolerance: 0, effective_from: today, effective_to: '', legal_basis: '' });
const end = useForm({ effective_to: today });
const template = useForm({ file: null });
const obligation = computed(() => false);
const pct = (p) => Number(p).toLocaleString('id-ID');
const live = (p) => p.from <= today && (!p.to || p.to >= today);
const unset = computed(() => Object.entries(props.kinds).filter(([, l]) => !props.policies.some((p) => p.kind === l && !p.kdmp && live(p))).map(([, l]) => l));
const save = () => form.transform((d) => ({ ...d, effective_to: d.effective_to || null })).post('/pengaturan/kebijakan', { onSuccess: () => { dlg.value?.close(); form.reset(); } });
const finish = () => end.post(`/pengaturan/kebijakan/${ending.value.id}/akhiri`, { onSuccess: () => endDlg.value?.close() });
const saveTemplate = () => template.post('/pengaturan/template-berita-acara', { forceFormData: true, preserveScroll: true, onSuccess: () => template.reset() });
</script>
<template>
    <Head title="Kebijakan setoran" />
    <div class="head"><div><h1>Kebijakan setoran dan transfer</h1><p class="soft">Kewajiban dihitung hanya dari kebijakan di halaman ini.</p></div><button class="btn primary" @click="form.clearErrors(); dlg.showModal()">Tambah kebijakan</button></div>
    <div class="stack">
        <section class="card stack" style="gap: 12px">
            <div><h2>Template berita acara selisih</h2><p class="soft small">Format berita acara mengikuti contoh kesalahan input close shift. Sistem mengisi identitas, nomor surat, kronologi, nilai awal, normalisasi ASR, dan catatan. Maksimal {{ Math.round(maxKb / 102.4) / 10 }} MB.</p></div>
            <p v-if="differenceMinutesTemplate" class="small">Template aktif: <a href="/template/berita-acara-selisih">{{ differenceMinutesTemplate.original_name }}</a><span class="soft"> · diperbarui {{ dateTime(differenceMinutesTemplate.updated_at.slice(0, 16)) }}</span></p>
            <p v-else class="note warn">Template belum diunggah. Unggah template agar dapat digunakan manajer.</p>
            <form class="row" @submit.prevent="saveTemplate">
                <Field label="Pilih template DOCX" hint="Template khusus harus memakai penanda identitas, nomor BA, kronologi, catatan, BARIS_1 sampai BARIS_5, dan {{LAMPIRAN_BUKTI}} agar bukti unggahan masuk ke BA." :error="template.errors.file"><input type="file" accept=".docx" required @change="template.file = $event.target.files[0]"></Field>
                <button class="btn primary" :disabled="template.processing || !template.file">{{ template.processing ? 'Mengunggah…' : 'Simpan template' }}</button>
            </form>
        </section>
        <p v-if="unset.length" class="note warn">Belum ada kebijakan umum yang berlaku untuk: {{ unset.join(', ') }}. Tanpa kebijakan, sistem tidak menetapkan kewajiban atau tenggat.</p>
        <section v-if="policies.length" class="card flush"><div class="scroll"><table>
            <thead><tr><th>Jenis</th><th>Berlaku untuk</th><th>Perhitungan</th><th>Tenggat</th><th class="n">Toleransi</th><th>Masa berlaku</th><th></th></tr></thead>
            <tbody><tr v-for="p in policies" :key="p.id"><td>{{ p.kind }}<div class="soft small">{{ p.legal_basis }}</div></td><td>{{ p.kdmp ?? 'Semua KDMP' }}</td>
                <td><template v-if="p.base">{{ pct(p.percent) }}% dari {{ p.base.toLowerCase() }}<div v-if="p.retained_amount" class="soft small">dikurangi kas ditahan {{ rp(p.retained_amount) }}</div></template><template v-else>Settlement bruto = transaksi bruto</template></td>
                <td class="nowrap">{{ p.due_days ? `H+${p.due_days}` : 'Hari yang sama' }}</td><td class="n">{{ rp(p.tolerance) }}</td><td>{{ date(p.from) }} sampai {{ p.to ? date(p.to) : 'seterusnya' }}<div class="soft small">oleh {{ p.by }}</div></td>
                <td class="n"><button v-if="!p.to || p.to >= today" class="link" @click="ending = p; end.clearErrors(); endDlg.showModal()">Akhiri</button></td></tr></tbody>
        </table></div></section>
    </div>
    <dialog ref="dlg"><form class="stack" @submit.prevent="save">
        <h2>Tambah kebijakan</h2>
        <div class="grid">
            <Field label="Jenis" :error="form.errors.kind"><select v-model="form.kind"><option v-for="(l, k) in kinds" :key="k" :value="k">{{ l }}</option></select></Field>
            <Field label="Berlaku untuk" hint="Kebijakan khusus mengalahkan kebijakan umum." :error="form.errors.kdmp_id"><select v-model="form.kdmp_id"><option :value="null">Semua KDMP</option><option v-for="k in kdmps" :key="k.id" :value="k.id">{{ k.name }}</option></select></Field>
        </div>
        <div v-if="obligation" class="grid">
            <Field label="Dasar perhitungan" :error="form.errors.base"><select v-model="form.base"><option v-for="(l, k) in bases" :key="k" :value="k">{{ l }}</option></select></Field>
            <Field label="Persentase" :error="form.errors.percent"><input v-model="form.percent" type="number" min="0" max="100" step="0.01" required></Field>
            <Field label="Kas yang boleh ditahan" :error="form.errors.retained_amount"><MoneyInput v-model="form.retained_amount" /></Field>
        </div>
        <div class="grid">
            <Field label="Tenggat (hari)" hint="0 berarti hari yang sama." :error="form.errors.due_days"><input v-model.number="form.due_days" type="number" min="0" max="60" required></Field>
            <Field label="Toleransi selisih" :error="form.errors.tolerance"><MoneyInput v-model="form.tolerance" /></Field>
        </div>
        <div class="grid"><Field label="Berlaku mulai" :error="form.errors.effective_from"><input v-model="form.effective_from" type="date" required></Field><Field label="Berlaku sampai (opsional)" :error="form.errors.effective_to"><input v-model="form.effective_to" type="date"></Field></div>
        <Field label="Dasar keputusan (opsional)" hint="Misalnya nomor surat keputusan." :error="form.errors.legal_basis"><input v-model="form.legal_basis" maxlength="200"></Field>
        <p class="soft small">Kebijakan tidak bisa diedit setelah disimpan. Untuk mengubahnya, akhiri lalu buat yang baru.</p>
        <div class="row"><button class="btn primary" :disabled="form.processing">Simpan kebijakan</button><button type="button" class="btn" @click="dlg.close()">Batal</button></div>
    </form></dialog>
    <dialog ref="endDlg"><form class="stack" @submit.prevent="finish"><h2>Akhiri kebijakan {{ ending?.kind.toLowerCase() }}</h2><Field label="Hari terakhir berlaku" :error="end.errors.effective_to"><input v-model="end.effective_to" type="date" :min="ending?.from" required></Field><div class="row"><button class="btn primary" :disabled="end.processing">Akhiri kebijakan</button><button type="button" class="btn" @click="endDlg.close()">Batal</button></div></form></dialog>
</template>
