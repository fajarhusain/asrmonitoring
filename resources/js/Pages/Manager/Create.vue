<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import Field from '../../Components/Field.vue';
const props = defineProps({ shifts: Array, date: String, shift_id: Number });
const form = useForm({ operational_date: props.date, shift_id: props.shift_id ?? props.shifts[0]?.id ?? null });
</script>
<template>
    <Head title="Laporan baru" />
    <div class="head"><div><h1>Laporan close shift baru</h1><p class="soft">{{ $page.props.auth.kdmp }}</p></div></div>
    <p v-if="!shifts.length" class="note warn">Belum ada shift aktif. Minta admin ASR mengaturnya dulu.</p>
    <form v-else class="card stack" style="max-width: 440px" @submit.prevent="form.post('/laporan')">
        <Field label="Tanggal operasional" :error="form.errors.operational_date"><input v-model="form.operational_date" type="date" :max="new Date().toLocaleDateString('sv-SE')" required></Field>
        <Field label="Shift" :error="form.errors.shift_id"><select v-model="form.shift_id"><option v-for="s in shifts" :key="s.id" :value="s.id">{{ s.name }} ({{ s.hours }})</option></select></Field>
        <button class="btn primary" :disabled="form.processing">Buka laporan</button>
    </form>
</template>
