<?php

declare(strict_types=1);

namespace App\Http\Resources\Rules;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DndClassFeatureResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->class_feature_id,
            'name' => $this->feature_name,
            'level' => $this->class_level,
            'description' => $this->description,
        ];
    }
}
