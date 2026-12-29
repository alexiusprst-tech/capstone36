import axios from 'axios';

const api = axios.create({
  baseURL: import.meta.env.VITE_API_BASE_URL || '/api',
  allowAbsoluteUrls: false,
  headers: {
    'Accept': 'application/json',
    'Content-Type': 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
  },
  withCredentials: true,
});

let loggingOut = false;

export function setLoggingOut(active) {
  loggingOut = Boolean(active);
}

// Response interceptor for auth errors
api.interceptors.response.use(
  (response) => response,
  (error) => {
    if (error.response && error.response.status === 401) {
      localStorage.removeItem('token');
      localStorage.removeItem('user');
      if (loggingOut) {
        return Promise.reject(error);
      }
      const pathname = window.location.pathname || '';
      const isPublicPage = pathname === '/login'
        || pathname === '/register'
        || pathname === '/'
        || pathname.startsWith('/portal')
        || pathname.startsWith('/invoice-access');
      if (!isPublicPage) {
        window.location.href = '/login';
      }
    }
    return Promise.reject(error);
  }
);

export default api;
