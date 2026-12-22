<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from "vue";
import { Link, usePage } from "@inertiajs/vue3";
import MenuIcon from "./MenuIcon.vue";
import PatitechBrand from "./PatitechBrand.vue";
import ThemeToggle from "./ThemeToggle.vue";
import LiveClock from "./LiveClock.vue";

const page = usePage();
const year = new Date().getFullYear();
const user = computed(() => page.props.auth);
const open = ref(false);
const sidebarCollapsed = ref(localStorage.getItem('asr-sidebar-collapsed') === 'true');
const unreadCount = ref(user.value?.unread ?? 0);
const toast = ref(null);
let pollTimer;
let toastTimer;
let knownNotificationIds = null;
let polling = false;
watch(
    () => page.url,
    () => (open.value = false),
);
watch(
    () => user.value?.unread,
    (count) => {
        if (knownNotificationIds === null) unreadCount.value = count ?? 0;
    },
);

async function pollNotifications() {
    if (polling) return;
    polling = true;
    try {
        const response = await fetch("/notifikasi/terbaru", {
            credentials: "same-origin",
            headers: { Accept: "application/json" },
        });
        if (!response.ok) return;
        const data = await response.json();
        unreadCount.value = data.unread;
        const items = data.items ?? [];
        if (knownNotificationIds === null) {
            knownNotificationIds = new Set(items.map((item) => item.id));
        } else {
            const fresh = items.filter(
                (item) => !knownNotificationIds.has(item.id),
            );
            items.forEach((item) => knownNotificationIds.add(item.id));
            if (fresh.length) {
                toast.value = fresh[0];
                clearTimeout(toastTimer);
                toastTimer = window.setTimeout(
                    () => (toast.value = null),
                    9000,
                );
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
        ? [
              ["/dashboard", "Dashboard", "dashboard"],
              ["/laporan", "Laporan masuk", "report"],
              ["/pesanan-ulang", "Repeat order", "order"],
              ["/rekap", "Rekap dan unduhan", "chart"],
          ]
        : [
              ["/beranda", "Beranda", "dashboard"],
              ["/laporan", "Riwayat laporan", "report"],
              ["/pesanan-ulang", "Repeat order", "order"],
              ["/rekap", "Rekap dan unduhan", "chart"],
          ];
    return [...main, ["/notifikasi", "Notifikasi", "bell", unreadCount.value]];
});
const admin = [
    ["/pengaturan/kebijakan", "Kebijakan setoran", "policy"],
    ["/pengaturan/shift", "Shift", "clock"],
    ["/pengaturan/kecamatan", "Kecamatan", "location"],
    ["/pengaturan/kdmp", "KDMP", "store"],
    ["/pengaturan/pengguna", "Pengguna", "users"],
    ["/pengaturan/audit", "Jejak audit", "audit"],
];
const territoryAdmin = [
    ["/pengaturan/kdmp", "KDMP", "store"],
    ["/pengaturan/pengguna", "Pengguna KDMP", "users"],
];
const active = (href) => page.url.split("?")[0].startsWith(href);
function toggleSidebar() {
    sidebarCollapsed.value = !sidebarCollapsed.value;
    localStorage.setItem('asr-sidebar-collapsed', String(sidebarCollapsed.value));
}
</script>

<template>
    <div class="shell" :class="{ 'sidebar-collapsed': sidebarCollapsed }">
        <div class="top">
            <span>ASR Agrinas</span>
            <LiveClock compact />
            <button type="button" :aria-expanded="open" @click="open = !open">
                {{ open ? "Tutup" : "Menu" }}
            </button>
        </div>
        <nav class="side" :class="{ open }" aria-label="Menu utama">
            <div class="side-brand-row">
                <div class="brand"><img class="brand-mark" src="/patitech-academy-mark.png" alt="Logo PATITECH Academy"><span class="brand-copy">ASR Agrinas<small>Monitoring KDMP Kabupaten Pati</small></span></div>
            </div>
            <Link
                v-for="[href, label, icon, n] in nav"
                :key="href"
                :href="href"
                :class="{ on: active(href) }"
                :aria-current="active(href) ? 'page' : null"
                ><span class="nav-label"
                    ><MenuIcon :name="icon" /><span class="nav-text">{{ label }}</span></span
                ><span v-if="n" class="count">{{ n }}</span></Link
            >
            <template v-if="['asr_admin', 'superadmin'].includes(user?.role)">
                <div class="group">Pengaturan</div>
                <Link
                    v-for="[href, label, icon] in admin"
                    :key="href"
                    :href="href"
                    :class="{ on: active(href) }"
                    ><span class="nav-label"
                        ><MenuIcon :name="icon" /><span class="nav-text">{{ label }}</span></span
                    ></Link
                >
            </template>
            <template v-else-if="user?.role === 'asr_wilayah'">
                <div class="group">Wilayah</div>
                <Link
                    v-for="[href, label, icon] in territoryAdmin"
                    :key="href"
                    :href="href"
                    :class="{ on: active(href) }"
                    ><span class="nav-label"
                        ><MenuIcon :name="icon" /><span class="nav-text">{{ label }}</span></span
                    ></Link
                >
            </template>
            <button type="button" class="sidebar-toggle" :aria-label="sidebarCollapsed ? 'Lebarkan sidebar' : 'Ciutkan sidebar'" :title="sidebarCollapsed ? 'Lebarkan sidebar' : 'Ciutkan sidebar'" @click="toggleSidebar"><MenuIcon name="sidebar" /></button>
            <div v-if="user" class="me">
                <b>{{ user.name }}</b>
                <template v-if="user.role === 'manajer_kdmp'">
                    <span>{{ user.kdmp ?? 'KDMP belum ditentukan' }}</span>
                    <span class="me-asr">ASR: {{ user.asrName ?? 'Belum ditugaskan' }}</span>
                </template>
                <span v-else>{{ user.kdmp ?? user.roleLabel }}</span>
                <div class="links">
                    <ThemeToggle />
                    <Link class="profile-action" href="/kata-sandi" aria-label="Ganti sandi" title="Ganti sandi"><MenuIcon name="password" /></Link
                    ><Link class="profile-action" href="/keluar" method="post" as="button" aria-label="Keluar" title="Keluar"
                        ><MenuIcon name="logout" /></Link
                    >
                </div>
            </div>
        </nav>
        <main>
            <div class="workspace-topline"><LiveClock /></div>
            <div
                v-if="page.props.flash?.success"
                class="note good"
                role="status"
                style="margin-bottom: 16px"
            >
                {{ page.props.flash.success }}
            </div>
            <div
                v-if="page.props.errors?.report"
                class="note bad"
                role="alert"
                style="margin-bottom: 16px"
            >
                {{ page.props.errors.report }}
            </div>
            <slot />
            <footer class="app-footer">
                <span>© {{ year }} ASR Agrinas · Monitoring KDMP Kabupaten Pati</span>
                <span class="developer-credit">Developed by <PatitechBrand /></span>
            </footer>
        </main>
        <aside
            v-if="toast"
            class="notification-toast"
            role="status"
            aria-live="polite"
        >
            <div>
                <b>{{ toast.title }}</b>
                <p>{{ toast.body }}</p>
                <a :href="`/notifikasi/${toast.id}`">Lihat notifikasi</a>
            </div>
            <button
                type="button"
                class="link"
                aria-label="Tutup notifikasi"
                @click="toast = null"
            >
                ×
            </button>
        </aside>
    </div>
</template>
