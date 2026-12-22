<script setup>
import { computed } from 'vue';
import { STATUS } from '../format';
const props = defineProps({ status: String });
const s = computed(() => STATUS[props.status] ?? [props.status, 'neutral']);
</script>
<template><span class="badge" :class="s[1]">{{ s[0] }}</span></template>
