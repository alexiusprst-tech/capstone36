import { defineConfig } from 'vite';
import vue from '@vitejs/plugin-vue';
import tailwindcss from '@tailwindcss/vite';
import path from 'path';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
  plugins: [laravel({
    input: ['src/main.js'],
    publicDirectory: '../backend/public',
    hotFile: '../backend/public/hot',
    refresh: ['../backend/resources/views/**', '../backend/routes/**'],
  }), vue({ template: { transformAssetUrls: { base: null, includeAbsolute: false } } }), tailwindcss()],
  publicDir: false,
  resolve: {
    alias: {
      '@': path.resolve(__dirname, './src'),
    },
  },
  build: {
    outDir: path.resolve(__dirname, '../backend/public/build'),
    emptyOutDir: true,
    modulePreload: false,
    rollupOptions: {
      output: {
        manualChunks(id) {
          const norm = id.replace(/\\/g, '/');
          if (norm.includes('/node_modules/read-excel-file/') || norm.includes('/node_modules/write-excel-file/')) {
            return 'excel';
          }
          if (norm.includes('/node_modules/')) {
            return 'vendor';
          }
          if (
            norm.includes('/src/stores/') ||
            norm.includes('/src/services/') ||
            norm.includes('/src/utils/') ||
            norm.includes('/src/composables/') ||
            norm.includes('/src/navigation/') ||
            norm.includes('/src/data/') ||
            norm.includes('/src/components/') ||
            norm.includes('plugin-vue:export-helper')
          ) {
            return 'app-core';
          }
          const roleMatch = norm.match(/\/src\/views\/(administration|marketing|finance|warehouse|director|client|supplier|auth|common)\//);
          if (roleMatch) {
            return `views-${roleMatch[1]}`;
          }
        },
      },
    },
  },
  server: {
    port: 5173,
    host: true,
  },
});
