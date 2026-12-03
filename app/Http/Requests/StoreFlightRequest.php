<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreFlightRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $flightCode = $this->input('flight_code');

        if (is_string($flightCode)) {
            $this->merge([
                'flight_code' => strtoupper(trim(preg_replace('/\s+/', ' ', $flightCode))),
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'flight_code' => [
                'required',
                'string',
                'max:30',
                'regex:/^[A-Z0-9]{2} [0-9]{1,4}$/',
                'unique:flights,flight_code',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'flight_code.regex' => 'Flight codes must contain a two-character airline code and a flight number, such as PR 102.',
        ];
    }
}
