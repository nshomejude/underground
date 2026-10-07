<?php

declare(strict_types=1);

namespace Application\Fees\Support;

use Application\Payments\Commands\InitiatePayment;
use Domain\Fees\FeeCode;
use Domain\Fees\PrintDocument;
use Infrastructure\Persistence\Eloquent\Fees\PrintRequestRecord;
use Shared\Bus\CommandBus;

/** Starts the mobile-money collection for a print request (purpose certificate_printing / card_printing). */
final class PrintPayment
{
    public function __construct(private readonly CommandBus $commands) {}

    public function start(PrintRequestRecord $request, string $msisdn, ?string $channel, string $idempotencyKey): string
    {
        $document = PrintDocument::from((string) $request->document);

        $intentId = (string) $this->commands->dispatch(new InitiatePayment(
            purpose: FeeCode::purposeFor((string) $request->fee_code),
            payableType: FeeCode::PAYABLE_PRINT_REQUEST,
            payableId: (string) $request->id,
            payerUserId: (int) $request->user_id,
            amountMinor: (int) $request->amount_minor,
            currency: (string) $request->currency,
            channel: $channel,
            msisdn: $msisdn,
            idempotencyKey: $idempotencyKey,
            description: 'FECAPME '.$request->fee_code.': '.$document->label().' (print request #'.$request->id.')',
        ));

        $request->update(['intent_id' => $intentId]);

        return $intentId;
    }
}
