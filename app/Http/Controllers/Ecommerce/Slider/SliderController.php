<?php

namespace App\Http\Controllers\Ecommerce\Slider;

use App\Filters\Ecommerce\Slider\SliderFilter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Landlord\Slider\SliderOrderRequest;
use App\Http\Requests\Landlord\Slider\SliderRequest;
use App\Models\Ecommerce\Slider\Slider;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class SliderController extends Controller
{
    public function __construct(protected SliderFilter $filter) {}

    public function index()
    {
        return Slider::query()
            ->filters($this->filter)
            ->with('tenant:id,name')
            ->orderByDesc('id')
            ->paginate(request('per_page', 10));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(SliderRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['image'] = $request->input('image');
        Slider::query()->create($data);

        return successResponse('Slider created successfully');
    }

    /**
     * Display the specified resource.
     */
    public function show(Slider $slider): Slider
    {
        return $slider;
    }

    /**
     * Update a newly created resource in storage.
     */
    public function update(SliderRequest $request, Slider $slider): JsonResponse
    {
        $slider->update($request->validated());

        return successResponse('Slider updated successfully');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Slider $slider): JsonResponse
    {
        $slider->delete();

        return successResponse('Slider deleted successfully');
    }

    /**
     * Toggle the active/inactive state of the specified slider.
     */
    public function statusUpdate(Slider $slider): JsonResponse
    {
        $slider->update([
            'is_active' => ! $slider->is_active,
        ]);

        return successResponse('Slider status updated successfully');
    }

    /**
     * Every shop's main sliders in the order the websites show them: by
     * `numbering`, unnumbered ones first (as MySQL sorts NULL), then by id.
     *
     * @return Collection<int, Slider>
     */
    public function order(): Collection
    {
        return Slider::query()
            ->where('status', Slider::MAIN_SLIDER)
            ->with('tenant:id,name')
            ->orderBy('tenant_id')
            ->orderByRaw('numbering IS NOT NULL')
            ->orderBy('numbering')
            ->orderBy('id')
            ->get(['id', 'tenant_id', 'heading', 'image', 'is_active', 'numbering']);
    }

    /**
     * Save a new order for one shop's main sliders (first id = first slide).
     */
    public function updateOrder(SliderOrderRequest $request): JsonResponse
    {
        $ids = $request->validated('ids');

        // Plain query updates: one website revalidation below instead of one per slider.
        DB::transaction(function () use ($ids): void {
            foreach ($ids as $index => $id) {
                Slider::query()->whereKey($id)->update(['numbering' => $index + 1]);
            }
        });

        Slider::query()->find($ids[0])?->revalidateFrontendCache();

        return successResponse('Slider order updated successfully');
    }
}
