import { defineConfig } from 'vite';
import path from 'path';
import { fileURLToPath } from 'url';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);

// The site-wide bundles are loaded as classic scripts that share one global scope with each
// other and with dist/main.js. Wrap them in an IIFE so minified top-level names (e, t, ...)
// cannot clash ("Identifier 't' has already been declared" stops the whole script).
const IIFE_ENTRIES = ['menu', 'post-lightbox', 'admin-focal'];
const wrapIife = {
  name: 'kdc-wrap-iife',
  generateBundle(_options, bundle) {
    Object.values(bundle).forEach((chunk) => {
      if (chunk.type === 'chunk' && chunk.isEntry && IIFE_ENTRIES.includes(chunk.name)) {
        if (chunk.imports.length) {
          this.error(`Entry "${chunk.name}" imports shared chunks; it cannot be wrapped in an IIFE.`);
        }
        chunk.code = `(()=>{${chunk.code}\n})();\n`;
      }
    });
  }
};

export default defineConfig({
  plugins: [wrapIife],
  build: {
    outDir: 'dist',
    emptyOutDir: true,
    assetsInlineLimit: 0, // Отключаем inline для всех assets - копируем файлы
    rollupOptions: {
      input: {
        main: path.resolve(__dirname, 'src/js/main.js'),
        // Cookie consent: separate small bundle, loaded on every public page
        consent: path.resolve(__dirname, 'src/js/consent.js'),
        // Global scrollbar: CSS only, enqueued on every public page (JS output is not loaded)
        scrollbar: path.resolve(__dirname, 'src/js/scrollbar.js'),
        // Site-wide UI (every public page): mega menu links and photos, #hash scroll fix,
        // Dancepad line re-split. Wrapped in an IIFE by kdc-wrap-iife above.
        menu: path.resolve(__dirname, 'src/js/menu.js'),
        // Blog post photo lightbox (single posts only). Wrapped in an IIFE by kdc-wrap-iife above.
        'post-lightbox': path.resolve(__dirname, 'src/js/post-lightbox.js'),
        // Crop point control in the admin (media library, media modal, ACF gallery side panel).
        // Wrapped in an IIFE by kdc-wrap-iife above.
        'admin-focal': path.resolve(__dirname, 'src/js/admin-focal.js')
      },
      output: {
        entryFileNames: '[name].js',
        chunkFileNames: '[name].js',
        assetFileNames: (assetInfo) => {
          // Для изображений создаем папку assets/
          if (assetInfo.name.match(/\.(png|jpe?g|svg|gif|webp)$/i)) {
            return 'assets/[name].[ext]';
          }
          // Для CSS оставляем в корне dist/
          return '[name].[ext]';
        }
      }
    },
    minify: 'terser',
    sourcemap: true
  }
});
