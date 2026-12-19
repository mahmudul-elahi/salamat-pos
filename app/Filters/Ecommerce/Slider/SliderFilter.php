<?php

namespace App\Filters\Ecommerce\Slider;

use App\Filters\Landlord\Common\NameFilter;
use Illuminate\Database\Eloquent\Builder;

class SliderFilter extends NameFilter
{
    /**
     * Sliders have no name column, so search matches the heading instead.
     */
    #[\Override]
    public function search($search = null)
    {
        return $this->builder->when($search, fn (Builder $builder) => $builder->where('heading', 'LIKE', "%$search%"));
    }
}
