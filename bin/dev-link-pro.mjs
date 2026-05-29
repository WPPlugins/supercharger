/**
 * Local-dev helper: symlinks the in-repo `pro/` folder as a sibling
 * `supercharger-pro` plugin so WordPress can discover and activate it
 * alongside the base plugin during development.
 *
 *   node bin/dev-link-pro.mjs link    → create symlink (default)
 *   node bin/dev-link-pro.mjs unlink  → remove symlink
 *   node bin/dev-link-pro.mjs status  → print whether the link exists
 *
 * The plugins live in <wp-content>/plugins/. Our repo is the active
 * Supercharger plugin folder, so its parent is the plugins directory and
 * `<plugins>/supercharger-pro` is the conventional spot for the Pro plugin.
 *
 * The link is *outside* the repo root (one level up), so git does not
 * see it and there's nothing to .gitignore.
 */

import { existsSync, lstatSync, rmSync, symlinkSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = dirname(fileURLToPath(import.meta.url));
const PLUGIN_ROOT = resolve(__dirname, '..');
const SOURCE = join(PLUGIN_ROOT, 'pro');
const TARGET = resolve(PLUGIN_ROOT, '..', 'supercharger-pro');

const command = (process.argv[2] || 'link').toLowerCase();

if (command === 'status') {
  printStatus();
} else if (command === 'unlink') {
  unlink();
} else if (command === 'link') {
  link();
} else {
  console.error(`Unknown command "${command}". Use one of: link, unlink, status.`);
  process.exit(1);
}

function link() {
  if (!existsSync(SOURCE)) {
    console.error(`Source not found: ${SOURCE}`);
    process.exit(1);
  }

  if (existsSync(TARGET) || isBrokenSymlink(TARGET)) {
    const stat = lstatSync(TARGET);
    if (!stat.isSymbolicLink()) {
      console.error(
        `Target ${TARGET} exists but is not a symlink. Refusing to overwrite — remove it manually if it's safe.`
      );
      process.exit(1);
    }
    rmSync(TARGET);
  }

  // 'junction' is ignored on macOS/Linux (becomes a regular symlink) and
  // avoids the admin-rights / Developer-Mode requirement on Windows that
  // 'dir' would impose.
  try {
    symlinkSync(SOURCE, TARGET, 'junction');
  } catch (err) {
    console.error(`Failed to create symlink/junction at ${TARGET}:`);
    console.error(`  ${err.message}`);
    if (process.platform === 'win32') {
      console.error('\nOn Windows, run this script from a terminal with permission to');
      console.error('create directory junctions (any cmd / PowerShell window normally works).');
    }
    process.exit(1);
  }
  console.log(`✓ Linked ${TARGET}`);
  console.log('  → ' + SOURCE);
  console.log('\nNext: activate "Supercharger Pro" from wp-admin → Plugins,');
  console.log('      or run `wp plugin activate supercharger-pro` from the WP root.');
}

function unlink() {
  if (!existsSync(TARGET) && !isBrokenSymlink(TARGET)) {
    console.log('Nothing to remove — supercharger-pro is not linked.');
    return;
  }

  const stat = lstatSync(TARGET);
  if (!stat.isSymbolicLink()) {
    console.error(`${TARGET} is not a symlink — refusing to delete.`);
    process.exit(1);
  }

  rmSync(TARGET);
  console.log(`✓ Removed symlink ${TARGET}`);
}

function printStatus() {
  if (!existsSync(TARGET) && !isBrokenSymlink(TARGET)) {
    console.log('not linked');
    return;
  }
  const stat = lstatSync(TARGET);
  if (stat.isSymbolicLink()) {
    console.log('linked → ' + SOURCE);
  } else {
    console.log('exists, but is not a symlink: ' + TARGET);
  }
}

function isBrokenSymlink(path) {
  try {
    return lstatSync(path).isSymbolicLink();
  } catch {
    return false;
  }
}
