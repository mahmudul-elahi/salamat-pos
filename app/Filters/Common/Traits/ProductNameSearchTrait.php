<?php

namespace App\Filters\Common\Traits;

use App\Models\Pos\Product\Product;
use Illuminate\Database\Eloquent\Builder;

trait ProductNameSearchTrait
{
    /**
     * Find products whose name contains every searched word. When no product does,
     * fall back to products containing some of the words, the closest match first.
     *
     * The fallback only applies to product lists. Reports built on other models
     * keep the strict match, so their figures never include unrelated products.
     */
    public function search($search = null): void
    {
        $words = $this->searchWords((string) $search);

        if ($words === []) {
            return;
        }

        $matchesEveryWord = function (Builder $query) use ($words): void {
            foreach ($words as $word) {
                $query->where('product_name', 'LIKE', "%{$word}%");
            }
        };

        if (! $this->builder->getModel() instanceof Product || Product::query()->where($matchesEveryWord)->exists()) {
            $this->builder->where($matchesEveryWord);

            return;
        }

        $this->searchClosestProducts($words);
    }

    /**
     * @param  non-empty-list<string>  $words
     */
    private function searchClosestProducts(array $words): void
    {
        // Words like "in" or "4" are part of most names, so they only affect the order.
        $distinctiveWords = array_filter($words, fn (string $word): bool => mb_strlen($word) >= 3) ?: $words;

        $this->builder
            ->where(function (Builder $query) use ($distinctiveWords): void {
                foreach ($distinctiveWords as $word) {
                    $query->orWhere('product_name', 'LIKE', "%{$word}%");
                }
            })
            ->orderByRaw(
                implode(' + ', array_fill(0, count($words), '(CASE WHEN product_name LIKE ? THEN 1 ELSE 0 END)')).' DESC',
                array_map(fn (string $word): string => "%{$word}%", $words),
            );
    }

    /**
     * "Blending Master (OBL-581A)" → ["Blending", "Master", "OBL-581A"]
     *
     * @return list<string>
     */
    private function searchWords(string $search): array
    {
        $words = array_map(
            fn (string $word): string => trim($word, '()[]{},.;:"\'|/-'),
            preg_split('/\s+/', $search) ?: [],
        );

        return array_values(array_unique(array_filter($words, fn (string $word): bool => $word !== '')));
    }
}
