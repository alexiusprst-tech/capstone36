import { reactive } from 'vue';
import api from './api';
import { store } from '../stores/mockData';
import { broadcastShipmentUpdate } from './realtime';
import {
  DEFAULT_COURIER_NAME,
  formatShipmentDateTime,
  presentInventoryMovement,
  extractShipmentErrorMessage,
} from '../utils/warehouseShipmentModel';

export {
  DEFAULT_COURIER_NAME,
  formatShipmentDateTime,
  presentInventoryMovement,
  extractShipmentErrorMessage,
};

export const warehouseShipmentState = reactive({
  queue: [],
  shipments: [],
  counts: {
    ready_to_ship: 0,
    awaiting_spj: 0,
    shipped: 0,
    delivered: 0,
  },
  loaded: false,
  loading: false,
  error: '',
});

function mapShipmentForStore(shipment) {
  return {
    id: shipment.id,
    shipmentNumber: shipment.shipment_number,
    orderNumber: shipment.order_number,
    clientName: shipment.customer_name,
    destination: shipment.destination_address,
    expedition: shipment.courier_name || DEFAULT_COURIER_NAME,
    driverName: shipment.driver_name || DEFAULT_COURIER_NAME,
    trackingNumber: shipment.tracking_number,
    departureDate: formatShipmentDateTime(shipment.dispatched_at),
    status: shipment.status === 'Dikirim'
      ? 'Sedang Dikirim'
      : shipment.status === 'Tiba di Lokasi'
        ? 'Tiba di Lokasi'
        : 'Diterima',
  };
}

export const warehouseShipmentService = {
  async fetchShipments() {
    warehouseShipmentState.loading = !warehouseShipmentState.loaded;
    try {
      const res = await api.get('/warehouse/shipments');
      const payload = res.data?.data || {};
      const queue = Array.isArray(payload.queue) ? payload.queue : [];
      const shipments = Array.isArray(payload.shipments) ? payload.shipments : [];

      warehouseShipmentState.queue = queue;
      warehouseShipmentState.shipments = shipments;
      warehouseShipmentState.counts = {
        ready_to_ship: Number(payload.counts?.ready_to_ship ?? 0),
        awaiting_spj: Number(payload.counts?.awaiting_spj ?? 0),
        shipped: Number(payload.counts?.shipped ?? 0),
        delivered: Number(payload.counts?.delivered ?? 0),
      };
      warehouseShipmentState.loaded = true;
      warehouseShipmentState.error = '';

      store.shipments = shipments.map(mapShipmentForStore);
      return warehouseShipmentState;
    } catch (error) {
      warehouseShipmentState.error = extractShipmentErrorMessage(error, 'Gagal memuat data pengiriman gudang.');
      throw error;
    } finally {
      warehouseShipmentState.loading = false;
    }
  },

  async shipOrder(orderNumber, payload) {
    const res = await api.post(`/warehouse/orders/${encodeURIComponent(orderNumber)}/ship`, payload);
    const created = res.data?.data;
    await Promise.allSettled([
      this.fetchShipments(),
      this.syncCatalogProducts(),
    ]);
    if (created) {
      broadcastShipmentUpdate({
        orderNumber: created.order_number,
        shipmentNumber: created.shipment_number,
        status: created.status,
      });
    }
    return created;
  },

  async markArrived(shipmentNumber) {
    const res = await api.patch(
      `/warehouse/shipments/${encodeURIComponent(shipmentNumber)}/status`
    );
    const updated = res.data?.data;
    await this.fetchShipments();
    if (updated) {
      broadcastShipmentUpdate({
        orderNumber: updated.order_number,
        shipmentNumber: updated.shipment_number,
        status: updated.status,
      });
    }
    return updated;
  },

  async syncCatalogProducts() {
    // Muat seluruh katalog agar KPI gudang tidak terpotong 100 SKU pertama.
    const res = await api.get('/products', { params: { per_page: 5000 } });
    const rows = Array.isArray(res.data?.data) ? res.data.data : [];
    store.products = rows.map((item) => ({
      id: item.id,
      sku: item.sku,
      name: item.name,
      category: item.category,
      unit: item.unit,
      stock: Number(item.stock ?? 0),
      allocatedStock: Number(item.allocated_stock ?? 0),
      availableStock: Number(item.available_stock ?? item.stock ?? 0),
      minStock: Number(item.min_stock ?? 0),
      price: Number(item.sell_price ?? 0),
      status: item.status || 'Tersedia',
    }));
    return store.products;
  },

  async fetchRecentMovements(perPage = 6) {
    const res = await api.get('/inventory/movements', { params: { per_page: perPage } });
    const rows = Array.isArray(res.data?.data) ? res.data.data : [];
    return rows.map(presentInventoryMovement);
  },

  async downloadSuratJalanPdf(projectId, orderNumber = '') {
    const res = await api.get(
      `/spj/projects/${encodeURIComponent(projectId)}/documents/surat_jalan/download`,
      {
        params: { format: 'pdf' },
        responseType: 'blob',
      }
    );
    const blob = new Blob([res.data], { type: 'application/pdf' });
    const objectUrl = window.URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = objectUrl;
    link.download = `Surat_Jalan_${orderNumber || projectId}.pdf`;
    document.body.appendChild(link);
    link.click();
    link.remove();
    window.setTimeout(() => window.URL.revokeObjectURL(objectUrl), 1500);
  },

  async fetchReceiptPhotoBlob(shipmentId) {
    const res = await api.get(
      `/warehouse/shipments/${encodeURIComponent(shipmentId)}/receipt-photo`,
      { responseType: 'blob' }
    );
    return res.data;
  },
};

export default warehouseShipmentService;
