<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\InvoicePaymentProof;
use App\Models\PurchaseTransaction;
use App\Models\SalesOrder;
use App\Models\SalesOrderShipment;
use App\Models\Supplier;
use App\Models\User;
use App\Models\WarehouseRequest;
use App\Services\SpjReadiness;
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
                ->where('status', 'Draft')
                ->where('details->source', 'public_portal')
                ->latest('updated_at')
                ->limit(20)
                ->get();

            foreach ($clientSubmitted as $order) {
                if (! empty($order->details['stockReservedByMarketing'])) {
                    continue;
                }
                $client = (string) ($order->details['clientName'] ?? 'Client Rekanan');
                $items[] = [
                    'id' => "mkt-client-{$order->id}-v{$order->version}",
                    'role' => 'MARKETING',
                    'category' => 'order',
                    'title' => "Pengajuan Baru dari {$client}",
                    'message' => "Pesanan {$order->order_number} diajukan melalui Portal Publik dan perlu ditinjau Marketing.",
                    'link' => '/marketing/orders',
                    'time' => $this->formatTime($order->updated_at),
                    'sortAt' => optional($order->updated_at)->toIso8601String() ?? '',
                ];
            }

            $remindedOrders = SalesOrder::query()
                ->where('status', 'Menunggu Pembayaran')
                ->whereNotNull('details->lastPaymentReminderAt')
                ->latest('updated_at')
                ->limit(20)
                ->get();

            foreach ($remindedOrders as $order) {
                if ($order->isPaid()) {
                    continue;
                }
                $reminderAt = (string) ($order->details['lastPaymentReminderAt'] ?? '');
                $client = (string) ($order->details['clientName'] ?? 'Customer');
                $note = (string) ($order->details['lastPaymentReminderNote'] ?? "Tindak lanjuti penagihan pesanan {$client}.");
                $items[] = [
                    'id' => "mkt-pay-remind-{$order->id}-".substr(md5($reminderAt), 0, 8),
                    'role' => 'MARKETING',
                    'category' => 'payment',
                    'title' => "Pengingat Tagihan {$order->order_number}",
                    'message' => $note,
                    'link' => '/marketing/orders',
                    'time' => $this->formatTime($reminderAt ?: $order->updated_at),
                    'sortAt' => $reminderAt ?: (optional($order->updated_at)->toIso8601String() ?? ''),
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
                ->whereNotIn('status', ['DIBATALKAN', 'CANCELLED'])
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

            if (Schema::hasTable('invoice_payment_proofs')) {
                $pendingCustomerProofs = InvoicePaymentProof::query()
                    ->with('payment.order:id,order_number,details')
                    ->where('status', 'pending')
                    ->latest('id')
                    ->limit(20)
                    ->get();

                foreach ($pendingCustomerProofs as $proof) {
                    $order = $proof->payment?->order;
                    $orderNumber = $order?->order_number ?? ($proof->payment?->invoice_number ?? 'Invoice');
                    $client = (string) ($order?->details['clientName'] ?? 'Customer');
                    $items[] = [
                        'id' => "fin-cust-proof-{$proof->id}",
                        'role' => 'FINANCE',
                        'category' => 'payment',
                        'title' => "Verifikasi Bukti Bayar {$orderNumber}",
                        'message' => "{$client} mengunggah bukti pembayaran yang menunggu pemeriksaan Finance.",
                        'link' => '/finance/payments',
                        'time' => $this->formatTime($proof->created_at),
                        'sortAt' => optional($proof->created_at)->toIso8601String() ?? '',
                    ];
                }
            }

            $followupPos = PurchaseTransaction::query()
                ->whereNotIn('status', ['DITERIMA_GUDANG', 'DIBATALKAN', 'CANCELLED'])
                ->where(function ($q) {
                    $q->where('status', 'PERLU_TINDAK_LANJUT')
                        ->orWhere('pending_followup', true);
                })
                ->latest('updated_at')
                ->limit(20)
                ->get();

            foreach ($followupPos as $po) {
                $supplierStatus = (string) ($po->supplier_progress['supplier_status'] ?? 'Perlu tindak lanjut');
                $supplierLabel = $po->default_supplier ?: 'Supplier';
                $items[] = [
                    'id' => "fin-po-followup-{$po->id}-v{$po->progress_version}",
                    'role' => 'FINANCE',
                    'category' => 'procurement',
                    'title' => "Tindak Lanjut PO {$po->purchase_code}",
                    'message' => "PO {$supplierLabel} berstatus {$supplierStatus} dan menunggu tindak lanjut Finance.",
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
                    'link' => '/warehouse/fulfillment?tab=inbound',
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

            $readyShipQuery = SpjReadiness::paidOrders()
                ->when(
                    Schema::hasTable('sales_order_shipments'),
                    fn ($q) => $q->whereNotIn('id', SalesOrderShipment::query()->select('sales_order_id'))
                )
                ->when(
                    Schema::hasTable('spj_ready_bundles'),
                    fn ($q) => $q->whereIn('id', DB::table('spj_ready_bundles')->select('sales_order_id'))
                );

            $readyShipOrders = Schema::hasTable('spj_ready_bundles')
                ? $readyShipQuery->latest('updated_at')->limit(20)->get()
                : collect();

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
            $paidOrders = SpjReadiness::paidOrders()
                ->when(
                    Schema::hasTable('sales_order_shipments'),
                    fn ($q) => $q->whereNotIn('id', SalesOrderShipment::query()->select('sales_order_id'))
                )
                ->when(
                    Schema::hasTable('spj_ready_bundles'),
                    fn ($q) => $q->whereNotIn('id', DB::table('spj_ready_bundles')->select('sales_order_id'))
                )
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
            $supplier = Supplier::resolveForUser($user);
            if ($supplier) {
                $incomingPos = PurchaseTransaction::query()
                    ->where(function ($q) use ($supplier) {
                        $q->where('supplier_id', $supplier->id)
                            ->orWhere(function ($q2) use ($supplier) {
                                $q2->whereNull('supplier_id')->where('default_supplier', $supplier->name);
                            });
                    })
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
