<script setup>
import { computed, reactive, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { clean } from '../format';

const props = defineProps({ filters: Object, options: Object, url: String, extra: { type: Object, default: () => ({}) }, status: { type: Boolean, default: true } });
const f = reactive({ ...props.filters });
watch(() => props.filters, (v) => Object.assign(f, v));
const kdmps = computed(() => (props.options?.kdmps ?? []).filter((k) => !f.kecamatan_id || k.kecamatan_id === Number(f.kecamatan_id)));
function kecamatan() {
    if (f.kdmp_id && !kdmps.value.some((k) => k.id === Number(f.kdmp_id))) f.kdmp_id = null;
}
const apply = () => router.get(props.url, clean({ ...props.extra, ...f }), { preserveState: true, preserveScroll: true });
</script>
<template>
    <form class="filters" @submit.prevent="apply">
        <label>Dari tanggal<input v-model="f.from" type="date" required></label>
        <label>Sampai tanggal<input v-model="f.to" type="date" :min="f.from" required></label>
        <label v-if="options?.kecamatans">Kecamatan<select v-model="f.kecamatan_id" @change="kecamatan"><option :value="null">Semua</option><option v-for="k in options.kecamatans" :key="k.id" :value="k.id">{{ k.name }}</option></select></label>
        <label v-if="options?.kdmps">KDMP<select v-model="f.kdmp_id"><option :value="null">Semua</option><option v-for="k in kdmps" :key="k.id" :value="k.id">{{ k.name }}</option></select></label>
        <label v-if="status && options?.statuses">Status laporan<select v-model="f.status"><option :value="null">Semua</option><option v-for="(l, v) in options.statuses" :key="v" :value="v">{{ l }}</option></select></label>
        <button class="btn primary">Terapkan</button>
        <span v-if="$page.props.errors.from || $page.props.errors.to" class="err">{{ $page.props.errors.from ?? $page.props.errors.to }}</span>
    </form>
</template>
