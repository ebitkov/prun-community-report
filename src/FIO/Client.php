<?php

namespace App\FIO;

use App\Entity\FIO\CSV;
use App\FIO\Resource\Building;
use App\FIO\Resource\ExchangeStation;
use App\FIO\Resource\Global\WorkforceNeed;
use App\FIO\Resource\Material;
use App\FIO\Resource\Planet;
use App\FIO\Resource\PopulationReport;
use App\FIO\Resource\SystemStar;
use Doctrine\Common\Collections\ArrayCollection;
use RuntimeException;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Contracts\HttpClient\Exception\ClientExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\RedirectionExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\ServerExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use UnexpectedValueException;

final readonly class Client
{
    public function __construct(
        private HttpClientInterface $fioClient,
        private SerializerInterface $serializer,
    ) {
    }


    /**
     * @throws TransportExceptionInterface
     * @throws ServerExceptionInterface
     * @throws RedirectionExceptionInterface
     * @throws ClientExceptionInterface
     */
    public function get(
        string $url,
        string $type,
        string $format = 'json',
        array $requestOptions = [],
        array $deserializationContext = []
    ): mixed {
        $response = $this->fioClient->request('GET', $url, $requestOptions);
        $data = $this->serializer->deserialize($response->getContent(), $type, $format, $deserializationContext);

        if (is_array($data)) {
            return new ArrayCollection($data);
        }
        return $data;
    }

    /**
     * Every planet with its full data, in one request.
     *
     * @return ArrayCollection<int, Planet>
     *
     * @throws ClientExceptionInterface
     * @throws RedirectionExceptionInterface
     * @throws ServerExceptionInterface
     * @throws TransportExceptionInterface
     */
    public function getPlanets(): ArrayCollection
    {
        return $this->get('/planet/allplanets/full', Planet::class . '[]', requestOptions: [
            'headers' => [
                'accept' => 'application/json'
            ]
        ]);
    }

    public function getPlanet(string $id, ?Planet $objectToHydrate = null): ?Planet
    {
        return $this->get(
            "/planet/$id",
            Planet::class,
            requestOptions: [
                'headers' => [
                    'accept' => 'application/json'
                ]
            ],
            deserializationContext: [
                AbstractNormalizer::OBJECT_TO_POPULATE => $objectToHydrate,
            ]
        );
    }

    /**
     * @return ArrayCollection<int, Material>
     *
     * @throws ClientExceptionInterface
     * @throws RedirectionExceptionInterface
     * @throws ServerExceptionInterface
     * @throws TransportExceptionInterface
     */
    public function getMaterials(): ArrayCollection
    {
        return $this->get(
            '/material/allmaterials',
            Material::class . '[]',
            requestOptions: [
                'headers' => [
                    'accept' => 'application/json'
                ]
            ]
        );
    }

    /**
     * Every population report (POPR) FIO holds, of every planet, in one request: FIO's whole history.
     *
     * @return iterable<PopulationReport> read row by row as the caller iterates
     *
     * @throws ClientExceptionInterface
     * @throws RedirectionExceptionInterface
     * @throws ServerExceptionInterface
     * @throws TransportExceptionInterface
     * @throws UnexpectedValueException when the CSV lacks a column or a value is not a number
     */
    public function getPopulationReports(): iterable
    {
        $response = $this->fioClient->request('GET', '/csv/infrastructure/allreports', [
            'headers' => [
                'accept' => 'text/csv',
            ],
        ]);

        $csv = fopen('php://temp', 'w+');
        if (false === $csv) {
            throw new RuntimeException('Cannot buffer the population reports.');
        }
        try {
            // Throws on an error status, which streaming alone would not.
            $response->getHeaders();
            foreach ($this->fioClient->stream($response) as $chunk) {
                fwrite($csv, $chunk->getContent());
            }
            rewind($csv);

            $header = fgetcsv($csv, escape: '');
            if (false === $header || [null] === $header) {
                throw new UnexpectedValueException('The population reports have no header.');
            }
            while (false !== ($row = fgetcsv($csv, escape: ''))) {
                if ([null] === $row) {
                    continue;
                }
                if (count($row) !== count($header)) {
                    throw new UnexpectedValueException(sprintf('A population report has %d columns, not %d.', count($row), count($header)));
                }
                /** @var array<string, string> $fields */
                $fields = array_combine($header, $row);

                yield PopulationReport::fromCsv($fields);
            }
        } finally {
            fclose($csv);
        }
    }

    /**
     * @return ArrayCollection<int, WorkforceNeed>
     *
     * @throws TransportExceptionInterface
     * @throws ServerExceptionInterface
     * @throws RedirectionExceptionInterface
     * @throws ClientExceptionInterface
     */
    public function getWorkforceNeeds(): ArrayCollection
    {
        return $this->get(
            '/global/workforceneeds',
            WorkforceNeed::class . '[]',
            requestOptions: [
                'headers' => [
                    'accept' => 'application/json'
                ]
            ]
        );
    }

    /**
     * @return ArrayCollection<int, Building>
     *
     * @throws ClientExceptionInterface
     * @throws RedirectionExceptionInterface
     * @throws ServerExceptionInterface
     * @throws TransportExceptionInterface
     */
    public function getBuildings(): ArrayCollection
    {
        return $this->get(
            '/building/allbuildings',
            Building::class . '[]',
            requestOptions: [
                'headers' => [
                    'accept' => 'application/json'
                ]
            ]
        );
    }

    /**
     * @return ArrayCollection<int, SystemStar>
     *
     * @throws TransportExceptionInterface
     * @throws ServerExceptionInterface
     * @throws RedirectionExceptionInterface
     * @throws ClientExceptionInterface
     */
    public function getSystemStars(): ArrayCollection
    {
        return $this->get(
            '/systemstars',
            SystemStar::class . '[]',
            requestOptions: [
                'headers' => [
                    'accept' => 'application/json'
                ]
            ]
        );
    }

    /**
     * @return ArrayCollection<int, ExchangeStation>
     *
     * @throws TransportExceptionInterface
     * @throws ServerExceptionInterface
     * @throws RedirectionExceptionInterface
     * @throws ClientExceptionInterface
     */
    public function getExchangeStations(): ArrayCollection
    {
        return $this->get(
            '/exchange/station',
            ExchangeStation::class . '[]',
            requestOptions: [
                'headers' => [
                    'accept' => 'application/json'
                ]
            ]
        );
    }
}