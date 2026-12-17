<?php

namespace App\Http\Resources;

use App\Models\Product;
use App\Models\Tenant;
use App\Services\CacheService;
use App\Services\MediaService;
use App\Services\PricingService;
use App\Services\StockService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StoreProductResource extends BaseResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        $pricingService = PricingService::instance();

        $originalPrice = null;
        $price = null;
        $discountPercent = null;
        $hasDiscount = null;
        $qty = null;
        $inStock = null;
        $inCart = null;

        $decimals = $this->moneyDecimals();

        if ($this->type == Product::$TYPE_BASIC) {
            $hasDiscount = $pricingService->hasDiscount($this->resource);
            $originalPrice = number_format($pricingService->getOriginalPrice($this->resource), $decimals, '.', '');
            $price = number_format($pricingService->getRetailPrice($this->resource), $decimals, '.', '');
            $inCart = $this->itemInCart($this->resource, null);

            $tenant = get_tenant();

            if (! $tenant?->store_enable_stock_tracking) {
                $inStock = true;
                $qty = 100;
            } else {
                $qty = StockService::instance()->getAvailableStock($this->resource);
                $inStock = $qty > 0;
            }
        }

        if ($this->type == Product::$TYPE_VARIANTS) {
            $price = $this->currentVariantPriceRange($decimals);
        }

        if ($hasDiscount and is_number($originalPrice) and is_number($price)) {
            $discountPercent = (int)number_format(percent($originalPrice - $price, $originalPrice), 0);
        }

        return [
            'id' => $this->id,
            'type' => $this->type,
            'images' => MediaService::mediaUrls($this->getMedia('images'), false, false),
            'variantsImages' => $this->getVariantsImages($this->resource),
            'updateVariantImageEverySeconds' => 3,
            'name' => $this->name,
            'sku' => $this->sku,
            'categoryId' => $this->category_id,
            'description' => $this->description,
            'calories' => $this->calories,
            'currency' => $this->currencyCode(),
            'tax' => $pricingService->getTaxAmount($this->resource, is_number($price) ? $price : 0, 1),
            'hasDiscount' => $hasDiscount,
            'discountPercent' => $discountPercent,
            'originalPrice' => $originalPrice,
            'price' => $price,
            'qty' => $qty,
            'inCart' => $inCart,
            'inStock' => is_bool($inStock) ? $inStock : null,
            'outOfStock' => is_bool($inStock) ? !$inStock : null,
            'extras' => StoreProductExtraResource::collection($this->extras),
            'variantsOptions' => StoreProductVariantOptionResource::collection($this->variantOptions),
            // Full variant rows (price/image/option ids) so the storefront can
            // switch media + pricing instantly without waiting on get-variant-info.
            'variants' => $this->type == Product::$TYPE_VARIANTS
                ? $this->variants->map(function ($variant) use ($pricingService, $decimals) {
                    $originalPrice = number_format($pricingService->getOriginalPrice($variant), $decimals, '.', '');
                    $retailPrice = number_format($pricingService->getRetailPrice($variant), $decimals, '.', '');

                    return [
                        'id' => $variant->id,
                        'name' => $variant->name,
                        'image' => MediaService::mediaUrls($variant->getMedia('images'), true, false),
                        'originalPrice' => $originalPrice,
                        'price' => $retailPrice,
                        'hasDiscount' => $pricingService->hasDiscount($variant),
                        'variant_library_options_ids' => $variant->variant_library_options_ids ?? [],
                    ];
                })->values()
                : [],
        ];
    }

    protected function itemInCart(Product $product, $product_variant_id = null): bool
    {
        if ($product_variant_id == null) {
            return collect($this->getCart()['items'] ?? [])->filter(fn($item) => $item['productId'] == $product->id)->first() != null;
        }

        return collect($this->getCart()['items'] ?? [])->filter(fn($item) => $item['productId'] == $product->id and $item['productVariantId'] == $product_variant_id)->first() != null;
    }

    protected function getCart(): array
    {
        static $cart = null;

        if ($cart !== null) {
            return $cart;
        }

        $uuid = \request()->header('Store-UUID');

        return $cart = CacheService::instance()->get("cart@$uuid", [
            "subTotal" => 0.0,
            "subTotalFormatted" => "0.0 SAR",
            'tax' => 0,
            'taxFormatted' => "0.0 SAR",
            "items" => []
        ]);
    }

    protected function moneyDecimals(): int
    {
        static $decimals = null;

        if ($decimals === null) {
            $decimals = currency_decimals();
        }

        return $decimals;
    }

    protected function currencyCode(): ?string
    {
        static $currency = false;

        if ($currency === false) {
            $currency = main_currency_iso_code();
        }

        return $currency;
    }

    protected function currentVariantPriceRange(int $decimals): string
    {
        $prices = $this->variants
            ->map(fn ($variant) => $variant->lastPrice?->price)
            ->filter(fn ($price) => is_numeric($price));

        if ($prices->isEmpty()) {
            return '-';
        }

        $min = number_format((float) $prices->min(), $decimals, '.', ',');
        $max = number_format((float) $prices->max(), $decimals, '.', ',');

        return $min.' - '.$max;
    }

    protected function getVariantsImages(Product $product): array
    {
        $urls = [];
        foreach ($product->variants as $variant) {
            $urls = array_merge($urls, MediaService::mediaUrls($variant->getMedia('images'), false, false));
        }
        return $urls;
    }
}
