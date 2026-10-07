<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Dues;

use Application\Payments\Commands\InitiatePayment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Mobile-money details for paying dues or a plan (API and web). */
final class PayRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // Cameroon mobile numbers: 9 digits starting with 6, optionally prefixed by +237 / 237.
            'msisdn' => ['required', 'string', 'regex:/^(\+?237)?\s?6(\s?\d){8}$/'],
            'channel' => ['nullable', Rule::in(InitiatePayment::CHANNELS)],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['msisdn.regex' => 'Enter a Cameroon mobile number, e.g. 6XX XX XX XX.'];
    }

    public function msisdn(): string
    {
        $digits = preg_replace('/\D/', '', (string) $this->validated('msisdn')) ?? '';

        return '+237'.substr($digits, -9);
    }

    public function channel(): ?string
    {
        return $this->validated('channel');
    }

    /** Stable per client retry (Idempotency-Key header), otherwise unique per attempt. */
    public function paymentKey(string $prefix): string
    {
        $header = $this->header('Idempotency-Key');

        return $prefix.':'.$this->user()->id.':'.(is_string($header) && $header !== '' ? mb_substr($header, 0, 120) : (string) Str::ulid());
    }
}
