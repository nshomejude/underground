<?php

declare(strict_types=1);

namespace Interfaces\Http\Api\V1\Fees;

use Application\Fees\Commands\CreatePrintRequest;
use Application\Payments\Commands\InitiatePayment;
use Domain\Fees\FeeCode;
use Domain\Fees\PrintDocument;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** A print order (API and web): document, option, pick-up or delivery, and the mobile-money number. */
final class PrintOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'document' => ['required', Rule::in(array_column(PrintDocument::cases(), 'value'))],
            'document_ref' => ['nullable', 'string', 'max:64'],
            'fee_code' => ['required', Rule::in(FeeCode::PRINTING)],
            'delivery_method' => ['nullable', Rule::in(['pickup', 'delivery'])],
            'delivery_address' => ['nullable', 'required_if:delivery_method,delivery', 'string', 'max:500'],
            'delivery_phone' => ['nullable', 'required_if:delivery_method,delivery', 'string', 'max:32', 'regex:/^[0-9+\s().-]{6,32}$/'],
            'msisdn' => ['required', 'string', 'regex:/^(\+?237)?\s?6(\s?\d){8}$/'],
            'channel' => ['nullable', Rule::in(InitiatePayment::CHANNELS)],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['msisdn.regex' => 'Enter a Cameroon mobile number, e.g. 6XX XX XX XX.'];
    }

    public function toCommand(string $idempotencyKey): CreatePrintRequest
    {
        $digits = preg_replace('/\D/', '', (string) $this->validated('msisdn')) ?? '';

        return new CreatePrintRequest(
            userId: (int) $this->user()->id,
            document: (string) $this->validated('document'),
            documentRef: $this->validated('document_ref'),
            feeCode: (string) $this->validated('fee_code'),
            deliveryMethod: (string) ($this->validated('delivery_method') ?? 'pickup'),
            deliveryAddress: $this->validated('delivery_address'),
            deliveryPhone: $this->validated('delivery_phone'),
            msisdn: '+237'.substr($digits, -9),
            channel: $this->validated('channel'),
            idempotencyKey: $idempotencyKey,
        );
    }

    /** Stable per client retry (Idempotency-Key header), otherwise unique per attempt. */
    public function paymentKey(string $prefix): string
    {
        $header = $this->header('Idempotency-Key');

        return $prefix.':'.$this->user()->id.':'.(is_string($header) && $header !== '' ? mb_substr($header, 0, 120) : (string) Str::ulid());
    }
}
