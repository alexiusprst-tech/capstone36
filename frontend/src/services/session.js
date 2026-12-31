import { router } from '@inertiajs/vue3';
import api, { setLoggingOut } from './api';
import { storeActions } from '../stores/mockData';
import { STORAGE_KEY } from './storageManager';
import { paymentWorkflow } from './paymentWorkflow';

export async function login(credentials) {
  setLoggingOut(false);
  paymentWorkflow.clearAllPortalAccessTokens();
  storeActions.resetToDefaults();
  localStorage.removeItem(STORAGE_KEY);
  localStorage.removeItem('token');
  const { data } = await api.post('/login', credentials, { baseURL: '' });
  storeActions.setAuthenticatedUser(data.user);
  return data.user;
}

export async function logout() {
  setLoggingOut(true);
  try {
    await api.post('/logout', {}, { baseURL: '' });
  } catch (error) {
    const status = error?.response?.status;
    if (status !== 401 && status !== 419) {
      throw error;
    }
  } finally {
    localStorage.removeItem('token');
    localStorage.removeItem('user');
    localStorage.removeItem(STORAGE_KEY);
    paymentWorkflow.clearAllPortalAccessTokens();
    storeActions.resetToDefaults();
    router.clearHistory();
    router.visit('/portal', {
      replace: true,
      onFinish: () => setLoggingOut(false),
    });
  }
}
