import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const srcDir = path.resolve(__dirname, '../../src');

function collectFiles(dir, extensions = ['.vue', '.js', '.css']) {
  const results = [];
  for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
    const fullPath = path.join(dir, entry.name);
    if (entry.isDirectory()) {
      results.push(...collectFiles(fullPath, extensions));
    } else if (extensions.includes(path.extname(entry.name))) {
      results.push(fullPath);
    }
  }
  return results;
}

test('style.css defines semantic Red PDF, Blue Word, Green Generate, and crisp disabled button tokens', () => {
  const css = fs.readFileSync(path.join(srcDir, 'style.css'), 'utf8');

  assert.match(css, /\.ui-btn-pdf\s*\{[^}]*background-color:\s*#dc2626/i);
  assert.match(css, /\.ui-btn-word\s*\{[^}]*background-color:\s*var\(--color-alpharo-600\)/i);
  assert.match(css, /\.ui-btn-generate\s*\{[^}]*background-color:\s*#15803d/i);
  assert.match(css, /\.ui-btn:disabled\s*\{[^}]*opacity:\s*1/i);
  assert.doesNotMatch(css, /\.ui-btn-tonal\s*\{[^}]*--color-alpharo-50/i);
});

test('no Sparkles AI-slop icon remains anywhere in frontend/src', () => {
  const files = collectFiles(srcDir);
  for (const file of files) {
    const content = fs.readFileSync(file, 'utf8');
    assert.doesNotMatch(
      content,
      /\bSparkles\b/,
      `Unexpected Sparkles icon found in ${path.relative(srcDir, file)}`
    );
  }
});

test('PublicPortalView Masuk button and SPJ/Finance/Warehouse document buttons use semantic variants', () => {
  const portal = fs.readFileSync(path.join(srcDir, 'views/client/PublicPortalView.vue'), 'utf8');
  assert.match(portal, /\.company-staff-login\s*\{[^}]*background:\s*var\(--color-alpharo-600\)/);
  assert.doesNotMatch(portal, /\.company-staff-login\s*\{[^}]*--color-alpharo-50/);

  const spj = fs.readFileSync(path.join(srcDir, 'views/administration/AdministrationSpj.vue'), 'utf8');
  assert.match(spj, /ui-btn-generate[\s\S]{0,160}handleBulkGenerate/);
  assert.match(spj, /ui-btn-word[\s\S]{0,160}handleDownloadBundle\('docx'\)/);
  assert.match(spj, /ui-btn-pdf[\s\S]{0,160}handleDownloadBundle\('pdf'\)/);
  assert.match(spj, /item\.hasGeneratedFile\s*\?\s*'ui-btn-word'\s*:\s*'ui-btn-generate'/);

  const invoices = fs.readFileSync(path.join(srcDir, 'views/finance/FinanceInvoices.vue'), 'utf8');
  assert.match(invoices, /ui-btn-word[\s\S]{0,120}downloadInvoice\(selectedInv,\s*'docx'\)/);
  assert.match(invoices, /ui-btn-pdf[\s\S]{0,120}downloadInvoice\(selectedInv\)/);
});
