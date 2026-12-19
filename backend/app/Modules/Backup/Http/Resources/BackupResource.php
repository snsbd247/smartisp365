<?php

namespace App\Modules\Backup\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Modules\Backup\Models\Backup */
class BackupResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'is_full' => $this->is_full,
            'trigger' => $this->trigger,
            'file_name' => $this->file_name,
            'size_bytes' => $this->size_bytes,
            'sha256' => $this->sha256,
            'status' => $this->status,
            'error' => $this->error,
            'upload_error' => $this->upload_error,
            'has_local' => $this->localFile() !== null,
            'on_drive' => $this->onDrive(),
            'created_by' => $this->creator?->name,
            'started_at' => $this->started_at->toIso8601String(),
            'finished_at' => $this->finished_at?->toIso8601String(),
        ];
    }
}
