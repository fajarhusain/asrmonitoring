<script setup>
import { ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import Field from '../../Components/Field.vue';
defineProps({ shifts: Array });
const days = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];
const dlg = ref(null);
const id = ref(null);
const form = useForm({ name: '', start_time: '08:00', end_time: '16:00', deadline_minutes: 120, operating_days: [1, 2, 3, 4, 5, 6, 7], is_active: true });
function edit(s) {
    form.clearErrors(); form.reset(); id.value = s?.id ?? null;
    if (s) Object.assign(form, { name: s.name, start_time: s.start_time, end_time: s.end_time, deadline_minutes: s.deadline_minutes, operating_days: s.operating_days.map(Number), is_active: s.is_active });
    dlg.value.showModal();
}
const save = () => form.post(`/pengaturan/shift${id.value ? `/${id.value}` : ''}`, { onSuccess: () => dlg.value?.close() });
</script>
<template>
    <Head title="Shift" />
    <div class="head"><div><h1>Shift</h1><p class="soft">Berlaku untuk semua KDMP, kecuali KDMP yang diatur khusus.</p></div><button class="btn primary" @click="edit()">Tambah shift</button></div>
    <section class="card flush"><p v-if="!shifts.length" class="empty">Belum ada shift. Manajer belum bisa membuat laporan.</p>
        <div v-else class="scroll"><table><thead><tr><th>Nama</th><th>Jam</th><th>Hari</th><th>Batas lapor</th><th>Status</th><th></th></tr></thead><tbody><tr v-for="s in shifts" :key="s.id"><td>{{ s.name }}</td><td class="nowrap">{{ s.start_time }}–{{ s.end_time }}</td><td>{{ s.operating_days.length === 7 ? 'Setiap hari' : s.operating_days.map((d) => days[d - 1]).join(', ') }}</td><td>{{ s.deadline_minutes }} menit setelah tutup</td><td>{{ s.is_active ? 'Aktif' : 'Nonaktif' }}</td><td class="n"><button class="link" @click="edit(s)">Ubah</button></td></tr></tbody></table></div>
    </section>
    <dialog ref="dlg"><form class="stack" @submit.prevent="save">
        <h2>{{ id ? 'Ubah shift' : 'Tambah shift' }}</h2>
        <Field label="Nama" :error="form.errors.name"><input v-model="form.name" required></Field>
        <div class="grid"><Field label="Jam mulai" :error="form.errors.start_time"><input v-model="form.start_time" type="time" required></Field><Field label="Jam tutup" hint="Boleh lewat tengah malam." :error="form.errors.end_time"><input v-model="form.end_time" type="time" required></Field><Field label="Batas lapor (menit)" hint="Dihitung dari jam tutup." :error="form.errors.deadline_minutes"><input v-model.number="form.deadline_minutes" type="number" min="0" max="2880" required></Field></div>
        <div><b class="small">Hari operasional</b><div class="row"><label v-for="(d, i) in days" :key="d" class="check"><input v-model="form.operating_days" type="checkbox" :value="i + 1">{{ d }}</label></div><span class="err">{{ form.errors.operating_days }}</span></div>
        <label class="check"><input v-model="form.is_active" type="checkbox">Aktif</label>
        <div class="row"><button class="btn primary" :disabled="form.processing">Simpan</button><button type="button" class="btn" @click="dlg.close()">Batal</button></div>
    </form></dialog>
</template>
