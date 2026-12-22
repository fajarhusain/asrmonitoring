<script setup>
import { computed, ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import Field from '../../Components/Field.vue';
import { date, num } from '../../format';
const props = defineProps({ kdmps: Array, kecamatans: Array, shifts: Array });
const today = new Date().toLocaleDateString('sv-SE');
const q = ref('');
const dlg = ref(null);
const impDlg = ref(null);
const importFile = ref(null);
const id = ref(null);
const form = useForm({ code: '', name: '', village: '', kecamatan_id: null, reporting_since: today, is_active: true, shift_ids: [] });
const imp = useForm({ file: null });
const list = computed(() => props.kdmps.filter((k) => `${k.code} ${k.name} ${k.village} ${k.kecamatan}`.toLowerCase().includes(q.value.toLowerCase())));
function edit(k) {
    form.clearErrors(); form.reset(); id.value = k?.id ?? null;
    if (k) Object.assign(form, { code: k.code, name: k.name, village: k.village ?? '', kecamatan_id: k.kecamatan_id, reporting_since: k.reporting_since, is_active: k.is_active, shift_ids: [...k.shift_ids] });
    dlg.value.showModal();
}
const save = () => form.post(`/pengaturan/kdmp${id.value ? `/${id.value}` : ''}`, { onSuccess: () => dlg.value?.close() });
</script>
<template>
    <Head title="KDMP" />
    <div class="head"><div><h1>KDMP</h1><p class="soft">{{ num(kdmps.length) }} terdaftar</p></div><div class="row"><button class="btn" @click="imp.clearErrors(); impDlg.showModal()">Impor CSV</button><button class="btn primary" @click="edit()">Tambah KDMP</button></div></div>
    <section class="card flush"><p v-if="!kdmps.length" class="empty">Belum ada KDMP. Impor daftar resmi dari CSV atau tambahkan satu per satu.</p>
        <template v-else><div style="padding: 16px 20px 6px"><label style="max-width: 340px">Cari<input v-model="q" type="search" placeholder="Nama, kode, desa, kecamatan"></label></div>
        <div class="scroll"><table><thead><tr><th>Kode</th><th>Nama</th><th>Kecamatan</th><th>Wajib lapor sejak</th><th class="n">Akun</th><th>Status</th><th></th></tr></thead><tbody><tr v-for="k in list" :key="k.id"><td>{{ k.code }}</td><td>{{ k.name }}<div class="soft small">{{ k.village }}</div></td><td>{{ k.kecamatan }}</td><td class="nowrap">{{ date(k.reporting_since) }}</td><td class="n">{{ k.users_count }}</td><td>{{ k.is_active ? 'Aktif' : 'Nonaktif' }}</td><td class="n"><button class="link" @click="edit(k)">Ubah</button></td></tr></tbody></table></div></template>
    </section>
    <dialog ref="dlg"><form class="stack" @submit.prevent="save">
        <h2>{{ id ? 'Ubah KDMP' : 'Tambah KDMP' }}</h2>
        <div class="grid"><Field label="Kode" :error="form.errors.code"><input v-model="form.code" maxlength="30" required></Field><Field label="Nama KDMP" :error="form.errors.name"><input v-model="form.name" maxlength="150" required></Field><Field label="Desa/Kelurahan" hint="Isi desa tempat KDMP berada." :error="form.errors.village"><input v-model="form.village" maxlength="100" required></Field>
            <Field label="Kecamatan (pilih yang terdaftar)" :error="form.errors.kecamatan_id"><select v-model="form.kecamatan_id" required><option :value="null" disabled>Pilih kecamatan</option><option v-for="k in kecamatans" :key="k.id" :value="k.id">{{ k.name }}</option></select></Field><Field label="Wajib lapor sejak" :error="form.errors.reporting_since"><input v-model="form.reporting_since" type="date" required></Field></div>
        <div v-if="shifts.length"><b class="small">Shift khusus</b><p class="soft small">Kosongkan bila KDMP memakai semua shift aktif.</p><div class="row"><label v-for="s in shifts" :key="s.id" class="check"><input v-model="form.shift_ids" type="checkbox" :value="s.id">{{ s.name }}</label></div></div>
        <label class="check"><input v-model="form.is_active" type="checkbox">Aktif</label>
        <div class="row"><button class="btn primary" :disabled="form.processing">Simpan</button><button type="button" class="btn" @click="dlg.close()">Batal</button></div>
    </form></dialog>
    <dialog ref="impDlg"><form class="stack" @submit.prevent="imp.post('/pengaturan/kdmp/impor', { onSuccess: () => impDlg?.close() })">
        <h2>Impor KDMP dari CSV</h2><p>Judul kolom: <code>kode,nama,desa,kecamatan,mulai_lapor</code>. Tanggal ditulis YYYY-MM-DD. Bila satu baris salah, tidak ada yang diimpor.</p>
        <Field label="Berkas CSV" :error="imp.errors.file"><div class="row"><button type="button" class="btn" @click="importFile?.click()">Pilih berkas CSV</button><span class="small soft">{{ imp.file?.name || 'Belum ada berkas dipilih' }}</span></div><input ref="importFile" class="file-input-hidden" type="file" accept=".csv,.txt" required @change="imp.file = $event.target.files[0]"></Field>
        <div class="row"><button class="btn primary" :disabled="imp.processing">Impor</button><button type="button" class="btn" @click="impDlg.close()">Batal</button></div>
    </form></dialog>
</template>
