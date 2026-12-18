<?php

namespace App\FIO\Resource;

use DateTimeInterface;
use Symfony\Component\Serializer\Attribute\Context;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;

class ExchangeStation
{
    public ?string $StationId = null;
    public ?string $NaturalId = null;
    public ?string $Name = null;
    public ?string $SystemId = null;
    public ?string $SystemNaturalId = null;
    public ?string $SystemName = null;
    public ?int $CommisionTimeEpochMs = null;
    public ?string $ComexId = null;
    public ?string $ComexName = null;
    public ?string $ComexCode = null;
    public ?string $WarehouseId = null;
    public ?string $CountryId = null;
    public ?string $CountryCode = null;
    public ?string $CountryName = null;
    public ?int $CurrencyNumericCode = null;
    public ?string $CurrencyCode = null;
    public ?string $CurrencyName = null;
    public ?int $CurrencyDecimals = null;
    public ?string $UserNameSubmitted = null;
    // FIO sends microseconds, which the default RFC 3339 format rejects.
    #[Context(denormalizationContext: [DateTimeNormalizer::FORMAT_KEY => null])]
    public ?DateTimeInterface $Timestamp = null;
}