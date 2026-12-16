<?php

namespace Tests\Concerns;

use App\Models\Customer;
use App\Models\InvoicePayment;
use App\Models\SalesOrder;
use App\Models\SpjProject;
use App\Models\User;

trait CreatesPaidSpjOrder
{
    protected function linkPaidSpjOrder(SpjProject $project, User $actor): SalesOrder
    {
        $customer = Customer::factory()->create(['name' => $project->customer_name]);
        $number = 'ORD-'.$project->project_id;
        $invoice = 'INV-'.$project->project_id;
        $amount = (int) $project->project_value;
        $order = new SalesOrder(['order_number' => $number, 'created_by' => $actor->id, 'customer_id' => $customer->id,
            'details' => ['projectId' => $project->project_id, 'clientName' => $project->customer_name],
            'items' => $project->items ?? [], 'grand_total' => $amount, 'tax' => 0, 'subtotal' => $amount, 'history' => []]);
        $order->forceFill(['submitted_at' => now(), 'approved_by' => $actor->id,
            'approved_at' => now(), 'status' => 'Lunas',
            'invoice' => ['invoiceNumber' => $invoice, 'status' => 'Lunas', 'totalAmount' => $amount,
                'paidAmount' => $amount, 'remainingAmount' => 0]])->save();
        InvoicePayment::create(['sales_order_id' => $order->id, 'customer_id' => $customer->id, 'invoice_number' => $invoice,
            'provider_order_id' => 'DEMO-'.$number, 'payment_method' => 'QRIS', 'payment_channel' => 'qris',
            'status' => 'paid', 'amount' => $amount, 'verified_at' => now(), 'paid_at' => now()]);
        $project->update(['metadata' => [...($project->metadata ?? []), 'source_order_number' => $number],
            'invoice_value' => $amount, 'invoice_paid' => $amount, 'finance_status' => 'LUNAS']);

        return $order;
    }
}
