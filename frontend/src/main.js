import { createApp, h } from 'vue';
import { createInertiaApp, Link } from '@inertiajs/vue3';
import RootLayout from './App.vue';
import './style.css';
import './services/realtime';
import { initEcho } from './services/echo';

const pages = import.meta.glob('./views/**/*.vue');
const CHUNK_RELOAD_KEY = 'alpharo_chunk_reload_at';

function shouldReloadForStaleChunk() {
  try {
    const last = Number(sessionStorage.getItem(CHUNK_RELOAD_KEY) || 0);
    if (Date.now() - last > 10000) {
      sessionStorage.setItem(CHUNK_RELOAD_KEY, String(Date.now()));
      return true;
    }
  } catch {}
  return false;
}

if (typeof window !== 'undefined') {
  window.addEventListener('vite:preloadError', (event) => {
    event.preventDefault();
    if (shouldReloadForStaleChunk()) {
      window.location.reload();
    }
  });
}

async function resolvePageWithRetry(load) {
  let lastError;
  for (let attempt = 0; attempt < 3; attempt++) {
    try {
      return await load();
    } catch (err) {
      lastError = err;
      await new Promise((resolve) => setTimeout(resolve, 180 * (attempt + 1)));
    }
  }
  if (typeof window !== 'undefined' && shouldReloadForStaleChunk()) {
    window.location.reload();
    return new Promise(() => {});
  }
  throw lastError;
}

createInertiaApp({
  title: title => `${title || 'Sistem Informasi Terintegrasi'} — CV Alpharo Artha Jaya`,
  resolve: async name => {
    const load = pages[`./views/${name}.vue`];
    if (!load) throw new Error(`Halaman tidak ditemukan: ${name}`);
    const page = await resolvePageWithRetry(load);
    page.default.layout = RootLayout;
    return page;
  },
  setup({ el, App, props, plugin }) {
    createApp({ render: () => h(App, props) })
      .use(plugin)
      .component('Link', Link)
      .mount(el);
  },
  progress: { color: '#2563eb' },
});

initEcho();
