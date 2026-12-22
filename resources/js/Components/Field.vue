<script setup>
defineProps({ label: String, error: String, hint: String });
</script>
<template>
    <label :class="{ invalid: error }">{{ label }}<slot /><span v-if="hint" class="hint">{{ hint }}</span><span v-if="error" class="err" role="alert">{{ error }}</span></label>
</template>
