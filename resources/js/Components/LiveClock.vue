<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import MenuIcon from './MenuIcon.vue';

defineProps({ compact: { type: Boolean, default: false } });
const now = ref(new Date());
let timer;
const dateText = computed(() => new Intl.DateTimeFormat('id-ID', {
    timeZone: 'Asia/Jakarta', weekday: 'short', day: 'numeric', month: 'short', year: 'numeric',
}).format(now.value));
const timeText = computed(() => new Intl.DateTimeFormat('id-ID', {
    timeZone: 'Asia/Jakarta', hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false,
}).format(now.value));
onMounted(() => { timer = window.setInterval(() => { now.value = new Date(); }, 1000); });
onBeforeUnmount(() => window.clearInterval(timer));
</script>

<template>
    <div class="live-clock" :class="{ compact }" aria-label="Waktu saat ini zona WIB">
        <MenuIcon name="clock" />
        <span v-if="!compact">{{ dateText }}</span>
        <b>{{ timeText }} WIB</b>
    </div>
</template>
