<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AttendanceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'date' => $this->date instanceof \DateTimeInterface ? $this->date->format('Y-m-d') : substr((string) $this->date, 0, 10),
            'status' => $this->status,
            'time_in' => $this->time_in ? ampm($this->time_in) : null,
            'remarks' => $this->remarks,
        ];
    }
}
