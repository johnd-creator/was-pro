<?php

namespace App\Services;

use App\Models\FabaMovement;
use App\Models\FabaOpeningBalance;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class FabaMovementLedgerService
{
    public function syncOpeningBalance(FabaOpeningBalance $balance): FabaMovement
    {
        return FabaMovement::query()->updateOrCreate(
            [
                'reference_type' => FabaOpeningBalance::class,
                'reference_id' => $balance->id,
            ],
            [
                'transaction_date' => sprintf('%04d-%02d-01', $balance->year, $balance->month),
                'material_type' => $balance->material_type,
                'movement_type' => FabaMovement::TYPE_OPENING_BALANCE,
                'stock_effect' => FabaMovement::STOCK_EFFECT_IN,
                'quantity' => $balance->quantity,
                'unit' => FabaMovement::DEFAULT_UNIT,
                'vendor_id' => null,
                'internal_destination_id' => null,
                'purpose_id' => null,
                'document_number' => null,
                'document_date' => null,
                'attachment_path' => null,
                'period_year' => $balance->year,
                'period_month' => $balance->month,
                'approval_status' => FabaMovement::STATUS_APPROVED,
                'approved_at' => now(),
                'created_by' => $balance->set_by,
                'updated_by' => $balance->set_by,
                'note' => $balance->note,
            ],
        );
    }

    public function deleteOpeningBalanceMovement(FabaOpeningBalance $balance): void
    {
        $this->deleteReferenceMovements(FabaOpeningBalance::class, $balance->id);
    }

    public function deleteReferenceMovements(string $referenceType, string $referenceId): void
    {
        $movements = FabaMovement::query()
            ->where('reference_type', $referenceType)
            ->where('reference_id', $referenceId)->get();
        foreach ($movements as $movement) {
            app(FabaCorrectionSource::class)->assertDeletable($movement);
        }
        foreach ($movements as $movement) {
            $movement->delete();
        }
    }

    public function calculateAvailableStock(string $materialType, CarbonInterface $transactionDate, ?string $excludeMovementId = null): float
    {
        $query = FabaMovement::query()
            ->approved()
            ->where('material_type', $materialType)
            ->whereDate('transaction_date', '<=', $transactionDate->toDateString());

        if ($excludeMovementId) {
            $query->whereKeyNot($excludeMovementId);
        }

        $opening = (clone $query)->where('movement_type', FabaMovement::TYPE_OPENING_BALANCE)
            ->orderByDesc('transaction_date')->orderByDesc('created_at')->orderByDesc('id')->first();
        if ($opening) {
            $query->whereDate('transaction_date', '>=', $opening->transaction_date->toDateString());
        }
        $query->where('movement_type', '!=', FabaMovement::TYPE_OPENING_BALANCE);

        $inflow = (clone $query)
            ->where('stock_effect', FabaMovement::STOCK_EFFECT_IN)
            ->sum('quantity');

        $outflow = (clone $query)
            ->where('stock_effect', FabaMovement::STOCK_EFFECT_OUT)
            ->sum('quantity');

        return round((float) ($opening?->quantity ?? 0) + (float) $inflow - (float) $outflow, 2);
    }

    /**
     * @return \Illuminate\Support\Collection<int, \App\Models\FabaMovement>
     */
    public function findPotentialDuplicates(array $attributes, ?string $excludeMovementId = null): Collection
    {
        $query = FabaMovement::query()
            ->where('material_type', $attributes['material_type'])
            ->where('movement_type', $attributes['movement_type'])
            ->whereDate('transaction_date', $attributes['transaction_date'])
            ->where('quantity', $attributes['quantity']);

        if (array_key_exists('vendor_id', $attributes)) {
            $query->where('vendor_id', $attributes['vendor_id']);
        }

        if (array_key_exists('internal_destination_id', $attributes)) {
            $query->where('internal_destination_id', $attributes['internal_destination_id']);
        }

        if (array_key_exists('document_number', $attributes)) {
            $query->where('document_number', $attributes['document_number']);
        }

        if (array_key_exists('document_date', $attributes)) {
            $query->where('document_date', $attributes['document_date']);
        }

        if ($excludeMovementId) {
            $query->whereKeyNot($excludeMovementId);
        }

        return $query->get();
    }

    /**
     * Build potential duplicate warnings in memory for an already-loaded
     * collection of movements (zero extra queries).
     *
     * @param  \Illuminate\Support\Collection<int, \App\Models\FabaMovement>  $movements
     * @return array<string, array<string, mixed>|null>
     */
    public function buildDuplicateWarningsForCollection(Collection $movements, bool $includeUtilizationFields = false): array
    {
        $buckets = [];

        foreach ($movements as $movement) {
            $key = $this->duplicateSignatureKey($movement, $includeUtilizationFields);
            $buckets[$key][] = (string) $movement->id;
        }

        $warnings = [];

        foreach ($movements as $movement) {
            $id = (string) $movement->id;
            $key = $this->duplicateSignatureKey($movement, $includeUtilizationFields);
            $duplicateIds = array_values(array_filter($buckets[$key] ?? [], fn (string $candidate): bool => $candidate !== $id));

            if ($duplicateIds === []) {
                $warnings[$id] = null;

                continue;
            }

            $count = count($duplicateIds);
            $warnings[$id] = [
                'count' => $count,
                'message' => sprintf(
                    'Ditemukan %d transaksi lain dengan pola serupa. Mohon review untuk memastikan tidak terjadi input ganda.',
                    $count,
                ),
                'duplicate_ids' => $duplicateIds,
            ];
        }

        return $warnings;
    }

    protected function duplicateSignatureKey(FabaMovement $movement, bool $includeUtilizationFields): string
    {
        $parts = [
            (string) $movement->material_type,
            (string) $movement->movement_type,
            $movement->transaction_date->format('Y-m-d'),
            number_format(round((float) $movement->quantity, 2), 2, '.', ''),
        ];

        if ($includeUtilizationFields) {
            $parts[] = $movement->vendor_id === null ? '__null__' : (string) $movement->vendor_id;
            $parts[] = $movement->internal_destination_id === null ? '__null__' : (string) $movement->internal_destination_id;
            $parts[] = $movement->document_number === null ? '__null__' : (string) $movement->document_number;
            $parts[] = $movement->document_date === null ? '__null__' : $movement->document_date->format('Y-m-d');
        }

        return implode('|', $parts);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getPotentialDuplicateWarning(array $attributes, ?string $excludeMovementId = null): ?array
    {
        $duplicates = $this->findPotentialDuplicates($attributes, $excludeMovementId);

        if ($duplicates->isEmpty()) {
            return null;
        }

        return [
            'count' => $duplicates->count(),
            'message' => sprintf(
                'Ditemukan %d transaksi lain dengan pola serupa. Mohon review untuk memastikan tidak terjadi input ganda.',
                $duplicates->count(),
            ),
            'duplicate_ids' => $duplicates
                ->pluck('id')
                ->map(fn ($id): string => (string) $id)
                ->values()
                ->all(),
        ];
    }
}
