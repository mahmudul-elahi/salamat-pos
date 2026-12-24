<?php

namespace App\Http\Controllers\Pos\Product;

use App\Exceptions\GeneralException;
use App\Http\Controllers\Controller;
use App\Models\Pos\Product\Product;
use App\Models\Pos\ProductSpecification\ProductSpecification;
use App\Models\Pos\SpecificationGroup\SpecificationGroup;
use App\Services\Pos\Product\ProductSpecParser;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

class ProductSpecScrapeController extends Controller
{
    private const string BLOCKED_MESSAGE = 'This website does not allow our server to read its pages. Paste the page source instead.';

    /**
     * Reads specifications from a product page's URL, or from page source pasted by the user.
     */
    public function scrape(Request $request, ProductSpecParser $parser)
    {
        $url = trim((string) $request->input('url'));

        if ($url !== '' && ! preg_match('#^[a-z][a-z0-9+.-]*://#i', $url)) {
            $url = 'https://'.$url;
        }

        $request->merge(['url' => $url ?: null])->validate([
            'html' => ['nullable', 'string', 'max:10000000'],
            'url' => ['exclude_with:html', 'required', 'url:http,https'],
        ]);

        $specs = $request->filled('html')
            ? $this->specsFromSource((string) $request->input('html'), $parser)
            : $this->specsFromUrl($url, $parser);

        return response()->json(['specs' => $specs]);
    }

    public function saveSpecs(Request $request, Product $product)
    {
        $request->validate([
            'specs' => 'required|array|min:1',
            'specs.*.group' => 'required|string|max:255',
            'specs.*.sub' => 'nullable|string|max:255',
            'specs.*.value' => 'required|string',
        ]);

        try {
            DB::beginTransaction();

            foreach ($request->input('specs') as $spec) {
                $groupName = trim($spec['group']);
                $subName = isset($spec['sub']) ? trim($spec['sub']) : null;
                $value = trim($spec['value']);

                // Find or create parent group
                $parentGroup = SpecificationGroup::firstOrCreate(
                    ['name' => $groupName, 'parent_id' => null]
                );

                $subGroupId = null;
                if ($subName) {
                    $subGroup = SpecificationGroup::firstOrCreate(
                        ['name' => $subName, 'parent_id' => $parentGroup->id]
                    );
                    $subGroupId = $subGroup->id;
                }

                $attributes = [
                    'product_id' => $product->id,
                    'parent_id' => $parentGroup->id,
                    'sub_id' => $subGroupId,
                ];

                // Scraping a product again updates its specifications instead of repeating them
                if ($subGroupId) {
                    ProductSpecification::updateOrCreate($attributes, ['details' => $value]);
                } else {
                    ProductSpecification::firstOrCreate([...$attributes, 'details' => $value]);
                }
            }

            DB::commit();

            return successResponse('Specifications saved successfully');
        } catch (\Exception $e) {
            DB::rollBack();
            throw new GeneralException($e->getMessage(), 500, $e);
        }
    }

    /**
     * @return list<array{group: string, sub: string, value: string}>
     */
    private function specsFromSource(string $html, ProductSpecParser $parser): array
    {
        $specs = $parser->parse($html, 'UTF-8');

        if ($specs === []) {
            throw new GeneralException('No specifications found in the pasted text. Make sure you copied the full page source (Ctrl+U, Ctrl+A, Ctrl+C).', 422);
        }

        return $specs;
    }

    /**
     * @return list<array{group: string, sub: string, value: string}>
     */
    private function specsFromUrl(string $url, ProductSpecParser $parser): array
    {
        try {
            $response = $this->fetchPage($url);
        } catch (ConnectionException $e) {
            throw new GeneralException('Could not connect to the website, or it took too long to respond. Please try again.', 422, $e);
        }

        if (! $response->successful()) {
            throw new GeneralException($this->fetchErrorMessage($response->status()), 422);
        }

        $specs = $parser->parse($response->body(), $this->charset($response));

        if ($specs === []) {
            throw new GeneralException($this->isRobotCheck($response)
                ? self::BLOCKED_MESSAGE
                : 'No specifications found on this page. The website may load them separately. Try the same product on another website.', 422);
        }

        return $specs;
    }

    /**
     * Some websites answer 200 with a short "are you human" page instead of the product.
     */
    private function isRobotCheck(Response $response): bool
    {
        return strlen($response->body()) < 20000 && preg_match('/turnstile|captcha/i', $response->body()) === 1;
    }

    /**
     * @throws ConnectionException
     */
    private function fetchPage(string $url): Response
    {
        return Http::connectTimeout(10)
            ->timeout(20)
            ->retry(2, 500, fn (Throwable $e): bool => $e instanceof ConnectionException
                || ($e instanceof RequestException && $e->response->serverError()), throw: false)
            ->withHeaders([
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
                'Accept' => 'text/html,application/xhtml+xml;q=0.9,*/*;q=0.8',
                'Accept-Language' => 'en-US,en;q=0.9',
            ])
            ->get($url);
    }

    private function fetchErrorMessage(int $status): string
    {
        return match (true) {
            in_array($status, [401, 403, 429], true) => self::BLOCKED_MESSAGE,
            in_array($status, [404, 410], true) => 'Product page not found. Please check the URL.',
            default => 'The website did not respond correctly (status '.$status.'). Please try again later.',
        };
    }

    private function charset(Response $response): ?string
    {
        return preg_match('/charset=["\']?([\w-]+)/i', $response->header('Content-Type'), $matches) ? $matches[1] : null;
    }
}
