<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SalesOrderShipment;
use App\Services\WarehouseShipmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WarehouseShipmentController extends Controller
{
    public function __construct(
        private WarehouseShipmentService $shipments,
    ) {}

    public function index(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->shipments->list(),
        ]);
    }

    public function ship(Request $request, string $order): JsonResponse
    {
        $validated = $request->validate([
            'driver_name' => ['nullable', 'string', 'max:120'],
            'destination_address' => ['nullable', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['sometimes', 'array', 'min:1', 'max:200'],
            'items.*.sku' => ['required_with:items', 'string', 'max:80'],
            'items.*.qty' => ['required_with:items', 'integer', 'min:0', 'max:100000'],
        ]);

        $shipment = $this->shipments->ship($order, $validated, $request->user());

        return response()->json([
            'success' => true,
            'message' => "Pengiriman pesanan {$shipment['order_number']} berhasil dicatat.",
            'data' => $shipment,
        ], 201);
    }

    public function updateStatus(Request $request, string $shipment): JsonResponse
    {
        $updated = $this->shipments->markArrived($shipment, $request->user());

        return response()->json([
            'success' => true,
            'message' => "Status pengiriman {$updated['shipment_number']} diperbarui menjadi Tiba di Lokasi.",
            'data' => $updated,
        ]);
    }

    public function receiptPhoto(string $shipment): StreamedResponse
    {
        $record = SalesOrderShipment::query()
            ->when(ctype_digit($shipment), fn ($q) => $q->whereKey((int) $shipment), fn ($q) => $q->where('shipment_number', $shipment))
            ->first();

        abort_unless($record !== null && filled($record->receipt_photo_path), 404, 'Foto bukti penerimaan tidak tersedia.');

        return $this->shipments->streamReceiptPhotoResponse($record);
    }
}
