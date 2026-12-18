<?php

namespace App\FIO\Resource;

use App\FIO\Resource\Infrastructure\Program;
use App\FIO\Resource\Infrastructure\Project;
use App\FIO\Resource\Infrastructure\Report;
use DateTimeImmutable;
use Symfony\Component\Serializer\Attribute\Context;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;

final class Infrastructure
{
    public ?string $InfrastructureId = null;

    // FIO sends microseconds, which the default RFC 3339 format rejects.
    #[Context(denormalizationContext: [DateTimeNormalizer::FORMAT_KEY => null])]
    public ?DateTimeImmutable $Timestamp = null;

    /** @var Project[] */
    public array $InfrastructureProjects = [];

    /** @var Report[] */
    public array $InfrastructureReports = [];

    /** @var Program[] */
    public array $InfrastructurePrograms = [];
}