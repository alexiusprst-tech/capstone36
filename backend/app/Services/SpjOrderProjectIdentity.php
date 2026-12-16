<?php

namespace App\Services;

use App\Models\SalesOrder;
use App\Models\SpjProject;

class SpjOrderProjectIdentity
{
    public static function resolve(SalesOrder $order, string $projectId): SpjProject
    {
        $base = SpjProject::where('project_id', $projectId)->lockForUpdate()->first();
        $source = $base?->metadata['source_order_number'] ?? null;
        if ($source === $order->order_number) {
            return $base;
        }
        if ($base) {
            $institution = static fn ($value) => preg_replace('/[^a-z0-9]/', '', str_replace('negeri', 'negri', mb_strtolower($value ?? '')));
            $names = static fn ($name, $profile) => array_filter(array_map($institution, [$name, $profile['name'] ?? '', $profile['orgFullName'] ?? '']));
            abort_unless(array_intersect(
                $names($base->customer_name, $base->metadata['customer_profile'] ?? []),
                $names($order->details['clientName'] ?? '', $order->details['customerProfile'] ?? [])
            ), 409, 'ID Proyek '.$projectId.' sudah digunakan untuk instansi lain.');
        }

        // Keep the document history attached to the same order across draft edits and retries.
        $linked = SpjProject::where('metadata->source_order_number', $order->order_number)->lockForUpdate()->first();
        if ($linked) {
            return $linked;
        }
        if (! $source) {
            return $base ?? new SpjProject(['project_id' => $projectId]);
        }

        $separateId = 'SPJ-ORD-'.$order->getKey();
        abort_if(SpjProject::where('project_id', $separateId)->exists(), 409, 'Kode berkas SPJ transaksi sudah digunakan.');

        return new SpjProject(['project_id' => $separateId]);
    }
}
