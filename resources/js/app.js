import '@fontsource-variable/public-sans';
import '../css/app.css';
import { createApp, h } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3';
import Layout from './Components/Layout.vue';

createInertiaApp({
    title: (title) => (title ? `${title} | ASR Agrinas KDMP` : 'ASR Agrinas KDMP'),
    resolve: (name) => {
        const page = import.meta.glob('./Pages/**/*.vue', { eager: true })[`./Pages/${name}.vue`];
        page.default.layout ??= name === 'Auth/Login' ? undefined : Layout;
        return page;
    },
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) }).use(plugin).mount(el);
    },
    progress: { color: '#1f5f3f' },
});
