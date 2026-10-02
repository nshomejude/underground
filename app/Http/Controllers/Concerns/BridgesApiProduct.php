<?php

declare(strict_types=1);

namespace App\Http\Controllers\Concerns;

use Domain\ApiProduct\Exceptions\ApiProductException;
use Illuminate\Validation\ValidationException;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;

/** Dispatches API-product commands/queries and turns domain exceptions into form errors or HTTP errors. */
trait BridgesApiProduct
{
    protected function command(object $command): mixed
    {
        try {
            return app(CommandBus::class)->dispatch($command);
        } catch (ApiProductException $e) {
            $this->translate($e);
        }
    }

    protected function query(object $query): mixed
    {
        try {
            return app(QueryBus::class)->ask($query);
        } catch (ApiProductException $e) {
            $this->translate($e);
        }
    }

    protected function translate(\Throwable $e): never
    {
        if ($e instanceof ApiProductException) {
            $this->translateProduct($e);
        }

        throw $e;
    }

    protected function translateProduct(ApiProductException $e): never
    {
        if ($e->field() !== null) {
            throw ValidationException::withMessages([$e->field() => $e->getMessage()]);
        }

        abort($e->httpStatus(), $e->getMessage());
    }
}
