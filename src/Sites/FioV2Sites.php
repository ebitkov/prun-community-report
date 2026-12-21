<?php

namespace App\Sites;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use JsonException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Sites from FIO v2: `/planet/sitecount` for which planets have player Sites, `/planet/sites/{id}` for each one's
 * list. Parsing is strict, since v2 has no version indicator: a missing or mistyped field is a shape change.
 */
final readonly class FioV2Sites implements SitesFetcher
{
    private const string PLAYER_SITE = 'PLAYER_SITE';

    public function __construct(
        #[Autowire(service: 'fio.v2.client')]
        private HttpClientInterface $client,
    ) {
    }

    public function planetsWithSites(): array
    {
        $body = $this->client->request('GET', 'planet/sitecount')->getContent();

        $planets = [];
        foreach (self::rows($body, 'The site count') as $number => $row) {
            $where = sprintf('Row %d of the site count', $number + 1);
            $count = self::field($row, 'Count', 'integer', $where);
            if ($count > 0) {
                $planets[] = self::field($row, 'PlanetId', 'string', $where);
            }
        }

        return $planets;
    }

    public function planetSites(string $planetFioId): PlanetSites
    {
        try {
            $body = $this->client->request('GET', 'planet/sites/' . $planetFioId)->getContent();
        } catch (ExceptionInterface $exception) {
            throw new SiteRequestFailed($exception->getMessage(), 0, $exception);
        }

        $uploadedAt = null;
        $bases = [];
        foreach (self::rows($body, sprintf('The Sites of planet %s', $planetFioId)) as $number => $row) {
            $where = sprintf('Row %d of the Sites of planet %s', $number + 1, $planetFioId);
            $siteId = self::field($row, 'PlanetSiteId', 'string', $where);
            $type = self::field($row, 'Type', 'string', $where);
            $ghost = self::field($row, 'GhostPlot', 'boolean', $where);
            $timestamp = self::timestamp(self::field($row, 'Timestamp', 'string', $where), $where);
            if (null === $uploadedAt || $timestamp > $uploadedAt) {
                $uploadedAt = $timestamp;
            }

            if (self::PLAYER_SITE === $type) {
                $bases[] = new SiteSighting(
                    $siteId,
                    self::field($row, 'OwnerId', 'string', $where),
                    self::field($row, 'OwnerName', 'string', $where),
                    self::optionalField($row, 'OwnerCode', $where),
                    $ghost,
                );
            }
        }

        return new PlanetSites($uploadedAt, $bases);
    }

    /**
     * @return list<array<mixed>>
     */
    private static function rows(string $body, string $what): array
    {
        try {
            $rows = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new SitesShapeChanged(sprintf('%s is not JSON: %s', $what, $exception->getMessage()), 0, $exception);
        }

        if (!is_array($rows) || !array_is_list($rows)) {
            throw new SitesShapeChanged(sprintf('%s is not a list.', $what));
        }
        foreach ($rows as $number => $row) {
            if (!is_array($row)) {
                throw new SitesShapeChanged(sprintf('Row %d of %s is not an object.', $number + 1, lcfirst($what)));
            }
        }

        /** @var list<array<mixed>> */
        return $rows;
    }

    /**
     * @param array<mixed> $row
     * @param 'string'|'integer'|'boolean' $type
     *
     * @return ($type is 'string' ? string : ($type is 'integer' ? int : bool))
     */
    private static function field(array $row, string $name, string $type, string $where): string|int|bool
    {
        if (!array_key_exists($name, $row)) {
            throw new SitesShapeChanged(sprintf('%s has no %s.', $where, $name));
        }

        $value = $row[$name];
        if (gettype($value) !== $type || '' === $value) {
            throw new SitesShapeChanged(sprintf('%s has a %s that is not a %s: %s', $where, $name, $type, json_encode($value)));
        }

        return $value;
    }

    /**
     * A field that must be there, but may be null: a new Company has no code yet.
     *
     * @param array<mixed> $row
     */
    private static function optionalField(array $row, string $name, string $where): ?string
    {
        if (!array_key_exists($name, $row)) {
            throw new SitesShapeChanged(sprintf('%s has no %s.', $where, $name));
        }

        return null === $row[$name] ? null : self::field($row, $name, 'string', $where);
    }

    /**
     * The stamp in UTC, cut to the second as the database stores it.
     */
    private static function timestamp(string $value, string $where): DateTimeImmutable
    {
        try {
            $timestamp = new DateTimeImmutable($value);
        } catch (Exception $exception) {
            throw new SitesShapeChanged(sprintf('%s has a Timestamp that is not a time: %s', $where, $value), 0, $exception);
        }

        $utc = $timestamp->setTimezone(new DateTimeZone('UTC'));

        return $utc->setTime((int) $utc->format('G'), (int) $utc->format('i'), (int) $utc->format('s'));
    }
}
