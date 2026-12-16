const PROFILE_ROUTES = Object.freeze({
  MARKETING: '/marketing/profile',
  DIREKTUR: '/director/profile',
  ADMINISTRASI: '/administration/profile',
  WAREHOUSE: '/warehouse/profile',
  FINANCE: '/finance/profile',
  SUPPLIER: '/supplier/portal?tab=profile',
  CLIENT: '/portal?tab=profile',
});

const NOTIFICATION_ROUTES = Object.freeze({
  MARKETING: '/marketing/notifications',
  DIREKTUR: '/director/notifications',
  ADMINISTRASI: '/administration/notifications',
  WAREHOUSE: '/warehouse/notifications',
  FINANCE: '/finance/notifications',
  SUPPLIER: '/supplier/notifications',
  CLIENT: '/portal',
});

export function getProfileRouteForRole(role) {
  const key = String(role || '').trim().toUpperCase();
  return PROFILE_ROUTES[key] || '/login';
}

export function getNotificationRouteForRole(role) {
  const key = String(role || '').trim().toUpperCase();
  return NOTIFICATION_ROUTES[key] || '/login';
}
