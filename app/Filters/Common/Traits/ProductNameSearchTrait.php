<?php

namespace App\Filters\Common\Traits;

use App\Models\Landlord\Brand\Brand;
use App\Models\Pos\Product\Product;
use App\Services\Product\ProductSearchIndexService;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

trait ProductNameSearchTrait
{
    /** What people add or leave out when they write a name */
    private const array SPACING = [' ', '-', '_', '/', '(', ')'];

    private const int LONG_WORD = 5;

    /** "Harman Kardon", "TP Link" */
    private const int LONGEST_BRAND = 3;

    /** @var array<string, list<int>> The brands each searched word names, by lowercase word */
    private array $brandsByWord = [];

    /** @var list<int> The brands the search starts with, both for "Anker Soundcore AeroFit" */
    private array $leadingBrands = [];

    /**
     * Product lists show what the website's search shows, in the same order. When its index
     * finds nothing or cannot be reached, the names in the database are searched instead.
     *
     * Reports built on other models use a strict match, so their figures never include
     * unrelated products.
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

        $ids = app(ProductSearchIndexService::class)->search(trim((string) $search));

        if ($ids === null || $ids === []) {
            $this->searchNames($words);

            return;
        }

        $this->showInOrder([...$this->offlineProductIds($words), ...$ids]);
    }

    /**
     * Products that are not sold on the website, so its index does not have them.
     *
     * @param  non-empty-list<string>  $words
     * @return list<int>
     */
    private function offlineProductIds(array $words): array
    {
        $this->findBrands($words);

        return Product::query()
            ->where(fn (Builder $query) => $query->where('is_ecommerce', false)->orWhereNull('is_ecommerce'))
            ->where($this->matchesEveryWord($words))
            ->orderByDesc('id')
            ->pluck('id')
            ->all();
    }

    /**
     * @param  non-empty-list<int>  $ids
     */
    private function showInOrder(array $ids): void
    {
        $column = $this->builder->qualifyColumn('id');
        $positions = implode(' ', array_map(fn (int $id, int $position): string => "WHEN {$id} THEN {$position}", $ids, array_keys($ids)));

        $this->builder
            ->whereIntegerInRaw($column, $ids)
            ->orderByRaw("CASE {$column} {$positions} END");
    }

    /**
     * Find products whose name contains every searched word, however it is spaced:
     * "PureLoop" finds "Pure Loop". When no product does, look for the parts of joined
     * words, then for products containing some of the words. The closest match comes first.
     *
     * A brand also counts when only the product's brand says it: "Samsung Galaxy S25" finds "Galaxy S25".
     *
     * @param  non-empty-list<string>  $words
     */
    private function searchNames(array $words): void
    {
        // "Haier30LitreGeyser" is not in "Haier ES30H 30 Litre Geyser" in one piece, but its parts are.
        $parts = $this->wordParts($words);

        foreach ([$words, $parts] as $terms) {
            $this->findBrands($terms);

            if (Product::query()->where($this->matchesEveryWord($terms))->exists()) {
                $this->builder->where($this->matchesEveryWord($terms));
                $this->orderByClosestName($terms);

                return;
            }
        }

        $terms = count($words) === 1 ? $parts : $words;
        $this->findBrands($terms);
        $this->searchClosestProducts($terms);
    }

    /**
     * @param  non-empty-list<string>  $words
     */
    private function matchesEveryWord(array $words): Closure
    {
        return function (Builder $query) use ($words): void {
            foreach ($words as $word) {
                $query->whereRaw(...$this->nameHasWord($word));
            }
        };
    }

    /**
     * Remember which searched words name a brand, also one of several words or typed as one: "tplink".
     *
     * @param  non-empty-list<string>  $words
     */
    private function findBrands(array $words): void
    {
        $this->brandsByWord = [];
        $this->leadingBrands = [];
        $brands = Brand::query()->toBase()->pluck('name', 'id')
            ->map(fn (?string $name): string => mb_strtolower($this->withoutSpacing((string) $name)))
            ->filter();
        $leadingWords = 0;

        foreach (array_keys($words) as $start) {
            for ($length = 1; $length <= min(self::LONGEST_BRAND, count($words) - $start); $length++) {
                $typed = array_slice($words, $start, $length);
                $ids = $brands->filter(fn (string $brand): bool => $brand === mb_strtolower($this->withoutSpacing(implode('', $typed))))->keys()->all();

                if ($ids === []) {
                    continue;
                }

                foreach ($typed as $word) {
                    $key = mb_strtolower($word);
                    $this->brandsByWord[$key] = [...$this->brandsByWord[$key] ?? [], ...$ids];
                }

                if ($start <= $leadingWords) {
                    array_push($this->leadingBrands, ...$ids);
                    $leadingWords = max($leadingWords, $start + $length);
                }
            }
        }
    }

    /**
     * The exact name first, with or without its brand, then names with the words next to each
     * other, in the searched order.
     *
     * @param  non-empty-list<string>  $words
     */
    private function orderByClosestName(array $words): void
    {
        $wordsWithoutBrand = array_filter($words, fn (string $word): bool => ! isset($this->brandsByWord[mb_strtolower($word)]));

        // Only a brand was typed: its own products come before those made for it.
        if ($wordsWithoutBrand === []) {
            $this->orderByLeadingBrand($words);

            return;
        }

        $phrase = $this->withoutSpacing(implode('', $words));
        $phraseWithoutBrand = $this->withoutSpacing(implode('', $wordsWithoutBrand));
        $spaced = $this->spaced(implode(' ', $wordsWithoutBrand));
        $name = $this->nameWithoutSpacing();

        $this->builder->orderByRaw(
            "CASE WHEN {$name} IN (?, ?) THEN 0 WHEN {$this->spacedName()} LIKE ? THEN 1 WHEN {$name} LIKE ? THEN 2 ELSE 3 END",
            [$phrase, $phraseWithoutBrand, "% {$spaced} %", "%{$phraseWithoutBrand}%"],
        );
    }

