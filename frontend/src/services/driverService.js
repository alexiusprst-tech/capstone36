import { reactive } from 'vue';
import api from './api';

export const driverState = reactive({
  items: [],
  loaded: false,
  loading: false,
  includeInactiveLoaded: false,
});

function sortDrivers(list) {
  return [...list].sort((a, b) => {
    if (Boolean(a.is_active) !== Boolean(b.is_active)) {
      return a.is_active ? -1 : 1;
    }
    return String(a.name || '').localeCompare(String(b.name || ''), 'id');
  });
}

export function extractDriverError(error, fallback = 'Gagal memproses data driver.') {
  const errors = error?.response?.data?.errors;
  if (errors && typeof errors === 'object') {
    const first = Object.values(errors).flat().find(Boolean);
    if (first) return String(first);
  }
  return error?.response?.data?.message || fallback;
}

export const driverService = {
  async fetchDrivers({ includeInactive = false } = {}) {
    driverState.loading = true;
    try {
      const res = await api.get('/drivers', {
        params: includeInactive ? { include_inactive: 1 } : undefined,
      });
      const rows = Array.isArray(res.data?.data) ? res.data.data : [];
      driverState.items = sortDrivers(rows);
      driverState.loaded = true;
      driverState.includeInactiveLoaded = includeInactive;
      return driverState.items;
    } finally {
      driverState.loading = false;
    }
  },

  async createDriver(payload) {
    const res = await api.post('/drivers', payload);
    const created = res.data?.data;
    if (created) {
      driverState.items = sortDrivers([...driverState.items.filter((d) => d.id !== created.id), created]);
    }
    return res.data;
  },

  async updateDriver(id, payload) {
    const res = await api.put(`/drivers/${encodeURIComponent(id)}`, payload);
    const updated = res.data?.data;
    if (updated) {
      driverState.items = sortDrivers(driverState.items.map((d) => (d.id === updated.id ? updated : d)));
    }
    return res.data;
  },

  async deleteDriver(id) {
    const res = await api.delete(`/drivers/${encodeURIComponent(id)}`);
    driverState.items = driverState.items.filter((d) => d.id !== id);
    return res.data;
  },
};

export default driverService;
