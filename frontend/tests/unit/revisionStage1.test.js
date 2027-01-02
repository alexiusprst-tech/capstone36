import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const srcDir = path.resolve(__dirname, '../../src');

test('Point 1: OrderFormView, PublicPortalView, and SPJ lock procurement category to single source Pengadaan Barang', () => {
  const orderForm = fs.readFileSync(path.join(srcDir, 'views/marketing/OrderFormView.vue'), 'utf8');
  assert.doesNotMatch(orderForm, /Jasa Pemborongan\/Konstruksi/);
  assert.doesNotMatch(orderForm, /Jasa Pemeliharaan/);
  assert.match(orderForm, /kategori:\s*'Pengadaan Barang'/);

  const portal = fs.readFileSync(path.join(srcDir, 'views/client/PublicPortalView.vue'), 'utf8');
  assert.doesNotMatch(portal, /Material & Konstruksi Renovasi/);
  assert.doesNotMatch(portal, /Alat Laboratorium & Praktik/);
  assert.match(portal, /category:\s*'Pengadaan Barang'/);

  const spj = fs.readFileSync(path.join(srcDir, 'views/administration/AdministrationSpj.vue'), 'utf8');
  assert.match(spj, /id="spj-projectform-category"[^>]*:readonly="Boolean\(linkedOrder\)"/);

  const spjPlan = fs.readFileSync(path.join(srcDir, 'components/spj/SpjPlanningProcurementForms.vue'), 'utf8');
  assert.match(spjPlan, /id="spj-perencanaanform-category"[^>]*:readonly="Boolean\(linkedOrder\)"/);
});

test('Point 2: PublicPortalView displays clear Marketing contact guidance when customer is not yet registered', () => {
  const portal = fs.readFileSync(path.join(srcDir, 'views/client/PublicPortalView.vue'), 'utf8');
  assert.match(portal, /data-testid="unregistered-customer-notice"/);
  assert.match(portal, /belum terdaftar/i);
  assert.match(portal, /Marketing/i);
  assert.match(portal, /0821[\s-]?9455[\s-]?5127/);
  assert.match(portal, /alpharoarthajaya@gmail\.com/);
});
