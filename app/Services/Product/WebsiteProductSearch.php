<?php

declare(strict_types=1);

namespace App\Services\Product;

use App\Models\Pos\Product\Product;
use App\Support\ProductSearchText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Meilisearch\Exceptions\ExceptionInterface as MeilisearchException;

/**
 * Searches products the way tekzo.com.bd does, so staff and customers see the same products
 * in the same order.
 *
 * Keep the steps identical to ProductRepository::searchIds() in tekzo-api, and copy
 * ProductSearchText and ProductSearchVocabulary from there when they change.
 */
class WebsiteProductSearch
{
    /** Meilisearch returns at most this many matches (its default maxTotalHits). */
    private const int MAX_MATCHES = 1000;

    private const int MAX_PARTIAL_MATCHES = 48;

    /** Index attributes that say what a product is, unlike its headline and description. */
    private const array PRODUCT_ATTRIBUTES = ['keywords', 'name', 'name_words', 'joined_words', 'joined_models', 'category', 'brand'];

    /** Categories listed before accessories when a search names only a phone brand or type. */
    private const array PHONE_CATEGORIES = ['Smart Phones', 'Galaxy', 'iPhone', 'Pixel'];

    /** Words in some phone names ("Moto G Power") that customers type for other products. */
    private const array NOT_PHONE_SEARCHES = ['power', 'air'];

    /**
     * Ids of the matching products, most relevant first. Empty when nothing matches or the
     * index cannot be searched.
     *
     * @return list<int>
     */
    public function ids(string $query): array
    {
        try {
            return $this->matches($query)
                ->map(fn (mixed $id): int => (int) $id)
                ->unique()
                ->take(self::MAX_MATCHES)
                ->values()
                ->all();
        } catch (MeilisearchException $exception) {
            Log::warning('Meilisearch: product search failed, searching the database instead', ['error' => $exception->getMessage()]);

            return [];
        }
    }

    /**
     * Phones for "samsung" or "mobile", then products whose name, category or brand matches,
     * then those only described that way.
     *
     * @return Collection<int, mixed>
     */
    private function matches(string $query): Collection
    {
        $usedQuery = ProductSearchText::usedDeviceQuery($query);

        if ($usedQuery !== null) {
            $used = $this->usedDevices($usedQuery);

            if ($used->isNotEmpty()) {
                return $used;
            }

            $query = $usedQuery === '' ? $query : $usedQuery;
        }

        $products = $this->productMatches($query);
        $described = $this->fullMatches($query);

        if ($products->isEmpty() && $described->isEmpty()) {
            return $this->indexIds(ProductSearchText::normalize($query), ['matchingStrategy' => 'last'], self::MAX_PARTIAL_MATCHES);
        }

        return $products->concat($described);
    }

    /**
     * Products with an unsold used unit that match the rest of the search; all of them,
     * newest first, when nothing else was typed.
     *
     * @return Collection<int, mixed>
     */
    private function usedDevices(string $query): Collection
    {
        $ids = Product::query()
            ->whereHas('preOwneds', fn (Builder $unit) => $unit->where('is_sold', false))
            ->orderByDesc('id')
            ->pluck('id');

        return $query === '' || $ids->isEmpty() ? $ids : $this->productMatches($query)->intersect($ids);
    }

    /**
     * Products with every word in their name, category or brand, phones first.
     *
     * @return Collection<int, mixed>
     */
    private function productMatches(string $query): Collection
    {
        foreach (ProductSearchText::readings($query) as $reading) {
            $matches = $this->indexIds($reading, ['matchingStrategy' => 'all', 'attributesToSearchOn' => self::PRODUCT_ATTRIBUTES]);

            if ($matches->isNotEmpty()) {
                return $this->phones($reading)->concat($matches);
            }
        }

        return collect();
    }

    /**
     * Products with every word anywhere, descriptions included, in the first reading of the
     * query that finds any.
     *
     * @return Collection<int, mixed>
     */
    private function fullMatches(string $query): Collection
    {
        foreach (ProductSearchText::readings($query) as $reading) {
            $matches = $this->indexIds($reading, ['matchingStrategy' => 'all']);

            if ($matches->isNotEmpty()) {
                return $matches;
            }
        }

        return collect();
    }

    /**
     * Phones with every word of the query in their name, brand or category. Empty for
     * "samsung charger", as no phone matches both words.
     *
     * @return Collection<int, mixed>
     */
    private function phones(string $query): Collection
    {
        if (in_array(mb_strtolower(trim($query)), self::NOT_PHONE_SEARCHES, true)) {
            return collect();
        }

        return $this->indexIds($query, [
            'matchingStrategy' => 'all',
            'attributesToSearchOn' => self::PRODUCT_ATTRIBUTES,
            'filter' => 'category IN '.json_encode(self::PHONE_CATEGORIES),
            'sort' => ['id:desc'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $searchOptions
     * @return Collection<int, mixed>
     */
    private function indexIds(string $query, array $searchOptions, int $limit = self::MAX_MATCHES): Collection
    {
        return Product::search($query, fn ($meilisearch, string $query, array $options) => $meilisearch->search($query, [...$options, ...$searchOptions, 'attributesToRetrieve' => ['id']]))
            ->within(config('scout.website_products_index'))
            ->take($limit)
            ->keys();
    }
}
