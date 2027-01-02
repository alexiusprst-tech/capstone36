<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\SalesOrder;
use App\Models\SpjProject;
use App\Models\User;

class SpjProjectFromOrder
{
    public const STANDARD_CATEGORY = 'Pengadaan Barang';

    public function sync(SalesOrder $order): ?SpjProject
    {
        $details = $order->details ?? [];
        $id = trim((string) ($details['projectId'] ?? ''));
        if ($id === '') {
            if (! $order->isPaid()) {
                return null;
            }
            $id = $order->order_number;
        }
        $project = SpjOrderProjectIdentity::resolve($order, $id);
        $customerChanged = $project->exists && trim((string) $project->customer_name) !== trim((string) ($details['clientName'] ?? ''));
        $metadata = $project->metadata ?? [];
        $metadata['source_order_number'] = $order->order_number;
        if (array_key_exists('customerProfile', $details) && (! $project->exists || $customerChanged || ($metadata['customer_profile_source'] ?? 'order') !== 'project')) {
            $metadata['customer_profile'] = $details['customerProfile'] ?? [];
            $metadata['customer_profile_source'] = 'order';
        }
        $values = ['project_name' => $details['projectName'] ?? $order->order_number, 'customer_name' => $details['clientName'] ?? $order->invoice['clientName'] ?? '', 'category' => self::STANDARD_CATEGORY, 'metadata' => $metadata,
            'items' => array_map(fn ($item) => ['code' => $item['sku'] ?? $item['code'] ?? '', 'item_name' => $item['name'] ?? $item['item_name'] ?? '', 'quantity' => $item['qty'] ?? $item['quantity'] ?? 0, 'unit' => $item['unit'] ?? '', 'price' => $item['price'] ?? $item['price_nego'] ?? $item['price_offer'] ?? 0, 'specs' => $item['specs'] ?? ''], $order->items ?? [])];
        $mapping = ['company' => 'company_name', 'marketingName' => 'marketing_name', 'namaKegiatan' => 'activity_name', 'rincianKegiatan' => 'activity_detail', 'kodeRekening' => 'account_code', 'tahunAnggaran' => 'fiscal_year', 'sumberDana' => 'funding_source', 'paguAnggaran' => 'budget_ceiling', 'tglMulai' => 'start_date', 'estimasiSelesai' => 'end_date', 'penanggungJawabNama' => 'pic_name', 'penanggungJawabJabatan' => 'pic_title', 'penanggungJawabNip' => 'pic_nip', 'kotaTandaTangan' => 'city_signature'];
        foreach ($mapping as $source => $target) {
            if (isset($details[$source])) {
                $values[$target] = $details[$source];
            }
        }
        if ($customerChanged) {
            $values['city_signature'] = $details['kotaTandaTangan'] ?? ($details['customerProfile']['letterheadCity'] ?? '');
            $values['pic_name'] = $details['penanggungJawabNama'] ?? ($details['contactPerson'] ?? ($details['customerProfile']['contactPerson'] ?? ''));
        }
        if (! empty($details['customerProfile']['code'])) {
            $values['customer_code'] = $details['customerProfile']['code'];
        }
        $values['project_value'] = $order->grand_total;
        $values['director_approval'] = $order->approved_by && $order->approved_at ? [
            'status' => 'Disetujui', 'user_id' => $order->approved_by,
            'name' => User::whereKey($order->approved_by)->value('name'), 'title' => 'Direktur',
            'date' => $order->approved_at->toIso8601String(), 'notes' => $order->approval_notes,
        ] : null;
        if ($invoice = $order->invoice) {
            $values['invoice_value'] = $invoice['totalAmount'] ?? $order->grand_total;
            $values['invoice_paid'] = $invoice['paidAmount'] ?? 0;
            $values['finance_status'] = $order->isPaid() ? 'LUNAS' : 'MENUNGGU_PEMBAYARAN';
            $values['finance_data'] = [
                'subtotal' => $invoice['subtotal'] ?? $order->subtotal,
                'tax' => $invoice['tax'] ?? $order->tax,
                'total' => $values['invoice_value'],
                'invoice_number' => $invoice['invoiceNumber'] ?? null,
                'invoice_date' => $invoice['invoiceDate'] ?? null,
                'paid_at' => $invoice['paidAt'] ?? null,
                'payment_method' => $invoice['paidMethod'] ?? null,
            ];
        }
        if (! $project->exists) {
            $values += ['project_value' => $order->grand_total, 'status' => 'DRAFT', 'warehouse_status' => 'PENDING', 'finance_status' => 'MENUNGGU_PEMBAYARAN', 'city_signature' => $details['customerProfile']['letterheadCity'] ?? ''];
        }
        $project->fill($values);
        if ($order->isPaid()) {
            $this->applyPaidDefaults($order, $project);
        }
        $project->save();
        foreach (SpjDocumentContent::TITLES as $key => $title) {
            $project->documents()->firstOrCreate(['doc_key' => $key], ['doc_order' => array_search($key, array_keys(SpjDocumentContent::TITLES), true) + 1, 'doc_name' => $title, 'status' => 'DRAFT', 'is_external' => in_array($key, ['spph', 'permintaan_penawaran', 'bukti_foto'], true)]);
        }

        if ($order->isPaid()) {
            $this->refreshDocumentCompleteness($project);
        }

        return $project;
    }

    /** Complete only missing values on the projected order or its existing archived project. */
    public function applyPaidDefaults(SalesOrder $order, SpjProject $project): void
    {
        $details = $order->details ?? [];
        if ((float) $project->budget_ceiling <= 0) {
            $budget = (float) ($details['paguAnggaran'] ?? 0);
            $project->budget_ceiling = $budget > 0 ? $budget : $order->grand_total;
        }
        if (blank($project->pic_name)) {
            $name = trim((string) ($details['penanggungJawabNama'] ?? ''))
                ?: trim((string) ($details['contactPerson'] ?? ''))
                ?: trim((string) ($details['customerProfile']['contactPerson'] ?? ''));
            $project->pic_name = $name ?: Customer::whereKey($order->customer_id)->value('contact_person');
        }
        $items = $project->items ?? [];
        foreach ($items as &$item) {
            $item['price_offer'] ??= $item['original_price'] ?? $item['price'];
            $item['price_nego'] ??= $item['nego_price'] ?? $item['price'];
        }
        unset($item);
        $project->items = $items;
    }

    public function refreshDocumentCompleteness(SpjProject $project): void
    {
        $service = app(SpjService::class);
        foreach ($project->documents()->get() as $doc) {
            $validation = $service->validateDocumentData($project, $doc->doc_key, $doc);
            $doc->fill(['is_data_complete' => $validation['is_complete'], 'missing_requirements' => $validation['missing'] ?: null]);
            if ($doc->isDirty()) {
                $doc->save();
            }
        }
    }
}
