<script setup>
import { computed } from 'vue';
import { num } from '../format';
const model = defineModel({ type: Number });
const text = computed(() => (model.value ? num(model.value) : ''));
function input(e) {
    const digits = e.target.value.replace(/\D/g, '').slice(0, 12);
    model.value = digits ? Number(digits) : 0;
    e.target.value = model.value ? num(model.value) : '';
}
</script>
<template><div class="money"><span>Rp</span><input inputmode="numeric" autocomplete="off" placeholder="0" :value="text" @input="input"></div></template>
