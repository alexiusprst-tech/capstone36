import api from './api';
import { store } from '../stores/mockData';

export async function fetchServerNotifications() {
  try {
    const { data } = await api.get('/notifications');
    if (Array.isArray(data?.data)) {
      store.notifications = data.data;
    }
    return store.notifications;
  } catch {
    return store.notifications;
  }
}

export async function markNotificationsRead(keys) {
  const unique = [...new Set((keys || []).filter(Boolean))];
  if (!unique.length) return;
  store.notifications.forEach((n) => {
    if (unique.includes(n.id)) n.isRead = true;
  });
  try {
    await api.post('/notifications/read', { keys: unique });
  } catch {
    // Keep optimistic UI state if offline
  }
}

export async function dismissNotificationsApi(keys) {
  const unique = [...new Set((keys || []).filter(Boolean))];
  if (!unique.length) return;
  store.notifications = store.notifications.filter((n) => !unique.includes(n.id));
  try {
    await api.post('/notifications/dismiss', { keys: unique });
  } catch {
    // Keep optimistic UI state if offline
  }
}
