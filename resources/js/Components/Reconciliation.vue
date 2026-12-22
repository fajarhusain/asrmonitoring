<script setup>
import StatusBadge from './StatusBadge.vue';
import { date, rp } from '../format';
defineProps({ rows: Array });
</script>
<template>
    <div class="scroll"><table class="recon">
        <thead><tr><th>Pemeriksaan</th><th class="n">Seharusnya</th><th class="n">Aktual</th><th class="n">Selisih</th><th>Status</th></tr></thead>
        <tbody><tr v-for="r in rows" :key="r.item">
            <td>{{ r.label }}<div class="soft small"><span v-if="r.policy">{{ r.policy }}. </span><span v-if="r.fee">Biaya {{ rp(r.fee) }}, bersih {{ rp(r.actual - r.fee) }}. </span><span v-if="r.due_on">Batas {{ date(r.due_on) }}.</span></div></td>
            <td class="n">{{ rp(r.expected) }}</td><td class="n">{{ rp(r.actual) }}</td><td class="n" :class="{ neg: r.status === 'difference' }">{{ rp(r.difference) }}</td><td><StatusBadge :status="r.status" /></td>
        </tr></tbody>
    </table></div>
</template>
