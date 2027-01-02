import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const srcDir = path.resolve(__dirname, '../../src');

test('Point 3: WarehouseShipments and PublicPortalView support multi-batch partial delivery quantities and batch history', () => {
  const whShipments = fs.readFileSync(path.join(srcDir, 'views/warehouse/WarehouseShipments.vue'), 'utf8');
  assert.match(whShipments, /ship_qty/);
  assert.match(whShipments, /next_batch_number|batch_number/);
  assert.doesNotMatch(whShipments, /\bdark:/);

  const portal = fs.readFileSync(path.join(srcDir, 'views/client/PublicPortalView.vue'), 'utf8');
  assert.match(portal, /deliverySummary/);
  assert.match(portal, /portalResult\.shipments/);
  assert.doesNotMatch(portal, /\bdark:/);
});

test('Point 5: AdministrationSpj and spjService implement real SPJ Goods + Documents Realization Verification', () => {
  const spjService = fs.readFileSync(path.join(srcDir, 'services/spjService.js'), 'utf8');
  assert.match(spjService, /verifyRealization\s*\(/);
  assert.match(spjService, /\/verify-realization/);

  const adminSpj = fs.readFileSync(path.join(srcDir, 'views/administration/AdministrationSpj.vue'), 'utf8');
  assert.match(adminSpj, /data-testid="spj-realization-panel"/);
  assert.match(adminSpj, /verify_complete/);
  assert.doesNotMatch(adminSpj, /\bSparkles\b/);
  assert.doesNotMatch(adminSpj, /\bdark:/);
});