    /**
     * "LDNIO Z4 Universal Plug" means an LDNIO product, not another brand's plug. Other brands only
     * keep up when they have the typed model: "Samsung S25 Protector" also means a Kuzoom one for the S25.
     *
     * @param  non-empty-list<string>  $words
     */
    private function orderByLeadingBrand(array $words): void
    {
        if ($this->leadingBrands === []) {
            return;
        }

        $conditions = "brand_id IN ({$this->placeholders($this->leadingBrands)})";
        $models = array_values(array_filter($words, fn (string $word): bool => preg_match('/\d/', $word) === 1));

        if ($models !== []) {
            $conditions .= ' OR ('.implode(' AND ', array_fill(0, count($models), "{$this->spacedName()} LIKE ?")).')';
        }

        $this->builder->orderByRaw(
            "CASE WHEN {$conditions} THEN 0 ELSE 1 END",
            [...$this->leadingBrands, ...array_map(fn (string $model): string => "% {$this->spaced($model)} %", $models)],
        );
    }

    /**
     * A product whose whole name was typed comes first: "Redmi Buds 6 Active TWS Earbuds"
     * means "Redmi Buds 6 Active". Then the brand the search starts with. After that,
     * the rarer a word is, the more it says about which product is meant: "AeroFit" counts for
     * more than "Wireless".
     *
     * @param  non-empty-list<string>  $words
     */
    private function searchClosestProducts(array $words): void
    {
        $matches = array_map($this->nameHasWord(...), $words);
        $weights = $this->wordWeights(array_map($this->nameContains(...), $words));
        // Words like "in" or "4" are part of most names, so they only affect the order.
        $distinctiveWords = array_filter($words, fn (string $word): bool => mb_strlen($word) >= 3) ?: $words;

        $this->builder
            ->where(function (Builder $query) use ($distinctiveWords): void {
                foreach ($distinctiveWords as $word) {
                    $query->orWhereRaw(...$this->nameHasWord($word));
                }
            })
            ->orderByRaw(
                "CASE WHEN INSTR(LOWER(?), LOWER({$this->spacedName()})) > 0 THEN 0 ELSE 1 END",
                [" {$this->spaced(implode(' ', $words))} "],
            );

        $this->orderByLeadingBrand($words);

        $this->builder
            ->orderByRaw(
                implode(' + ', array_map(fn (array $match, string $weight): string => "(CASE WHEN {$match[0]} THEN {$weight} ELSE 0 END)", $matches, $weights)).' DESC',
                array_merge(...array_column($matches, 1)),
            );
    }

    /**
     * How much each word counts, from the share of names that have it.
     *
     * @param  non-empty-list<array{string, list<string>}>  $matches
     * @return non-empty-list<string>
     */
    private function wordWeights(array $matches): array
    {
        $counts = Product::query()
            ->toBase()
            ->selectRaw(
                'COUNT(*) AS total, '.implode(', ', array_map(fn (array $match, int $index): string => "SUM(CASE WHEN {$match[0]} THEN 1 ELSE 0 END) AS word_{$index}", $matches, array_keys($matches))),
                array_merge(...array_column($matches, 1)),
            )
            ->first();

        return array_map(
            fn (int $index): string => sprintf('%.4F', log(1 + $counts->total / max(1, (int) $counts->{"word_{$index}"}))),
            array_keys($matches),
        );
    }

    /**
     * Whether the name has this word, or the word is the product's brand.
     *
     * @return array{string, list<string|int>}
     */
    private function nameHasWord(string $word): array
    {
        [$condition, $bindings] = $this->nameContains($word);
        $brandIds = $this->brandsByWord[mb_strtolower($word)] ?? [];

        return $brandIds === []
            ? [$condition, $bindings]
            : ["({$condition} OR brand_id IN ({$this->placeholders($brandIds)}))", [...$bindings, ...$brandIds]];
    }

    /**
     * Whether the name has this word, also when the name spaces it differently.
     *
     * @return array{string, list<string>}
     */
    private function nameContains(string $word): array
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
     * @param  non-empty-list<int>  $values
     */
    private function placeholders(array $values): string
    {
        return implode(', ', array_fill(0, count($values), '?'));
    }

    /**
     * "Haier30LitreGeyser" → ["Haier", "30", "Litre", "Geyser"]
     *
     * @param  non-empty-list<string>  $words
     * @return non-empty-list<string>
     */
    private function wordParts(array $words): array
    {
        $parts = [];

        foreach ($words as $word) {
            $split = preg_split('/(?<=\p{L})(?=\p{N})|(?<=\p{N})(?=\p{L})|(?<=\p{Ll})(?=\p{Lu})|\s+/u', $this->spaced($word), flags: PREG_SPLIT_NO_EMPTY) ?: [$word];
            $wordParts = [array_shift($split)];

            foreach ($split as $part) {
                $last = array_key_last($wordParts);

                // A single letter or digit is in almost every name, so it stays with its neighbour: "GT3Pro" → "GT3", "Pro".
                if (mb_strlen($part) === 1 || mb_strlen($wordParts[$last]) === 1) {
                    $wordParts[$last] .= $part;
                } else {
                    $wordParts[] = $part;
                }
            }

            array_push($parts, ...$wordParts);
        }

        return array_values(array_unique($parts));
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
