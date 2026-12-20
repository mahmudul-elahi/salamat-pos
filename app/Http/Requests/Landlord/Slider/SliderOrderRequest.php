<?php

declare(strict_types=1);

namespace App\Http\Requests\Landlord\Slider;

use App\Models\Ecommerce\Slider\Slider;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The new order of one shop's main sliders: their ids, first slide first.
 */
class SliderOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => [
                'integer',
                'distinct',
                Rule::exists('sliders', 'id')
                    ->where('status', Slider::MAIN_SLIDER)
                    ->whereNull('deleted_at'),
            ],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $shops = Slider::query()
                    ->whereIn('id', $this->input('ids'))
                    ->distinct()
                    ->count('tenant_id');

                if ($shops > 1) {
                    $validator->errors()->add('ids', 'Arrange the sliders of one shop at a time.');
                }
            },
        ];
    }
}
