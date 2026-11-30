<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Minimum fields only (RA 10173): no birthdate, address or contact data. */
class StudentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $e = $this->currentEnrollment();

        return ['id' => $this->id, 'student_no' => $this->student_no, 'name' => $this->full_name, 'section' => $e?->section?->name];
    }
}
