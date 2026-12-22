<script setup>
import { Link } from '@inertiajs/vue3';
defineProps({ links: Array });
const label = (l) => l.replace(/&laquo;.*|.*Previous.*|pagination\.previous/, 'Sebelumnya').replace(/.*&raquo;|.*Next.*|pagination\.next/, 'Berikutnya');
</script>
<template>
    <nav v-if="links.length > 3" class="pages" aria-label="Halaman">
        <template v-for="(l, i) in links" :key="i"><Link v-if="l.url" :href="l.url" :class="{ on: l.active }" preserve-scroll>{{ label(l.label) }}</Link><span v-else class="off">{{ label(l.label) }}</span></template>
    </nav>
</template>
