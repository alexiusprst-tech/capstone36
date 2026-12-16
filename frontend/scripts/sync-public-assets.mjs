import { cpSync, existsSync, mkdirSync, rmSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
const sourceDir = resolve(root, 'frontend/public');
const targetDir = resolve(root, 'backend/public');

// Allowlist strictly public non-sensitive static assets served independently of the Vite bundle.
const ALLOWED_PUBLIC_ENTRIES = ['images', 'templates', 'favicon.png'];
// Always purge legacy sensitive directories that must never be web-exposed.
const FORBIDDEN_PUBLIC_ENTRIES = ['data', 'docs'];

for (const forbidden of FORBIDDEN_PUBLIC_ENTRIES) {
  const stalePath = resolve(targetDir, forbidden);
  if (existsSync(stalePath)) {
    rmSync(stalePath, { recursive: true, force: true });
  }
}

for (const entry of ALLOWED_PUBLIC_ENTRIES) {
  const from = resolve(sourceDir, entry);
  const to = resolve(targetDir, entry);
  if (!existsSync(from)) continue;
  mkdirSync(dirname(to), { recursive: true });
  cpSync(from, to, { recursive: true, force: true });
}
