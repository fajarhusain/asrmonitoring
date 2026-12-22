<script setup>
import { onMounted, ref } from 'vue';
import MenuIcon from './MenuIcon.vue';

const dark = ref(false);
function setTheme(value) {
    dark.value = value;
    document.documentElement.dataset.theme = value ? 'dark' : 'light';
    localStorage.setItem('asr-theme', value ? 'dark' : 'light');
}
onMounted(() => setTheme(localStorage.getItem('asr-theme') === 'dark'));
</script>

<template>
    <button type="button" class="theme-toggle" :aria-label="dark ? 'Aktifkan tema terang' : 'Aktifkan tema gelap'" :title="dark ? 'Tema terang' : 'Tema gelap'" @click="setTheme(!dark)"><MenuIcon :name="dark ? 'sun' : 'moon'" /></button>
</template>
