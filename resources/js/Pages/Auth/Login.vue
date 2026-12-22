<script setup>
import { Head, useForm } from "@inertiajs/vue3";
import Field from "../../Components/Field.vue";
import PatitechBrand from "../../Components/PatitechBrand.vue";
import ThemeToggle from "../../Components/ThemeToggle.vue";
const form = useForm({ email: "", password: "", remember: false });
</script>
<template>
    <Head title="Masuk" />
    <div class="login">
        <form
            class="card stack login-card"
            @submit.prevent="
                form.post('/masuk', { onFinish: () => form.reset('password') })
            "
        >
            <div class="login-theme"><ThemeToggle /></div>
            <div class="login-brand">
                <img class="brand-mark" src="/patitech-academy-mark.png" alt="Logo PATITECH Academy">
                <div>
                    <p class="login-kicker">PORTAL OPERASIONAL</p>
                    <h1>ASR Agrinas</h1>
                    <p class="soft">Monitoring KDMP Kabupaten Pati</p>
                </div>
            </div>
            <div class="login-welcome">
                <h2>Selamat datang</h2>
                <p>Masuk untuk melanjutkan ke dashboard Anda.</p>
            </div>
            <Field label="Email" :error="form.errors.email"
                ><input
                    v-model="form.email"
                    type="email"
                    autocomplete="username"
                    required
                    autofocus
            /></Field>
            <Field label="Kata sandi" :error="form.errors.password"
                ><input
                    v-model="form.password"
                    type="password"
                    autocomplete="current-password"
                    required
            /></Field>
            <label class="check"
                ><input v-model="form.remember" type="checkbox" />Tetap masuk di
                perangkat ini</label
            >
            <button class="btn primary" :disabled="form.processing">
                Masuk
            </button>
            <p class="login-developer">Developed by <PatitechBrand /></p>
        </form>
    </div>
</template>
