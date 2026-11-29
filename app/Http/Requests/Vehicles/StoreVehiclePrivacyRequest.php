<?php

namespace App\Http\Requests\Vehicles;

use App\Domain\Vehicles\Enums\VehicleType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreVehiclePrivacyRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && in_array($user->role, ['super_admin', 'company_admin'], true);
    }

    public function rules(): array
    {
        return [
            // El cliente puede estar asociado a otro taller: el controlador valida
            // si la placa puede ser tomada (liberada o particular) por este taller.
            'customer_id' => [
                'required',
                'integer',
                Rule::exists('customers', 'id')->whereNull('deleted_at'),
            ],
            'plate' => ['required', 'string', 'max:30'],
            'vin' => ['nullable', 'string', 'max:50'],
            'vehicle_type' => ['required', Rule::in(array_keys(VehicleType::options()))],
            'make' => [
                'required',
                'string',
                'max:80',
                Rule::exists('vehicle_brands', 'name')
                    ->where(fn ($query) => $query->where('vehicle_type', $this->input('vehicle_type'))),
            ],
            'model' => ['required', 'string', 'max:80'],
            'year' => ['nullable', 'integer', 'min:1900', 'max:'.(date('Y') + 2)],
            'color' => ['nullable', 'string', 'max:50'],
            'photo' => ['nullable', 'image', 'max:5120'], // Máximo 5MB
            'current_mileage' => ['nullable', 'integer', 'min:0'],
            'fuel_type' => ['nullable', 'string', 'max:30'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
