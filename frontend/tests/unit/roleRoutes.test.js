import test from 'node:test';
import assert from 'node:assert/strict';
import {
  getNotificationRouteForRole,
  getProfileRouteForRole,
} from '../../src/utils/roleRoutes.js';

test('getProfileRouteForRole maps every role to a valid registered Inertia path', () => {
  assert.equal(getProfileRouteForRole('ADMINISTRASI'), '/administration/profile');
  assert.equal(getProfileRouteForRole('DIREKTUR'), '/director/profile');
  assert.equal(getProfileRouteForRole('MARKETING'), '/marketing/profile');
  assert.equal(getProfileRouteForRole('WAREHOUSE'), '/warehouse/profile');
  assert.equal(getProfileRouteForRole('FINANCE'), '/finance/profile');
  assert.equal(getProfileRouteForRole('SUPPLIER'), '/supplier/portal?tab=profile');
  assert.equal(getProfileRouteForRole('CLIENT'), '/portal?tab=profile');
  assert.equal(getProfileRouteForRole(''), '/login');
});

test('getNotificationRouteForRole maps every role to a valid registered Inertia path', () => {
  assert.equal(getNotificationRouteForRole('ADMINISTRASI'), '/administration/notifications');
  assert.equal(getNotificationRouteForRole('DIREKTUR'), '/director/notifications');
  assert.equal(getNotificationRouteForRole('MARKETING'), '/marketing/notifications');
  assert.equal(getNotificationRouteForRole('WAREHOUSE'), '/warehouse/notifications');
  assert.equal(getNotificationRouteForRole('FINANCE'), '/finance/notifications');
  assert.equal(getNotificationRouteForRole('SUPPLIER'), '/supplier/notifications');
  assert.equal(getNotificationRouteForRole('CLIENT'), '/portal');
  assert.equal(getNotificationRouteForRole(null), '/login');
});
