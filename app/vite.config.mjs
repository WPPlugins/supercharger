import { defineConfig, loadEnv } from 'vite';
import react from '@vitejs/plugin-react';
import path from 'path';
import { visualizer } from 'rollup-plugin-visualizer';
import { stripPro } from './vite-plugins/strip-pro.mjs';

// https://vitejs.dev/config/
export default defineConfig(({ mode }) => {
  // Build target — "free" (default, ships on WordPress.org) or "pro".
  // The free build strips // @PRO_START ... // @PRO_END blocks and writes
  // to ./dist; the pro build keeps everything and writes to
  // ../pro/app-dist so the Pro plugin can enqueue its own bundle.
  const isPro = mode === 'pro';
  const outDir = isPro ? '../pro/app-dist' : 'dist';

  // The dev server (`npm run dev`) needs VITE_API_URL pointing at a real
  // local WP REST endpoint, otherwise every API call falls back to a
  // relative URL hitting the Vite server itself. Warn loudly so it's
  // discoverable without an .env example file shipped in the ZIP.
  if (mode === 'development' && !loadEnv(mode, __dirname, 'VITE_').VITE_API_URL) {
    // eslint-disable-next-line no-console
    console.warn(
      '\n\x1b[33m⚠  Supercharger dev server: VITE_API_URL is not set.\x1b[0m\n' +
        '   Create app/.env.development with:\n' +
        '     VITE_API_URL=<your WordPress site URL>/wp-json/supercharger/v1/\n' +
        '   Without it, REST calls will fail to reach WordPress.\n'
    );
  }

  return {
    base: './',
    plugins: [
      // Must run before React's transform so stripped imports never reach babel.
      stripPro({ enabled: !isPro }),
      // React with babel plugin to extract i18n strings into POT during build
      react({
        babel: {
          plugins: [['@wordpress/babel-plugin-makepot', { output: '../languages/supercharger-js.pot' }]],
        },
      }),
      // Bundle analyzer (only in analyze mode)
      process.env.ANALYZE &&
        visualizer({
          open: true,
          filename: `${outDir}/stats.html`,
          gzipSize: true,
          brotliSize: true,
        }),
    ].filter(Boolean),
    resolve: {
      alias: {
        '@': path.resolve(__dirname, './src'),
        '@components': path.resolve(__dirname, './src/components'),
        '@lib': path.resolve(__dirname, './src/lib'),
        '@hooks': path.resolve(__dirname, './src/hooks'),
        '@ui': path.resolve(__dirname, './src/components/ui'),
      },
    },
    css: {
      preprocessorOptions: {
        scss: {
          api: 'modern-compiler',
        },
      },
    },
    build: {
      outDir,
      // Always wipe the output directory so leftover Pro chunks never linger
      // in a Free build (or vice versa).
      emptyOutDir: true,
      // Increase the chunk size warning limit (in kB) to reduce noisy warnings in CI
      chunkSizeWarningLimit: 1000,
      // Single CSS file (no code-splitting) => assets/index.css
      cssCodeSplit: false,
      rollupOptions: {
        output: {
          // Force main entry bundle name (assumes single HTML entry)
          entryFileNames: 'assets/index.js',
          // Keep chunk names stable (no hashes). If you add dynamic imports, extra files may appear.
          chunkFileNames: 'assets/[name].js',
          // Pin CSS name; keep hashing for other asset types to avoid accidental collisions.
          assetFileNames: assetInfo => {
            if (assetInfo.name && assetInfo.name.endsWith('.css')) {
              return 'assets/index.css';
            }
            return 'assets/[name]-[hash][extname]';
          },
          // Manually group large dependencies into stable chunks so the main bundle stays smaller
          manualChunks(id) {
            if (!id || !id.includes('node_modules')) return undefined;
            // UI primitives
            if (id.includes('@radix-ui')) return 'radix';

            // Routing
            if (id.includes('react-router-dom') || id.includes('react-router')) return 'router';

            // Charts / visualization - keep in vendor to avoid circular dependency issues
            // Recharts has internal circular refs that break when split into separate chunk

            // Date libs and pickers
            if (id.includes('/react-day-picker/')) return 'daypicker';
            if (id.includes('/date-fns/')) return 'datefns';

            // State management
            if (id.includes('/@reduxjs/toolkit/') || id.includes('/react-redux/')) return 'redux';

            // UI components / UX libs
            if (id.includes('/embla-carousel')) return 'embla';
            if (id.includes('/cmdk')) return 'cmdk';
            if (id.includes('/sonner')) return 'sonner';
            if (id.includes('/react-resizable-panels')) return 'resizable';
            if (id.includes('/react-responsive')) return 'responsive';

            // Icons / design kits
            if (id.includes('/lucide-react')) return 'lucide';
            if (id.includes('/@heroicons/')) return 'heroicons';
            if (id.includes('/geist')) return 'geist';

            const MARKDOWN_VENDOR_PATTERNS = [
              '/react-markdown',
              '/remark-',
              '/rehype-',
              '/mdast-',
              '/hast-',
              '/unist-',
              '/micromark',
              '/unified',
              '/vfile',
              '/ccount',
              '/bail',
              '/is-plain-obj',
              '/property-information',
              '/space-separated-tokens',
              '/comma-separated-tokens',
              '/longest-streak',
              '/zwitch',
              '/trough',
            ];

            // Markdown rendering pipeline (react-markdown, remark, rehype, unified, etc.)
            if (MARKDOWN_VENDOR_PATTERNS.some(keyword => id.includes(keyword))) return 'markdown';

            // Forms / validation
            if (id.includes('/react-hook-form') || id.includes('/@hookform/')) return 'reacthookform';
            if (id.includes('/zod')) return 'zod';

            // Styling helpers
            if (id.includes('/tailwind-merge') || id.includes('/class-variance-authority') || id.includes('/clsx'))
              return 'styling';

            // Everything else, including React/DOM/Scheduler, stays in vendor
            return 'vendor';
          },
        },
        // Silently ignore Rollup warnings about module-level directives like "use client"
        // which appear in some packages (Radix) but are harmless for our bundling.
        onwarn(warning, warn) {
          try {
            if (
              warning &&
              (warning.code === 'MODULE_LEVEL_DIRECTIVES' ||
                /Module level directives cause errors when bundled/.test(warning.message))
            ) {
              if (/use client/.test(warning.message)) return;
            }
          } catch (e) {
            // fallback to default warn if anything goes wrong
            return warn(warning);
          }

          // fallback to default behavior
          warn(warning);
        },
      },
    },
  };
});
