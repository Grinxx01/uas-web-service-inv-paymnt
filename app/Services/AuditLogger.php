<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\SystemClient;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuditLogger
{
    /**
     * @param  array<string, mixed>|null  $metadata
     */
    public function log(
        string $action,
        string $description,
        ?Model $subject = null,
        ?array $metadata = [],
        ?string $actorType = null,
        ?int $actorId = null,
        ?string $actorName = null,
    ): AuditLog {
        $request = app()->bound('request') ? app('request') : null;
        $ip = $request instanceof Request ? $request->ip() : null;
        $client = $request instanceof Request ? $request->attributes->get('system_client') : null;

        if ($actorType === null) {
            $user = Auth::user();

            if ($user !== null) {
                $actorType = 'user';
                $actorId = $user->id;
                $actorName = $user->name;
            } elseif ($client instanceof SystemClient) {
                $actorType = 'system_client';
                $actorId = $client->id;
                $actorName = $client->name;
            } else {
                $actorType = 'system';
                $actorName = 'Sistem';
            }
        }

        return AuditLog::query()->create([
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'actor_name' => $actorName,
            'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'description' => $description,
            'metadata' => empty($metadata) ? null : $metadata,
            'ip_address' => $ip,
        ]);
    }
}
