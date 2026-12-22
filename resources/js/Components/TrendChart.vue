<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { compact, num, rp } from '../format';

const props = defineProps({ trend: Object });
const mode = ref('daily');
const table = ref(false);
const modes = { daily: 'Harian', weekly: 'Mingguan', monthly: 'Bulanan' };
const rows = computed(() => props.trend[mode.value]);
const box = ref(null);
const width = ref(700);
const hover = ref(null);
let ro;
onMounted(() => { ro = new ResizeObserver(([e]) => (width.value = Math.max(280, e.contentRect.width))); ro.observe(box.value); });
onBeforeUnmount(() => ro?.disconnect());

const H = 240, T = 12, B = 26, L = 58;
const top = computed(() => {
    const max = Math.max(...rows.value.map((r) => r.total), 0);
    if (!max) return 1;
    const mag = 10 ** Math.floor(Math.log10(max));
    return [1, 2, 4, 5, 8, 10].map((m) => m * mag).find((v) => v >= max);
});
const step = computed(() => (width.value - L) / rows.value.length);
const y = (v) => T + (H - T - B) * (1 - v / top.value);
const ticks = computed(() => (top.value === 1 ? [0] : [0, 1, 2, 3, 4].map((i) => (top.value * i) / 4)));
const barWidth = computed(() => Math.min(24, step.value - 2));
const bar = (r, i) => {
    const w = barWidth.value, x = L + step.value * i + (step.value - w) / 2, t = y(r.total), b = y(0), c = Math.min(4, w / 2, b - t);
    return `M${x},${b}V${t + c}Q${x},${t} ${x + c},${t}H${x + w - c}Q${x + w},${t} ${x + w},${t + c}V${b}Z`;
};
const every = computed(() => Math.ceil(rows.value.length / Math.max(2, Math.floor(width.value / 90))));
const short = (r) => {
    const [yy, m, d] = r.from.split('-').map(Number);
    return new Date(yy, m - 1, d).toLocaleDateString('id-ID', mode.value === 'monthly' ? { month: 'short', year: '2-digit' } : { day: 'numeric', month: 'short' });
};
const tip = computed(() => {
    if (hover.value === null || !rows.value[hover.value]) return null;
    const x = L + step.value * (hover.value + 0.5);
    return { r: rows.value[hover.value], style: x > width.value / 2 ? { right: `${width.value - x + 14}px` } : { left: `${x + 14}px` } };
});
function key(e) {
    const d = { ArrowRight: 1, ArrowLeft: -1 }[e.key];
    if (!d) return;
    e.preventDefault();
    hover.value = Math.min(rows.value.length - 1, Math.max(0, (hover.value ?? (d > 0 ? -1 : rows.value.length)) + d));
}
</script>

<template>
    <section class="card">
        <header>
            <h2>Tren omzet bruto</h2>
            <div class="row">
                <button type="button" class="link small" @click="table = !table">{{ table ? 'Lihat grafik' : 'Lihat tabel' }}</button>
                <div class="seg" role="group" aria-label="Periode tren"><button v-for="(l, m) in modes" :key="m" type="button" :aria-pressed="mode === m" @click="mode = m; hover = null">{{ l }}</button></div>
            </div>
        </header>
        <div v-show="!table" ref="box" class="chart" tabindex="0" role="img" :aria-label="`Grafik batang omzet ${modes[mode].toLowerCase()}. Gunakan panah kiri dan kanan untuk membaca nilai.`" @keydown="key" @blur="hover = null" @mouseleave="hover = null">
            <svg :height="H" :viewBox="`0 0 ${width} ${H}`" aria-hidden="true">
                <g v-for="t in ticks" :key="t"><line :x1="L" :x2="width" :y1="y(t)" :y2="y(t)" :stroke="t ? '#e7e7e7' : '#c2c2c2'" /><text :x="L - 8" :y="y(t) + 4" text-anchor="end">{{ compact(t) }}</text></g>
                <g v-for="(r, i) in rows" :key="r.from">
                    <path v-if="r.total" :d="bar(r, i)" fill="var(--s1)" :opacity="hover === null || hover === i ? 1 : .45" />
                    <text v-if="i % every === 0" :x="L + step * (i + .5)" :y="H - 6" text-anchor="middle">{{ short(r) }}</text>
                    <rect :x="L + step * i" :y="0" :width="step" :height="H - B" fill="transparent" @mouseenter="hover = i" @click="hover = i" />
                </g>
            </svg>
            <div v-if="tip" class="tip" :style="tip.style"><b>{{ tip.r.label }}</b><b>{{ rp(tip.r.total) }}</b><div><span>Tunai</span>{{ rp(tip.r.cash) }}</div><div><span>QRIS</span>{{ rp(tip.r.qris) }}</div><div><span>EDC</span>{{ rp(tip.r.edc) }}</div><div><span>Lainnya</span>{{ rp(tip.r.other) }}</div><div><span>Laporan</span>{{ num(tip.r.reports) }}</div></div>
        </div>
        <div v-if="table" class="scroll" style="max-height: 300px"><table><thead><tr><th>Periode</th><th class="n">Laporan</th><th class="n">Tunai</th><th class="n">QRIS</th><th class="n">EDC</th><th class="n">Lainnya</th><th class="n">Omzet bruto</th></tr></thead><tbody><tr v-for="r in rows" :key="r.from"><td class="nowrap">{{ r.label }}</td><td class="n">{{ num(r.reports) }}</td><td class="n">{{ num(r.cash) }}</td><td class="n">{{ num(r.qris) }}</td><td class="n">{{ num(r.edc) }}</td><td class="n">{{ num(r.other) }}</td><td class="n">{{ num(r.total) }}</td></tr></tbody></table></div>
    </section>
</template>
