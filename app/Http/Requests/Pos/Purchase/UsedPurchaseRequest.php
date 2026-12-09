<?php

declare(strict_types=1);

namespace App\Http\Requests\Pos\Purchase;

use App\Http\Requests\CustomRule\MaxDigitsPrecision;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * One purchase invoice of used devices: shared warehouse/supplier/date/bill,
 * then a list of devices, each with its own IMEI, prices and listing details.
 */
class UsedPurchaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = [
            'tenant_id' => [Rule::requiredIf(auth()->user()->isAppAdmin()), 'nullable', 'exists:tenants,id'],
            'contact_id' => ['nullable', 'exists:contacts,id'],
            'date' => ['required', 'date'],
            'invoice_bill' => ['nullable', 'file', 'max:2048', 'mimes:jpeg,jpg,png,pdf,svg'],

            'devices' => ['required', 'array', 'min:1', 'max:100'],
            'devices.*.product_id' => ['required', 'exists:products,id'],
            'devices.*.serial_number' => ['required', 'string', 'max:190', 'distinct'],
            'devices.*.purchase_price' => ['required', 'numeric', 'min:0', new MaxDigitsPrecision(12)],
            'devices.*.price' => ['required', 'numeric', 'min:0', new MaxDigitsPrecision(10)],
            'devices.*.battery_health' => ['nullable', 'string', 'max:190'],
            'devices.*.booking_amount' => ['nullable', 'numeric', 'min:0'],
            'devices.*.purchase_point' => ['nullable', 'integer', 'min:0'],
            'devices.*.box' => ['nullable', 'boolean'],
            'devices.*.charging_time' => ['nullable', 'string', 'max:190'],
            'devices.*.official_service_warranty' => ['nullable', 'string', 'max:190'],
            'devices.*.description' => ['nullable', 'string'],
            'devices.*.variant_attributes' => ['required', 'array', 'min:1'],
            'devices.*.variant_attributes.*.attribute_id' => ['required', 'exists:attributes,id'],
            'devices.*.variant_attributes.*.attribute_value_id' => ['required', 'exists:attribute_values,id'],
            'devices.*.attachments' => ['nullable', 'array'],
            'devices.*.attachments.*' => ['nullable', 'string', 'max:191'],
        ];

        // The variant must belong to that device's own product.
        foreach ((array) $this->input('devices', []) as $index => $device) {
            $rules["devices.{$index}.product_variant_id"] = [
                'required',
                Rule::exists('product_variants', 'id')->where('product_id', $device['product_id'] ?? null),
            ];
        }

        return $rules;
    }

    protected function prepareForValidation(): void
    {
        // IMEIs get scanned/pasted with stray spaces.
        $devices = $this->input('devices');
        if (! is_array($devices)) {
            return;
        }

        foreach ($devices as $index => $device) {
            if (is_array($device) && is_string($device['serial_number'] ?? null)) {
                $devices[$index]['serial_number'] = preg_replace('/\s+/', '', $device['serial_number']);
            }
        }

        $this->merge(['devices' => $devices]);
    }

    public function attributes(): array
    {
        return [
            'tenant_id' => 'warehouse',
            'contact_id' => 'supplier',
            'devices.*.product_id' => 'product',
            'devices.*.product_variant_id' => 'variant',
            'devices.*.serial_number' => 'IMEI',
            'devices.*.purchase_price' => 'purchase price',
            'devices.*.price' => 'sale price',
            'devices.*.variant_attributes' => 'attributes',
        ];
    }

    public function messages(): array
    {
        return [
            'devices.required' => 'Add at least one device to the list.',
            'devices.*.serial_number.distinct' => 'This IMEI is in the list twice.',
            'devices.*.variant_attributes.required' => 'At least one attribute is required for the website listing.',
        ];
    }
}
