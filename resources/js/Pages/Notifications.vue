<script setup>
import { ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import Pagination from '../Components/Pagination.vue';
import MenuIcon from '../Components/MenuIcon.vue';
import { dateTime } from '../format';
const props = defineProps({ items: Object, sort: String });
const sortBy = ref(props.sort ?? 'newest');
const entryDetails = ref([]);
watch(() => props.sort, (value) => { sortBy.value = value ?? 'newest'; });
const openAll = () => entryDetails.value.forEach((entry) => { if (entry) entry.open = true; });
const closeAll = () => entryDetails.value.forEach((entry) => { if (entry) entry.open = false; });
const changeSort = () => router.get('/notifikasi', { sort: sortBy.value }, { preserveScroll: true, replace: true });
const kindMeta = (kind) => ({
    incoming: ['Laporan masuk', 'info', 'report'],
    submitted: ['Terkirim', 'good', 'check'],
    approved: ['Disetujui', 'good', 'check'],
    rejected: ['Ditolak', 'bad', 'reject'],
    revision: ['Perlu revisi', 'warn', 'report'],
    correction: ['Koreksi', 'info', 'audit'],
    difference: ['Selisih', 'bad', 'alert'],
    documents: ['Bukti transaksi', 'warn', 'report'],
    late: ['Terlambat', 'bad', 'clock'],
    reminder: ['Pengingat', 'info', 'clock'],
    reorder: ['Repeat order', 'warn', 'order'],
}[kind] ?? ['Info', 'neutral', 'bell']);
</script>
<template>
    <Head title="Notifikasi" />
    <div class="head"><h1>Notifikasi</h1><div class="row"><label class="small">Urutkan<select v-model="sortBy" @change="changeSort"><option value="newest">Terbaru</option><option value="oldest">Terlama</option><option value="unread">Belum dibaca dulu</option></select></label><button type="button" class="btn" @click="openAll">Buka semua</button><button type="button" class="btn" @click="closeAll">Tutup semua</button><Link v-if="$page.props.auth.unread" href="/notifikasi/baca-semua" method="post" as="button" class="btn">Tandai semua dibaca</Link></div></div>
    <section class="card flush">
        <p v-if="!items.data.length" class="empty">Belum ada notifikasi.</p>
        <table v-else class="notification-list"><tbody><tr v-for="n in items.data" :key="n.id" :class="{ 'notification-unread': !n.read }">
            <td colspan="2"><details ref="entryDetails"><summary class="notification-summary"><div class="notification-row"><span class="notification-mark" :class="`tone-${kindMeta(n.kind)[1]}`"><MenuIcon :name="kindMeta(n.kind)[2]" /></span><div class="notification-copy"><div class="notification-heading"><b>{{ n.title }}</b><span class="notification-tag" :class="`tone-${kindMeta(n.kind)[1]}`">{{ kindMeta(n.kind)[0] }}</span><i v-if="!n.read" class="notification-unread-dot" aria-label="Belum dibaca"></i></div><div class="small soft">{{ dateTime(n.at) }}</div></div></div></summary>
                <div class="notification-expanded"><p>{{ n.body }}</p><Link :href="`/notifikasi/${n.id}`">Buka notifikasi</Link></div>
            </details></td>
        </tr></tbody></table>
        <Pagination :links="items.links" />
    </section>
</template>
