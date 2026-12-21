<?php

namespace App\Report\Figure;

use App\Report\Figure;
use App\Report\FigureResult;
use App\Report\PlanetEnvironment;
use App\Report\ReportInput;
use App\Report\Section;
use App\Report\Shape;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

/**
 * How the Region's planets spread over surface, temperature, gravity, pressure and fertility. The low and high
 * thresholds are those past which the game asks for extra building materials (and, for fertility, the factor
 * farms grow at), as the old Planets chart views drew them.
 */
#[AsTaggedItem(priority: 200)]
final class EnvironmentDistribution implements Figure
{
    /** In °C: below is low, above is high. */
    public const int TEMPERATURE_LOW = -25;
    public const int TEMPERATURE_HIGH = 75;
    /** In g. */
    public const float GRAVITY_LOW = 0.25;
    public const float GRAVITY_HIGH = 2.5;
    /** In atm. */
    public const float PRESSURE_LOW = 0.25;
    public const float PRESSURE_HIGH = 2.0;
    /** As a farm's growth factor, in percent. */
    public const int FERTILITY_LOW_PERCENT = 80;
    public const int FERTILITY_HIGH_PERCENT = 100;

    public function key(): string
    {
        return 'environment-distribution';
    }

    public function section(): Section
    {
        return Section::Planets;
    }

    public function shape(): Shape
    {
        return Shape::MonthEnd;
    }

    public function unit(): string
    {
        return 'planets';
    }

    public function sources(): array
    {
        return ['planets'];
    }

    public function methodologyParameters(): array
    {
        return [
            'temperature_low' => self::TEMPERATURE_LOW,
            'temperature_high' => self::TEMPERATURE_HIGH,
            'gravity_low' => (string) self::GRAVITY_LOW,
            'gravity_high' => (string) self::GRAVITY_HIGH,
            'pressure_low' => (string) self::PRESSURE_LOW,
            'pressure_high' => (string) self::PRESSURE_HIGH,
            'fertility_low' => self::FERTILITY_LOW_PERCENT,
            'fertility_high' => self::FERTILITY_HIGH_PERCENT,
        ];
    }

    public function compute(ReportInput $input): FigureResult
    {
        $value = [
            'surface' => ['rocky' => 0, 'gaseous' => 0],
            'temperature' => ['low' => 0, 'normal' => 0, 'high' => 0],
            'gravity' => ['low' => 0, 'normal' => 0, 'high' => 0],
            'pressure' => ['low' => 0, 'normal' => 0, 'high' => 0],
            'fertility' => ['infertile' => 0, 'low' => 0, 'normal' => 0, 'high' => 0],
        ];

        foreach ($input->environments as $planet) {
            ++$value['surface'][$planet->surface ? 'rocky' : 'gaseous'];
            ++$value['temperature'][self::bucket($planet->temperature, self::TEMPERATURE_LOW, self::TEMPERATURE_HIGH)];
            ++$value['gravity'][self::bucket($planet->gravity, self::GRAVITY_LOW, self::GRAVITY_HIGH)];
            ++$value['pressure'][self::bucket($planet->pressure, self::PRESSURE_LOW, self::PRESSURE_HIGH)];
            ++$value['fertility'][self::fertility($planet)];
        }

        $day = $input->latestObservedDay('planets');

        return new FigureResult($value, null === $day ? [] : ['planets' => $day]);
    }

    private static function bucket(float $value, float $low, float $high): string
    {
        return match (true) {
            $value < $low => 'low',
            $value > $high => 'high',
            default => 'normal',
        };
    }

    private static function fertility(PlanetEnvironment $planet): string
    {
        if (!$planet->isFertile()) {
            return 'infertile';
        }

        return self::bucket($planet->growthFactor() * 100, self::FERTILITY_LOW_PERCENT, self::FERTILITY_HIGH_PERCENT);
    }
}
