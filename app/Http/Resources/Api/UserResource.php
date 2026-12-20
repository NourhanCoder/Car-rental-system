<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'        => $this->id,
            'full_name' => $this->full_name,
            'user_name' => $this->user_name,
            'email'     => $this->email,
            'phone'     => $this->phone,
            'address'   => $this->address,
            'image'     => $this->image ? asset('storage/' . $this->image) : null,
            'role'      => $this->is_admin ? 'admin' : 'user',
        ];
    }
}
