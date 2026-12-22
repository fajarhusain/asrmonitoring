<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import Field from '../../Components/Field.vue';
const form = useForm({ email: '', password: '', remember: false });
</script>
<template>
    <Head title="Masuk" />
    <div class="login"><form class="card stack login-card" @submit.prevent="form.post('/masuk', { onFinish: () => form.reset('password') })">
        <div class="login-brand"><span class="brand-mark">A</span><div><p class="login-kicker">PORTAL OPERASIONAL</p><h1>ASR Agrinas</h1><p class="soft">Monitoring KDMP Kabupaten Pati</p></div></div>
        <div class="login-welcome"><h2>Selamat datang</h2><p>Masuk untuk melanjutkan ke dashboard Anda.</p></div>
        <Field label="Email" :error="form.errors.email"><input v-model="form.email" type="email" autocomplete="username" required autofocus></Field>
        <Field label="Kata sandi" :error="form.errors.password"><input v-model="form.password" type="password" autocomplete="current-password" required></Field>
        <label class="check"><input v-model="form.remember" type="checkbox">Tetap masuk di perangkat ini</label>
        <button class="btn primary" :disabled="form.processing">Masuk</button>
        <p class="login-developer">Dikembangkan oleh <a href="https://patitech.id" target="_blank" rel="noopener noreferrer">PATITECH.ID</a></p>
    </form></div>
</template>
