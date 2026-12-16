<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PurchaseTransaction;
use App\Models\SalesOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Models\WarehouseRequest;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $role = strtoupper((string) $user->role);

        $items = $this->buildRoleNotifications($user, $role);

        $states = Schema::hasTable('user_notification_states')
            ? DB::table('user_notification_states')
                ->where('user_id', $user->id)
                ->pluck('state', 'notification_key')
                ->all()
            : [];

        $visible = [];
        foreach ($items as $item) {
            $state = $states[$item['id']] ?? null;
            if ($state === 'dismissed') {
                continue;
            }
            $item['isRead'] = $state === 'read';
            $visible[] = $item;
        }

        usort($visible, fn (array $a, array $b) => strcmp($b['sortAt'], $a['sortAt']));

        return response()->json([
            'data' => array_map(function (array $row) {
                unset($row['sortAt']);

                return $row;
            }, $visible),
        ]);
    }

    public function markRead(Request $request): JsonResponse
    {
        return $this->persistState($request, 'read');
    }

    public function dismiss(Request $request): JsonResponse
    {
        return $this->persistState($request, 'dismissed');
    }

    private function persistState(Request $request, string $state): JsonResponse
    {
        $validated = $request->validate([
            'keys' => ['required', 'array', 'min:1'],
            'keys.*' => ['required', 'string', 'max:120'],
        ]);

        if (Schema::hasTable('user_notification_states')) {
            $now = now();
            $rows = array_map(fn (string $key) => [
                'user_id' => $request->user()->id,
                'notification_key' => $key,
                'state' => $state,
                'created_at' => $now,
                'updated_at' => $now,
            ], array_values(array_unique($validated['keys'])));

            DB::table('user_notification_states')->upsert(
                $rows,
                ['user_id', 'notification_key'],
                ['state', 'updated_at']
            );
        }

        return response()->json(['success' => true]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function buildRoleNotifications(User $user, string $role): array
    {
        $items = [];

        if ($role === 'DIREKTUR') {
            $pendingOrders = SalesOrder::query()
                ->where('status', 'Menunggu Verifikasi')
                ->latest('updated_at')
                ->limit(25)
                ->get();

            foreach ($pendingOrders as $order) {
                $client = (string) ($order->details['clientName'] ?? 'Customer');
                $total = number_format((float) $order->grand_total, 0, ',', '.');
                $items[] = [
                    'id' => "dir-verify-{$order->id}-v{$order->version}",
                    'role' => 'DIREKTUR',
                    'category' => 'approval',
                    'title' => "Persetujuan Order {$order->order_number}",
                    'message' => "Pesanan {$client} senilai Rp {$total} menunggu verifikasi dan persetujuan Direktur.",
                    'link' => '/director/verification',
                    'time' => $this->formatTime($order->updated_at),
                    'sortAt' => optional($order->updated_at)->toIso8601String() ?? '',
                ];
            }
        }

        if ($role === 'MARKETING') {
            $revisedOrders = SalesOrder::query()
                ->where('status', 'Draft')
                ->whereNotNull('approval_notes')
                ->where('approval_notes', '!=', '')
                ->latest('updated_at')
                ->limit(20)
                ->get();

            foreach ($revisedOrders as $order) {
                $items[] = [
                    'id' => "mkt-revise-{$order->id}-v{$order->version}",
                    'role' => 'MARKETING',
                    'category' => 'warning',
                    'title' => "Order {$order->order_number} Dikembalikan Direktur",
                    'message' => "Catatan revisi: {$order->approval_notes}",
                    'link' => '/marketing/orders',
                    'time' => $this->formatTime($order->updated_at),
                    'sortAt' => optional($order->updated_at)->toIso8601String() ?? '',
                ];
            }

            $warehouseApprovedOrders = SalesOrder::query()
                ->where('status', 'Draft')
                ->whereNotNull('warehouse_approved_at')
                ->latest('warehouse_approved_at')
                ->limit(20)
                ->get();

            foreach ($warehouseApprovedOrders as $order) {
                $client = (string) ($order->details['clientName'] ?? 'Customer');
                $items[] = [
                    'id' => "mkt-wh-acc-{$order->id}-v{$order->version}",
                    'role' => 'MARKETING',
                    'category' => 'warehouse',
                    'title' => "Stok Order {$order->order_number} Di-ACC Warehouse",
                    'message' => "Warehouse telah menyetujui kesiapan stok pesanan {$client}. Pesanan siap diajukan ke Direktur.",
                    'link' => '/marketing/orders',
                    'time' => $this->formatTime($order->warehouse_approved_at),
                    'sortAt' => optional($order->warehouse_approved_at)->toIso8601String() ?? '',
                ];
            }

            $clientSubmitted = SalesOrder::query()
                ->where('status', 'Diajukan Client')
                ->latest('updated_at')
                ->limit(20)
                ->get();

            foreach ($clientSubmitted as $order) {
                $client = (string) ($order->details['clientName'] ?? 'Client Rekanan');
                $items[] = [
                    'id' => "mkt-client-{$order->id}-v{$order->version}",
                    'role' => 'MARKETING',
                    'category' => 'warehouse',
                    'title' => "Pengajuan Baru dari {$client}",
                    'message' => "Pesanan {$order->order_number} diajukan melalui Portal Publik dan perlu ditinjau Marketing.",
                    'link' => '/marketing/orders',
                    'time' => $this->formatTime($order->updated_at),
                    'sortAt' => optional($order->updated_at)->toIso8601String() ?? '',
                ];
            }
        }

        if ($role === 'FINANCE') {
            $readyInvoiceOrders = SalesOrder::query()
                ->where('status', 'Siap Invoice')
                ->latest('updated_at')
                ->limit(20)
                ->get();

            foreach ($readyInvoiceOrders as $order) {
                $client = (string) ($order->details['clientName'] ?? 'Customer');
                $total = number_format((float) $order->grand_total, 0, ',', '.');
                $items[] = [
                    'id' => "fin-inv-{$order->id}-v{$order->version}",
                    'role' => 'FINANCE',
                    'category' => 'invoice',
                    'title' => "Siap Terbit Invoice: {$order->order_number}",
                    'message' => "Pesanan {$client} (Rp {$total}) siap diterbitkan dan dikirimkan tagihannya.",
                    'link' => '/finance/invoices',
                    'time' => $this->formatTime($order->updated_at),
                    'sortAt' => optional($order->updated_at)->toIso8601String() ?? '',
                ];
            }

            $pendingRequests = WarehouseRequest::query()
                ->where('status', 'MENUNGGU_FINANCE')
                ->latest('updated_at')
                ->limit(20)
                ->get();

            foreach ($pendingRequests as $req) {
                $items[] = [
                    'id' => "fin-mr-{$req->id}",
                    'role' => 'FINANCE',
                    'category' => 'procurement',
                    'title' => "Pengajuan Gudang {$req->request_code}",
                    'message' => "Gudang mengajukan kebutuhan barang ({$req->purpose}) untuk diproses menjadi PO Supplier.",
                    'link' => '/finance/purchases',
                    'time' => $this->formatTime($req->updated_at),
                    'sortAt' => optional($req->updated_at)->toIso8601String() ?? '',
                ];
            }

            $unpaidSupplierPos = PurchaseTransaction::query()
                ->where('payment_status', 'UNPAID')
                ->whereNotNull('supplier_invoice_number')
                ->latest('updated_at')
                ->limit(20)
                ->get();

            foreach ($unpaidSupplierPos as $po) {
                $total = number_format((float) $po->total_price, 0, ',', '.');
                $supplierLabel = $po->default_supplier ?: 'Supplier';
                $items[] = [
                    'id' => "fin-po-inv-{$po->id}",
                    'role' => 'FINANCE',
                    'category' => 'payment',
                    'title' => "Tagihan Supplier {$po->purchase_code}",
                    'message' => "Invoice supplier {$supplierLabel} sebesar Rp {$total} menunggu pelunasan Finance.",
                    'link' => '/finance/purchases',
                    'time' => $this->formatTime($po->updated_at),
                    'sortAt' => optional($po->updated_at)->toIso8601String() ?? '',
                ];
            }
        }

        if ($role === 'WAREHOUSE') {
            $incomingPos = PurchaseTransaction::query()
                ->whereNotIn('status', ['DITERIMA_GUDANG', 'DIBATALKAN'])
                ->latest('updated_at')
                ->limit(50)
                ->get();

            $warehousePoCount = 0;
            foreach ($incomingPos as $po) {
                if (! $po instanceof PurchaseTransaction) {
                    continue;
                }
                $supplierStatus = (string) ($po->supplier_progress['supplier_status'] ?? '');
                if (! in_array($supplierStatus, ['Dikirim ke Gudang CV', 'Barang Pengganti Dikirim'], true)) {
                    continue;
                }
                $supplierLabel = $po->default_supplier ?: 'Supplier';
                $items[] = [
                    'id' => "wh-recv-{$po->id}-".md5($supplierStatus),
                    'role' => 'WAREHOUSE',
                    'category' => 'shipment',
                    'title' => "Kiriman Supplier {$po->purchase_code}",
                    'message' => "{$supplierLabel} melaporkan status: {$supplierStatus}. Siap dilakukan pemeriksaan fisik.",
                    'link' => '/warehouse/fulfillment?tab=receiving',
                    'time' => $this->formatTime($po->updated_at),
                    'sortAt' => optional($po->updated_at)->toIso8601String() ?? '',
                ];
                if (++$warehousePoCount >= 20) {
                    break;
                }
            }

            $requestedStockOrders = SalesOrder::query()
                ->where('status', 'Draft')
                ->whereNotNull('warehouse_requested_at')
                ->whereNull('warehouse_approved_at')
                ->latest('warehouse_requested_at')
                ->limit(20)
                ->get();

            foreach ($requestedStockOrders as $order) {
                $client = (string) ($order->details['clientName'] ?? 'Customer');
                $items[] = [
                    'id' => "wh-req-stock-{$order->id}-v{$order->version}",
                    'role' => 'WAREHOUSE',
                    'category' => 'procurement',
                    'title' => "Permintaan Stok Order {$order->order_number}",
                    'message' => "Marketing mengajukan pemenuhan stok untuk pesanan {$client}. Cek kekurangan dan ACC bila stok sudah siap.",
                    'link' => '/warehouse/fulfillment?tab=fulfillment',
                    'time' => $this->formatTime($order->warehouse_requested_at),
                    'sortAt' => optional($order->warehouse_requested_at)->toIso8601String() ?? '',
                ];
            }

            $readyShipOrders = SalesOrder::query()
                ->where('status', 'Siap Kirim')
                ->latest('updated_at')
                ->limit(20)
                ->get();

            foreach ($readyShipOrders as $order) {
                $client = (string) ($order->details['clientName'] ?? 'Customer');
                $items[] = [
                    'id' => "wh-ship-{$order->id}-v{$order->version}",
                    'role' => 'WAREHOUSE',
                    'category' => 'shipment',
                    'title' => "Pesanan {$order->order_number} Siap Dikirim",
                    'message' => "Pembayaran dan SPJ pra-kirim {$client} selesai. Silakan jadwalkan pengiriman armada.",
                    'link' => '/warehouse/shipments',
                    'time' => $this->formatTime($order->updated_at),
                    'sortAt' => optional($order->updated_at)->toIso8601String() ?? '',
                ];
            }
        }

        if ($role === 'ADMINISTRASI') {
            $paidOrders = SalesOrder::query()
                ->whereIn('status', ['Lunas', 'Dibayar', 'Diproses'])
                ->latest('updated_at')
                ->limit(20)
                ->get();

            foreach ($paidOrders as $order) {
                $client = (string) ($order->details['clientName'] ?? 'Customer');
                $items[] = [
                    'id' => "adm-spj-{$order->id}-v{$order->version}",
                    'role' => 'ADMINISTRASI',
                    'category' => 'document',
                    'title' => "Proyek Siap SPJ: {$order->order_number}",
                    'message' => "Pesanan {$client} telah lunas dan siap disusun dokumen SPJ pra-kirim.",
                    'link' => '/administration/spj',
                    'time' => $this->formatTime($order->updated_at),
                    'sortAt' => optional($order->updated_at)->toIso8601String() ?? '',
                ];
            }
        }

        if ($role === 'SUPPLIER') {
            $supplier = $user->supplier_id
                ? Supplier::find($user->supplier_id)
                : Supplier::whereRaw('LOWER(email) = ?', [strtolower((string) $user->email)])->first();
            if ($supplier) {
                $incomingPos = PurchaseTransaction::query()
                    ->where('supplier_id', $supplier->id)
                    ->whereNotIn('status', ['DITERIMA_GUDANG', 'DIBATALKAN'])
                    ->latest('updated_at')
                    ->limit(50)
                    ->get();

                $supplierPoCount = 0;
                foreach ($incomingPos as $po) {
                    if (! $po instanceof PurchaseTransaction) {
                        continue;
                    }
                    $supplierStatus = (string) ($po->supplier_progress['supplier_status'] ?? '');
                    if ($supplierStatus !== '' && $supplierStatus !== 'Menunggu Konfirmasi') {
                        continue;
                    }
                    $items[] = [
                        'id' => "sup-po-{$po->id}",
                        'role' => 'SUPPLIER',
                        'category' => 'purchase',
                        'title' => "PO Baru Masuk: {$po->purchase_code}",
                        'message' => 'Pesanan pembelian dari Finance CV Alpharo menunggu konfirmasi ketersediaan dan pengiriman.',
                        'link' => '/supplier/portal',
                        'time' => $this->formatTime($po->updated_at),
                        'sortAt' => optional($po->updated_at)->toIso8601String() ?? '',
                    ];
                    if (++$supplierPoCount >= 20) {
                        break;
                    }
                }
            }
        }

        return $items;
    }

    private function formatTime(mixed $timestamp): string
    {
        if (! $timestamp) {
            return '-';
        }

        return Carbon::parse($timestamp)->timezone('Asia/Jakarta')->format('d M Y, H:i').' WIB';
    }
}
