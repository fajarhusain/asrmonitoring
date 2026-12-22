<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import Field from '../../Components/Field.vue';
defineProps({ forced: Boolean });
const form = useForm({ current_password: '', password: '', password_confirmation: '' });
</script>
<template>
    <Head title="Ganti kata sandi" />
    <div class="head"><h1>Ganti kata sandi</h1></div>
    <form class="card stack" style="max-width: 440px" @submit.prevent="form.put('/kata-sandi', { onError: () => form.reset() })">
        <p v-if="forced" class="note">Ganti kata sandi sementara sebelum memakai aplikasi.</p>
        <Field label="Kata sandi sekarang" :error="form.errors.current_password"><input v-model="form.current_password" type="password" autocomplete="current-password" required></Field>
        <Field label="Kata sandi baru" :error="form.errors.password" hint="Minimal 10 karakter, memuat huruf dan angka."><input v-model="form.password" type="password" autocomplete="new-password" required></Field>
        <Field label="Ulangi kata sandi baru"><input v-model="form.password_confirmation" type="password" autocomplete="new-password" required></Field>
        <button class="btn primary" :disabled="form.processing">Simpan kata sandi</button>
    </form>
</template>
