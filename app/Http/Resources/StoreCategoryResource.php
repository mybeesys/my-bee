<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StoreCategoryResource extends BaseResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        $hide = $request->input('hide', []);

        if (is_string($hide)) {
            $hide = array_map('trim', explode(',', $hide));
        }

        $skipProducts = is_array($hide) && in_array('products', $hide, true);

        $payload = [
            'id' => $this->id,
            'name' => $this->name,
            'productsCount' => $skipProducts
                ? (int) ($this->products_count ?? 0)
                : $this->products->count(),
        ];

        if (! $skipProducts) {
            $payload['products'] = StoreProductResource::collection($this->products);
        }

        return $this->filterFields($payload);
    }
}
