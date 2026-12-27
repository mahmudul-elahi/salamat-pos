<?php

declare(strict_types=1);

namespace App\Http\Requests\Pos\Feed;

use App\Enums\FeedTypeEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FeedSettingRequest extends FormRequest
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
            'muted_types' => ['present', 'array'],
            'muted_types.*' => ['distinct', Rule::enum(FeedTypeEnum::class)],
            'push_enabled' => ['required', 'boolean'],
        ];
    }
}
