<?php

namespace App\Filters\Landlord\Product;

use App\Filters\BaseFilter;
use App\Filters\Common\Traits\ProductNameSearchTrait;
use App\Filters\Landlord\Traits\CategoryFilterTrait;
use Illuminate\Database\Eloquent\Builder;

class ProductFilter extends BaseFilter
{
    use CategoryFilterTrait, ProductNameSearchTrait;

    public function unit($ids = null): void
    {
        $unit = explode(',', $ids);

        $this->builder->when($ids, fn (Builder $query) => $query->whereHas('unit', fn (Builder $query) => $query->whereIn('unit_id', $unit)));
    }

    public function brand($ids = null): void
    {
        $brand = explode(',', $ids);

        $this->builder->when($ids, fn (Builder $query) => $query->whereHas('brand', fn (Builder $query) => $query->whereIn('brand_id', $brand)));
    }
}
