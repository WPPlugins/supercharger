/**
 * Vite plugin: removes Pro-only blocks from source files when building the
 * Free version of the admin app.
 *
 * Two marker forms are supported, depending on where the block lives:
 *
 *   // @PRO_START
 *   import { ProThing } from './pro-thing';
 *   // @PRO_END
 *
 *   {/* @PRO_START *\/}
 *   <Route path="/pro-license" element={<ProLicense />} />
 *   {/* @PRO_END *\/}
 *
 * Markers must come in matching pairs and may not nest. The plugin runs
 * with `enforce: 'pre'` so the transformed source is what babel/TS see.
 *
 * @typedef {import('vite').Plugin} VitePlugin
 *
 * @param {{ enabled: boolean }} options
 * @returns {VitePlugin}
 */
export function stripPro(options) {
  const enabled = options?.enabled ?? false;

  const TS_BLOCK = /\/\/\s*@PRO_START[\s\S]*?\/\/\s*@PRO_END\s*\n?/g;
  const JSX_BLOCK = /\{\s*\/\*\s*@PRO_START\s*\*\/\s*\}[\s\S]*?\{\s*\/\*\s*@PRO_END\s*\*\/\s*\}\s*\n?/g;

  return {
    name: 'supercharger-strip-pro',
    enforce: 'pre',
    transform(code, id) {
      if (!enabled) {
        return null;
      }

      if (!/\.(tsx?|jsx?|mjs)$/.test(id)) {
        return null;
      }

      if (!code.includes('@PRO_START')) {
        return null;
      }

      const stripped = code.replace(JSX_BLOCK, '').replace(TS_BLOCK, '');

      if (stripped === code) {
        return null;
      }

      return { code: stripped, map: null };
    },
    resolveId(source) {
      // In free mode, refuse to resolve any module that lives under a
      // pro-license folder or matches license api slice. This catches
      // imports that aren't wrapped in @PRO markers (defensive).
      if (!enabled) {
        return null;
      }

      if (
        source.includes('/pages/pro-license') ||
        source.endsWith('/pro-license') ||
        source.endsWith('/store/api/license') ||
        source.endsWith('/store/api/license.ts')
      ) {
        return { id: '\0supercharger-pro-stub:' + source, external: false };
      }

      return null;
    },
    load(id) {
      if (id.startsWith('\0supercharger-pro-stub:')) {
        // Empty module — anything that survived the strip step and still
        // imports from a Pro path will get an undefined export, which
        // fails loudly during dev but is silently dropped by Rollup
        // tree-shaking in the production build.
        return 'export default undefined;';
      }
      return null;
    },
  };
}
