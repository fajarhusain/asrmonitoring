<script setup>
import { ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import Field from '../../Components/Field.vue';

defineProps({ kecamatans: Array });
const dialog = ref(null);
const form = useForm({ name: '' });
const save = () => form.post('/pengaturan/kecamatan', { onSuccess: () => { dialog.value?.close(); form.reset(); } });
</script>
<template>
    <Head title="Kecamatan" />
    <div class="head"><div><h1>Kecamatan</h1><p class="soft">Daftar kecamatan yang bisa ditugaskan ke ASR dan dipakai saat membuat KDMP.</p></div><button class="btn primary" @click="form.clearErrors(); dialog.showModal()">Tambah kecamatan</button></div>
    <section class="card flush">
        <p v-if="!kecamatans.length" class="empty">Belum ada kecamatan.</p>
        <div v-else class="scroll"><table><thead><tr><th>Nama kecamatan</th><th class="n">KDMP</th></tr></thead><tbody>
            <tr v-for="k in kecamatans" :key="k.id"><td>{{ k.name }}</td><td class="n">{{ k.kdmps_count }}</td></tr>
        </tbody></table></div>
    </section>
    <dialog ref="dialog"><form class="stack" @submit.prevent="save">
        <h2>Tambah kecamatan</h2>
        <p class="soft small">Setelah disimpan, Admin dapat menugaskannya ke akun ASR. ASR dapat memilihnya saat menambahkan KDMP/desa.</p>
        <Field label="Nama kecamatan" :error="form.errors.name"><input v-model="form.name" maxlength="100" required autofocus></Field>
        <div class="row"><button class="btn primary" :disabled="form.processing">Simpan</button><button type="button" class="btn" @click="dialog.close()">Batal</button></div>
    </form></dialog>
</template>
