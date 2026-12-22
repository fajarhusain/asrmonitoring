<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import MenuIcon from './MenuIcon.vue';

const page = usePage();
const year = new Date().getFullYear();
const user = computed(() => page.props.auth);
const open = ref(false);
const unreadCount = ref(user.value?.unread ?? 0);
const toast = ref(null);
let pollTimer;
let toastTimer;
let knownNotificationIds = null;
let polling = false;
watch(() => page.url, () => (open.value = false));
watch(() => user.value?.unread, (count) => { if (knownNotificationIds === null) unreadCount.value = count ?? 0; });

async function pollNotifications() {
    if (polling) return;
    polling = true;
    try {
        const response = await fetch('/notifikasi/terbaru', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
        if (!response.ok) return;
        const data = await response.json();
        unreadCount.value = data.unread;
        const items = data.items ?? [];
        if (knownNotificationIds === null) {
            knownNotificationIds = new Set(items.map((item) => item.id));
        } else {
            const fresh = items.filter((item) => !knownNotificationIds.has(item.id));
            items.forEach((item) => knownNotificationIds.add(item.id));
            if (fresh.length) {
                toast.value = fresh[0];
                clearTimeout(toastTimer);
                toastTimer = window.setTimeout(() => (toast.value = null), 9000);
            }
        }
    } catch {
        // Keep the current badge and retry on the next interval.
    } finally {
        polling = false;
    }
}

onMounted(() => {
    pollNotifications();
    pollTimer = window.setInterval(pollNotifications, 15000);
});
onBeforeUnmount(() => {
    clearInterval(pollTimer);
    clearTimeout(toastTimer);
});

const nav = computed(() => {
    const u = user.value;
    if (!u) return [];
    const main = u.isAsr
        ? [['/dashboard', 'Dashboard', 'dashboard'], ['/laporan', 'Laporan masuk', 'report'], ['/pesanan-ulang', 'Repeat order', 'order'], ['/rekap', 'Rekap dan unduhan', 'chart']]
        : [['/beranda', 'Beranda', 'dashboard'], ['/laporan', 'Riwayat laporan', 'report'], ['/pesanan-ulang', 'Repeat order', 'order'], ['/rekap', 'Rekap dan unduhan', 'chart']];
    return [...main, ['/notifikasi', 'Notifikasi', 'bell', unreadCount.value]];
});
const admin = [['/pengaturan/kebijakan', 'Kebijakan setoran', 'policy'], ['/pengaturan/shift', 'Shift', 'clock'], ['/pengaturan/kecamatan', 'Kecamatan', 'location'], ['/pengaturan/kdmp', 'KDMP', 'store'], ['/pengaturan/pengguna', 'Pengguna', 'users'], ['/pengaturan/audit', 'Jejak audit', 'audit']];
const territoryAdmin = [['/pengaturan/kdmp', 'KDMP', 'store'], ['/pengaturan/pengguna', 'Pengguna KDMP', 'users']];
const active = (href) => page.url.split('?')[0].startsWith(href);
</script>

<template>
    <div class="shell">
        <div class="top"><span>ASR Agrinas</span><button type="button" :aria-expanded="open" @click="open = !open">{{ open ? 'Tutup' : 'Menu' }}</button></div>
        <nav class="side" :class="{ open }" aria-label="Menu utama">
            <div class="brand"><span class="brand-mark">A</span><span>ASR Agrinas<small>Monitoring KDMP Kabupaten Pati</small></span></div>
            <Link v-for="[href, label, icon, n] in nav" :key="href" :href="href" :class="{ on: active(href) }" :aria-current="active(href) ? 'page' : null"><span class="nav-label"><MenuIcon :name="icon" />{{ label }}</span><span v-if="n" class="count">{{ n }}</span></Link>
            <template v-if="user?.role === 'asr_admin'">
                <div class="group">Pengaturan</div>
                <Link v-for="[href, label, icon] in admin" :key="href" :href="href" :class="{ on: active(href) }"><span class="nav-label"><MenuIcon :name="icon" />{{ label }}</span></Link>
            </template>
            <template v-else-if="user?.role === 'asr_wilayah'">
                <div class="group">Wilayah</div>
                <Link v-for="[href, label, icon] in territoryAdmin" :key="href" :href="href" :class="{ on: active(href) }"><span class="nav-label"><MenuIcon :name="icon" />{{ label }}</span></Link>
            </template>
            <div v-if="user" class="me">
                <b>{{ user.name }}</b>{{ user.kdmp ?? user.roleLabel }}
                <div class="links"><Link href="/kata-sandi">Ganti sandi</Link><Link href="/keluar" method="post" as="button">Keluar</Link></div>
            </div>
        </nav>
        <main>
            <div v-if="page.props.flash?.success" class="note good" role="status" style="margin-bottom: 16px">{{ page.props.flash.success }}</div>
            <div v-if="page.props.errors?.report" class="note bad" role="alert" style="margin-bottom: 16px">{{ page.props.errors.report }}</div>
            <slot />
            <footer class="app-footer"><span>© {{ year }} ASR Agrinas · Monitoring KDMP Kabupaten Pati</span><span>Dikembangkan oleh <a href="https://patitech.id" target="_blank" rel="noopener noreferrer">PATITECH.ID</a></span></footer>
        </main>
        <aside v-if="toast" class="notification-toast" role="status" aria-live="polite">
            <div><b>{{ toast.title }}</b><p>{{ toast.body }}</p><a :href="`/notifikasi/${toast.id}`">Lihat notifikasi</a></div>
            <button type="button" class="link" aria-label="Tutup notifikasi" @click="toast = null">×</button>
        </aside>
    </div>
</template>
