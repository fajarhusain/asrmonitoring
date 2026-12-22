<script setup>
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import Field from '../../Components/Field.vue';
const props = defineProps({ users: Array, roles: Object, kdmps: Array, kecamatans: Array });
const q = ref('');
const dlg = ref(null);
const id = ref(null);
const form = useForm({ name: '', email: '', phone: '', role: 'manajer_kdmp', kdmp_id: null, kecamatan_ids: [], is_active: true });
const list = computed(() => props.users.filter((u) => `${u.name} ${u.email} ${u.phone ?? ''} ${u.kdmp ?? ''} ${(u.kecamatan_ids ?? []).map((id) => props.kecamatans.find((k) => k.id === id)?.name ?? '').join(' ')}`.toLowerCase().includes(q.value.toLowerCase())));
const coverage = (u) => u.kdmp || (u.kecamatan_ids ?? []).map((id) => props.kecamatans.find((k) => k.id === id)?.name).filter(Boolean).join(', ') || '-';
function edit(u) {
    form.clearErrors(); form.reset(); id.value = u?.id ?? null;
    if (u) Object.assign(form, { name: u.name, email: u.email, phone: u.phone ?? '', role: u.role, kdmp_id: u.kdmp_id, kecamatan_ids: u.kecamatan_ids ?? [], is_active: u.is_active });
    dlg.value.showModal();
}
const save = () => form.post(`/pengaturan/pengguna${id.value ? `/${id.value}` : ''}`, { onSuccess: () => dlg.value?.close() });
const reset = (u) => confirm(`Buat kata sandi sementara baru untuk ${u.name}? Sandi lama langsung tidak berlaku.`) && router.post(`/pengaturan/pengguna/${u.id}/reset-sandi`);
</script>
<template>
    <Head title="Pengguna" />
    <div class="head"><h1>Pengguna</h1><button class="btn primary" @click="edit()">Tambah pengguna</button></div>
    <div class="stack">
        <div v-if="$page.props.flash.secret" class="note warn"><b>Kata sandi sementara untuk {{ $page.props.flash.secret.email }}: <code>{{ $page.props.flash.secret.password }}</code></b><p>Hanya ditampilkan sekali. Pengguna wajib menggantinya saat pertama masuk.</p></div>
        <section class="card flush"><div style="padding: 16px 20px 6px"><label style="max-width: 340px">Cari<input v-model="q" type="search" placeholder="Nama, email, KDMP"></label></div>
            <div class="scroll"><table><thead><tr><th>Nama</th><th>Peran</th><th>KDMP / Kecamatan</th><th>WhatsApp</th><th>Status</th><th></th></tr></thead><tbody><tr v-for="u in list" :key="u.id"><td>{{ u.name }}<div class="soft small">{{ u.email }}</div></td><td>{{ roles[u.role] }}</td><td>{{ coverage(u) }}</td><td>{{ u.phone || 'Belum diisi' }}</td><td>{{ u.is_active ? 'Aktif' : 'Nonaktif' }}</td><td class="n"><div class="row" style="justify-content: flex-end"><button class="link" @click="edit(u)">Ubah</button><button class="link" @click="reset(u)">Reset sandi</button></div></td></tr></tbody></table></div>
        </section>
    </div>
    <dialog ref="dlg"><form class="stack" @submit.prevent="save">
        <h2>{{ id ? 'Ubah pengguna' : 'Tambah pengguna' }}</h2>
        <div class="grid"><Field label="Nama" :error="form.errors.name"><input v-model="form.name" required></Field><Field label="Email" :error="form.errors.email"><input v-model="form.email" type="email" required></Field><Field label="WhatsApp" hint="Gunakan nomor aktif, misalnya 081234567890." :error="form.errors.phone"><input v-model="form.phone" type="tel" inputmode="tel" placeholder="08…"></Field>
            <Field label="Peran" :error="form.errors.role"><select v-model="form.role"><option v-for="(l, r) in roles" :key="r" :value="r">{{ l }}</option></select></Field>
            <Field v-if="form.role === 'manajer_kdmp'" label="KDMP" :error="form.errors.kdmp_id"><select v-model="form.kdmp_id"><option v-for="k in kdmps" :key="k.id" :value="k.id">{{ k.name }}</option></select></Field>
            <Field v-else-if="form.role !== 'superadmin'" label="Wilayah kecamatan (pilih beberapa)" :error="form.errors.kecamatan_ids"><select v-model="form.kecamatan_ids" multiple size="7" required><option v-for="k in kecamatans" :key="k.id" :value="k.id">{{ k.name }}</option></select></Field>
            <p v-else class="note">Superadmin memiliki akses ke semua wilayah dan fitur.</p></div>
        <label class="check"><input v-model="form.is_active" type="checkbox">Aktif</label>
        <div class="row"><button class="btn primary" :disabled="form.processing">Simpan</button><button type="button" class="btn" @click="dlg.close()">Batal</button></div>
    </form></dialog>
</template>
