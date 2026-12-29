<?php

declare(strict_types=1);

namespace App\Jobs\Product;

use Laravel\Scout\Jobs\MakeSearchable;

/**
 * Leaves out products that were taken off the website after this was queued, so a late
 * retry does not put them back in the index.
 */
class MakeProductsSearchable extends MakeSearchable
{
    #[\Override]
    public function handle(): void
    {
        $this->models = $this->models->filter->shouldBeSearchable()->values();

        parent::handle();
    }
}
