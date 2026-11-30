<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ScheduleSlotResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'day_of_week' => (int) $this->day_of_week, // 1 = Monday … 7 = Sunday
            'starts_at' => substr((string) $this->starts_at, 0, 5),
            'ends_at' => substr((string) $this->ends_at, 0, 5),
            'time' => ampm($this->starts_at).' – '.ampm($this->ends_at),
            'subject' => $this->classSubject?->subject?->name,
            'teacher' => $this->classSubject?->teacher?->name,
            'room' => $this->room,
        ];
    }
}
