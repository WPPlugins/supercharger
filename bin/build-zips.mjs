/**
 * Builds the Supercharger release ZIPs.
 *
 *   node bin/build-zips.mjs free   → dist/supercharger.zip
 *   node bin/build-zips.mjs pro    → dist/supercharger-pro.zip
 *   node bin/build-zips.mjs all    → both, in order
 *
 * Steps performed for the free target:
 *   1. gulp build                            (compile public-facing assets)
 *   2. cd app && npm run build:free          (React admin app, Pro blocks stripped)
 *   3. npm run build:editor + build:blocks   (Gutenberg sidebar + blocks)
 *   4. zip files matching package.json#releaseFiles → dist/supercharger.zip
 *
 * Pro target:
 *   1. gulp modules:scss + modules:scss:min  (compile per-module SCSS → CSS)
 *   2. cd app && npm run build:pro           (React admin app, Pro blocks kept)
 *      → outputs to pro/app-dist
 *   3. zip files matching package.json#releaseFilesPro → dist/supercharger-pro.zip
 *
 * Step 1 matters because the per-module stylesheets inside pro/modules/* ship
 * in the Pro ZIP and are loaded when "combine module assets" is off; the
 * compiled CSS is a gitignored build artifact, so without this step a stale
 * SCSS edit would ship as stale CSS. (The gulp task compiles both base and Pro
 * modules, but only the Pro ones land in this ZIP.)
 *
 * Pro target does NOT rebuild the base plugin's combined/public assets
 * (main.css, modules-<preset>.css) — those live in the base plugin, ship with
 * its own release, and the Pro plugin reuses them at runtime via the base
 * plugin's URL when "combine module assets" is on.
 */

import { spawn } from 'node:child_process';
import { mkdir, rm, readFile, stat } from 'node:fs/promises';
import { createWriteStream, existsSync } from 'node:fs';
import { dirname, join, relative, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import archiver from 'archiver';
import glob from 'fast-glob';

const __dirname = dirname(fileURLToPath(import.meta.url));
const PLUGIN_ROOT = resolve(__dirname, '..');
const DIST_DIR = join(PLUGIN_ROOT, 'dist');

const PKG = JSON.parse(await readFile(join(PLUGIN_ROOT, 'package.json'), 'utf8'));

const target = (process.argv[2] || 'all').toLowerCase();
if (!['free', 'pro', 'all'].includes(target)) {
  console.error(`Unknown target "${target}". Use one of: free, pro, all.`);
  process.exit(1);
}

await mkdir(DIST_DIR, { recursive: true });

if (target === 'free' || target === 'all') {
  await buildFree();
}
if (target === 'pro' || target === 'all') {
  await buildPro();
}

async function buildFree() {
  console.log('\n=== Building Supercharger (free) ===');

  await run('npm', ['exec', '--', 'gulp', 'build'], { cwd: PLUGIN_ROOT });
  await run('npm', ['run', 'build:free'], { cwd: join(PLUGIN_ROOT, 'app') });
  await run('npm', ['run', 'build:editor'], { cwd: PLUGIN_ROOT });
  await run('npm', ['run', 'build:blocks'], { cwd: PLUGIN_ROOT });

  await zip({
    patterns: PKG.releaseFiles,
    cwd: PLUGIN_ROOT,
    archivePath: join(DIST_DIR, 'supercharger.zip'),
    topDir: 'supercharger',
  });
}

async function buildPro() {
  console.log('\n=== Building Supercharger Pro ===');

  // Compile the per-module SCSS that ships inside pro/modules/*. These run in
  // series: modules:scss:min reads the .css files produced by modules:scss.
  await run('npm', ['exec', '--', 'gulp', 'modules:scss'], { cwd: PLUGIN_ROOT });
  await run('npm', ['exec', '--', 'gulp', 'modules:scss:min'], { cwd: PLUGIN_ROOT });

  await run('npm', ['run', 'build:pro'], { cwd: join(PLUGIN_ROOT, 'app') });
  await run('npm', ['run', 'build:blocks:pro'], { cwd: PLUGIN_ROOT });

  const proDist = join(PLUGIN_ROOT, 'pro/app-dist');
  if (!existsSync(proDist)) {
    throw new Error(`Expected ${proDist} after build:pro but it does not exist.`);
  }

  await zip({
    patterns: PKG.releaseFilesPro,
    cwd: PLUGIN_ROOT,
    archivePath: join(DIST_DIR, 'supercharger-pro.zip'),
    topDir: 'supercharger-pro',
    // Strip the leading `pro/` so the zip's top-level layout matches a
    // standard WordPress plugin folder (e.g. supercharger-pro/supercharger-pro.php).
    stripPrefix: 'pro/',
  });
}

/**
 * Run a command and stream its output. Rejects on non-zero exit code.
 *
 * @param {string} cmd
 * @param {string[]} args
 * @param {{ cwd: string }} options
 * @returns {Promise<void>}
 */
function run(cmd, args, options) {
  return new Promise((resolvePromise, reject) => {
    const resolvedCmd = process.platform === 'win32' && !cmd.endsWith('.cmd') ? `${cmd}.cmd` : cmd;

    const printable = `${resolvedCmd} ${args.join(' ')}`;
    console.log(`\n$ (${relative(PLUGIN_ROOT, options.cwd) || '.'}) ${printable}`);

    const isWindowsCmd = process.platform === 'win32' && resolvedCmd.endsWith('.cmd');

    const child = spawn(resolvedCmd, args, {
      ...options,
      stdio: 'inherit',
      shell: isWindowsCmd,
    });

    child.on('error', reject);

    child.on('exit', code => {
      if (code === 0) {
        resolvePromise();
      } else {
        reject(new Error(`${printable} exited with code ${code}`));
      }
    });
  });
}

/**
 * Build a ZIP archive from a glob pattern set.
 *
 * @param {{
 *   patterns: string[],
 *   cwd: string,
 *   archivePath: string,
 *   topDir: string,
 *   stripPrefix?: string,
 * }} options
 * @returns {Promise<void>}
 */
async function zip(options) {
  const { patterns, cwd, archivePath, topDir, stripPrefix } = options;

  if (existsSync(archivePath)) {
    await rm(archivePath);
  }

  const files = await glob(patterns, {
    cwd,
    dot: true,
    onlyFiles: true,
    followSymbolicLinks: false,
  });

  if (files.length === 0) {
    throw new Error(`No files matched for ${archivePath}.`);
  }

  console.log(`\nPackaging ${files.length} files → ${relative(PLUGIN_ROOT, archivePath)}`);

  const output = createWriteStream(archivePath);
  const archive = archiver('zip', { zlib: { level: 9 } });

  const closed = new Promise((resolvePromise, reject) => {
    output.on('close', resolvePromise);
    output.on('error', reject);
    archive.on('error', reject);
    archive.on('warning', err => {
      if (err.code === 'ENOENT') {
        console.warn(err);
      } else {
        reject(err);
      }
    });
  });

  archive.pipe(output);

  for (const relPath of files) {
    const absPath = join(cwd, relPath);
    const inZipPath = stripPrefix && relPath.startsWith(stripPrefix) ? relPath.slice(stripPrefix.length) : relPath;
    archive.file(absPath, { name: `${topDir}/${inZipPath}` });
  }

  await archive.finalize();
  await closed;

  const sizeMB = ((await stat(archivePath)).size / 1024 / 1024).toFixed(2);
  console.log(`✓ ${relative(PLUGIN_ROOT, archivePath)} (${sizeMB} MB)`);
}
