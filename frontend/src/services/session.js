import { router } from '@inertiajs/vue3';
import api from './api';
import { storeActions } from '../stores/mockData';
import { paymentWorkflow } from './paymentWorkflow';

const SPA_STATE_KEY = 'alpharo_integrated_system_v3';

export async function login(credentials) {
  paymentWorkflow.clearAllPortalAccessTokens();
  localStorage.removeItem(SPA_STATE_KEY);
  localStorage.removeItem('token');
  const { data } = await api.post('/login', credentials, { baseURL: '' });
  storeActions.setAuthenticatedUser(data.user);
  return data.user;
}

export async function logout() {
  try {
    await api.post('/logout', {}, { baseURL: '' });
  } finally {
    localStorage.removeItem('token');
    localStorage.removeItem('user');
    localStorage.removeItem(SPA_STATE_KEY);
    paymentWorkflow.clearAllPortalAccessTokens();
    router.clearHistory();
    router.visit('/login', { replace: true });
  }
}
