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
  assert.match(portal, /data-testid="unregistered-customer-notice"[\s\S]{0,260}<AlertCircle[^>]*text-red-600/);
  assert.match(portal, /wa\.me\/6282194555127[\s\S]{0,360}text-green-700/);
  assert.match(portal, /belum terdaftar/i);
  assert.match(portal, /Marketing/i);
  assert.match(portal, /0821[\s-]?9455[\s-]?5127/);
  assert.match(portal, /alpharoarthajaya@gmail\.com/);
});

test('Portal request form requires Target Tanggal Dibutuhkan and uses required dropdown for Sumber Anggaran', () => {
  const portal = fs.readFileSync(path.join(srcDir, 'views/client/PublicPortalView.vue'), 'utf8');
  assert.match(portal, /id="portal-target-date"[\s\S]{0,160}required/);
  assert.match(portal, /<select[\s\S]{0,80}id="portal-funding"[\s\S]{0,120}required/);
  assert.doesNotMatch(portal, /Sumber Anggaran \(Opsional\)/);
  assert.match(portal, /<option value="BOS">BOS<\/option>/);
  assert.match(portal, /<option value="BOP">BOP<\/option>/);
});
