<?php

namespace App\FioExtension;

use App\Region;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * fio-extension's planet index (`csv/planets/index.csv`): the Region of each planet it lists.
 */
final readonly class PlanetIndex
{
    public const string PATH = 'csv/planets/index.csv';

    public function __construct(
        private HttpClientInterface $fioExtensionClient,
    ) {
    }

    /**
     * @return array<string, Region|null> each listed planet's Region by its natural id; null for a planet in none
     *
     * @throws PlanetIndexUnavailable when the index can't be fetched, or isn't one
     */
    public function regions(): array
    {
        try {
            $csv = $this->fioExtensionClient->request('GET', self::PATH)->getContent();
        } catch (ExceptionInterface $exception) {
            throw new PlanetIndexUnavailable('fio-extension is unreachable: ' . $exception->getMessage(), $exception);
        }

        return self::parse($csv);
    }

    /**
     * @return array<string, Region|null>
     *
     * @throws PlanetIndexUnavailable
     */
    public static function parse(string $csv): array
    {
        $lines = preg_split('/\r\n|\n|\r/', trim($csv)) ?: [];
        $header = str_getcsv((string) array_shift($lines), escape: '');
        $idColumn = array_search('planetNaturalId', $header, true);
        $regionColumn = array_search('region', $header, true);
        if (false === $idColumn || false === $regionColumn) {
            throw new PlanetIndexUnavailable('The planet index has no planetNaturalId and region columns.');
        }

        $regions = [];
        foreach ($lines as $number => $line) {
            if ('' === trim($line)) {
                continue;
            }

            $row = str_getcsv($line, escape: '');
            $naturalId = trim((string) ($row[$idColumn] ?? ''));
            $slug = trim((string) ($row[$regionColumn] ?? ''));
            $region = Region::tryFrom($slug);
            if ('' === $naturalId || ('' !== $slug && null === $region)) {
                throw new PlanetIndexUnavailable(sprintf('Line %d of the planet index is invalid: %s', $number + 2, $line));
            }

            $regions[$naturalId] = $region;
        }

        if ([] === $regions) {
            throw new PlanetIndexUnavailable('The planet index lists no planets.');
        }

        return $regions;
    }
}
