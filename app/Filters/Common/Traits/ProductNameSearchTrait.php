<?php

namespace App\Filters\Common\Traits;

use App\Models\Pos\Product\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

trait ProductNameSearchTrait
{
    /** What people add or leave out when they write a name */
    private const array SPACING = [' ', '-', '_', '/', '(', ')'];

    private const int LONG_WORD = 5;

    /**
     * Find products whose name contains every searched word, however it is spaced:
     * "PureLoop" finds "Pure Loop". When no product does, fall back to products
     * containing some of the words. The closest match comes first.
     *
     * This only applies to product lists. Reports built on other models keep the
     * strict match, so their figures never include unrelated products.
     */
    public function search($search = null): void
    {
        $words = $this->searchWords((string) $search);

        if ($words === []) {
            return;
        }

        if (! $this->builder->getModel() instanceof Product) {
            $this->builder->where(function (Builder $query) use ($words): void {
                foreach ($words as $word) {
                    $query->where('product_name', 'LIKE', "%{$word}%");
                }
            });

            return;
        }

        $matchesEveryWord = function (Builder $query) use ($words): void {
            foreach ($words as $word) {
                $query->whereRaw(...$this->nameHasWord($word));
            }
        };

        if (Product::query()->where($matchesEveryWord)->exists()) {
            $this->builder->where($matchesEveryWord);
            $this->orderByClosestName($words);

            return;
        }

        $this->searchClosestProducts($words);
    }

    /**
     * The exact name first, then names with the words next to each other, in the searched order.
     *
     * @param  non-empty-list<string>  $words
     */
    private function orderByClosestName(array $words): void
    {
        $phrase = $this->withoutSpacing(implode('', $words));
        $spaced = $this->spaced(implode(' ', $words));
        $name = $this->nameWithoutSpacing();

        $this->builder->orderByRaw(
            "CASE WHEN {$name} = ? THEN 0 WHEN {$this->spacedName()} LIKE ? THEN 1 WHEN {$name} LIKE ? THEN 2 ELSE 3 END",
            [$phrase, "% {$spaced} %", "%{$phrase}%"],
        );
    }

    /**
     * @param  non-empty-list<string>  $words
     */
    private function searchClosestProducts(array $words): void
    {
        $matches = array_map($this->nameHasWord(...), $words);
        // Words like "in" or "4" are part of most names, so they only affect the order.
        $distinctiveWords = array_filter($words, fn (string $word): bool => mb_strlen($word) >= 3) ?: $words;

        $this->builder
            ->where(function (Builder $query) use ($distinctiveWords): void {
                foreach ($distinctiveWords as $word) {
                    $query->orWhereRaw(...$this->nameHasWord($word));
                }
            })
            ->orderByRaw(
                implode(' + ', array_map(fn (array $match): string => "(CASE WHEN {$match[0]} THEN 1 ELSE 0 END)", $matches)).' DESC',
                array_merge(...array_column($matches, 1)),
            );
    }

    /**
     * Whether the name has this word, also when the name spaces it differently.
     *
     * @return array{string, list<string>}
     */
    private function nameHasWord(string $word): array
    {
        $conditions = ['product_name LIKE ?'];
        $bindings = ["%{$word}%"];
        $joined = $this->withoutSpacing($word);

        if (mb_strlen($joined) >= self::LONG_WORD) {
            $conditions[] = "{$this->nameWithoutSpacing()} LIKE ?";
            $bindings[] = "%{$joined}%";
        } else {
            // Without its spaces "Buds 3" contains "S3", so a short word has to fill whole words: "GT3" finds "GT 3".
            foreach ($this->waysToSpace($joined) as $spaced) {
                $conditions[] = "{$this->spacedName()} LIKE ?";
                $bindings[] = "% {$spaced} %";
            }
        }

        return ['('.implode(' OR ', $conditions).')', $bindings];
    }

    /**
     * "GT3" → ["G T3", "GT 3", "G T 3"]
     *
     * @return list<string>
     */
    private function waysToSpace(string $word): array
    {
        $ways = [''];

        foreach (mb_str_split($word) as $letter) {
            $ways = array_merge(...array_map(
                fn (string $way): array => $way === '' ? [$letter] : [$way.$letter, "{$way} {$letter}"],
                $ways,
            ));
        }

        return array_values(array_filter($ways, fn (string $way): bool => str_contains($way, ' ')));
    }

    private function withoutSpacing(string $text): string
    {
        return str_replace(self::SPACING, '', $text);
    }

    private function spaced(string $text): string
    {
        return str_replace(self::SPACING, ' ', $text);
    }

    private function nameWithoutSpacing(): string
    {
        return array_reduce(self::SPACING, fn (string $sql, string $mark): string => "REPLACE({$sql}, '{$mark}', '')", 'product_name');
    }

    /** The name with a space on both ends, so that a whole word can be recognised anywhere in it. */
    private function spacedName(): string
    {
        $name = array_reduce(self::SPACING, fn (string $sql, string $mark): string => "REPLACE({$sql}, '{$mark}', ' ')", 'product_name');

        return DB::getDriverName() === 'sqlite' ? "(' ' || {$name} || ' ')" : "CONCAT(' ', {$name}, ' ')";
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
