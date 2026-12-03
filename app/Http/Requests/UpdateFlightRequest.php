<?php

namespace App\Http\Requests;

use App\Models\Flight;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateFlightRequest extends FormRequest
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
        $flight = $this->route('flight');
        $currentFlightCode = $flight instanceof Flight ? $flight->flight_code : (string) $flight;

        return [
            'flight_code' => [
                'required',
                'string',
                'max:30',
                function (string $attribute, mixed $value, Closure $fail) use ($currentFlightCode): void {
                    if (! is_string($value)) {
                        $fail('Flight codes must contain a two-character airline code and a flight number, such as PR 102.');
                        return;
                    }

                    if (
                        preg_match('/^[A-Z0-9]{2} [0-9]{1,4}$/', $value) !== 1
                        && $value !== $currentFlightCode
                    ) {
                        $fail('Flight codes must contain a two-character airline code and a flight number, such as PR 102.');
                    }
                },
                Rule::unique('flights', 'flight_code')->ignore(
                    $flight instanceof Flight ? $flight->id : $flight
                ),
            ],
        ];
    }
}
