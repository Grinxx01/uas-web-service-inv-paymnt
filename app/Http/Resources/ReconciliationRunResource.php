<?php

namespace App\Http\Resources;

use App\Models\ReconciliationRun;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ReconciliationRun
 */
class ReconciliationRunResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'period_start' => $this->period_start?->toDateString(),
            'period_end' => $this->period_end?->toDateString(),
            'status' => $this->status,
            'summary' => $this->summary ?? [],
            'discrepancies' => $this->discrepancies ?? [],
            'repaired_count' => $this->repaired_count,
            'run_by' => $this->run_by,
            'runner' => $this->whenLoaded('runner', fn () => $this->runner ? [
                'id' => $this->runner->id,
                'name' => $this->runner->name,
                'role' => $this->runner->role->value,
            ] : null),
            'started_at' => $this->started_at?->toIso8601String(),
            'finished_at' => $this->finished_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
