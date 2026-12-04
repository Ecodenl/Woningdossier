<?php

namespace App\Services\SmartTwin;

use App\Helpers\NumberFormatter;
use App\Helpers\ToolQuestionHelper;
use App\Models\Building;
use App\Models\BuildingFeature;
use App\Models\InputSource;
use App\Models\MeasureApplication;
use App\Models\SmartTwinPackage;
use App\Models\ToolQuestion;
use App\Models\UserActionPlanAdvice;
use App\Services\SmartTwin\Mapping\Elements\Element;
use App\Services\SmartTwin\Mapping\Elements\ElementReader;
use App\Services\SmartTwin\Mapping\Elements\ElementScope;
use App\Services\SmartTwin\Mapping\Elements\PartList;
use App\Services\SmartTwin\Mapping\Elements\RoofShape;
use App\Services\SmartTwin\Mapping\FilledQuestions;
use App\Services\SmartTwin\Mapping\Mappers\FacadeParts;
use App\Services\SmartTwin\Mapping\Mappers\FloorParts;
use App\Services\SmartTwin\Mapping\Mappers\GlazingMapper;
use App\Services\SmartTwin\Mapping\Mappers\RoofParts;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * What "Gegevens woning bekijken" shows: the dwelling as it is now, after SmartTwin's last import,
 * laid out as the stuurgroep designed it (decision 2026-11-10-smarttwin-huidige-toestand-indeling).
 *
 * - Woningkenmerken: the address, building type, build year, surface and official energy label, and
 *   where the dossier holds them whether the dwelling is rented or owned and a monument (P5), and
 *   the number of residents (H3).
 * - Energie: the label SmartTwin estimates and its calculation of the dwelling as it is, with the
 *   warmth only where there is any (H11).
 * - Bouwkundig: one row per part with the same columns (H4). The row is the dossier, the source the
 *   report and Econobis get; the lines under it are SmartTwin's last description of the dwelling
 *   (H1). The construction of a facade or floor has no question in the dossier and comes from that
 *   description too.
 * - Installaties: a summary per installation, with its properties under it rather than fixed
 *   columns (H9).
 *
 * The measures marked as carried out go with the part they work on (S6d). Nothing is recalculated:
 * SmartTwin's numbers stay SmartTwin's, with the date of its calculation (S6d).
 */
final class HouseData
{
    /** The general questions the dossier asks itself rather than SmartTwin. */
    public const GENERAL_QUESTIONS = ['building-contract-type', 'monument'];

    /** The parts of the Bouwkundig table, in its order. */
    public const BUILDING_PARTS = ['facade', 'roof', 'floor', 'crawlspace', 'windows', 'doors', 'panels'];

    /** The installations, in the order the table lists them. */
    public const INSTALLATIONS = ['heating', 'hot-water', 'ventilation', 'pv', 'solar-thermal', 'cooling'];

    private const LANG = 'cooperation/frontend/tool.my-plan.house-data';

    /** The answer that stands in for "Anders...", where the dossier holds one. */
    private const OTHER = [
        'heat-source'                  => 'heat-source-other',
        'heat-source-warm-tap-water'   => 'heat-source-warm-tap-water-other',
        'building-heating-application' => 'building-heating-application-other',
    ];

    /** What the row of an installation says before it is expanded. The solar panels have their own. */
    private const SUMMARY = [
        'heating'     => ['heat-source', 'boiler-type', 'heat-pump-type', 'building-heating-application'],
        'hot-water'   => ['heat-source-warm-tap-water'],
        'ventilation' => ['ventilation-type'],
        'cooling'     => ['cooling-type'],
    ];

    /** Units the questions do not carry themselves. */
    private const UNITS = [
        'total-installed-power'  => 'Wp',
        'solar-panel-peak-power' => 'Wp',
        'solar-panel-angle'      => '°',
    ];

    /** The part of the page an element's executed measures go under. */
    private const PART_OF_ELEMENT = [
        'facade'        => 'facade',
        'floor'         => 'floor',
        'crawlspace'    => 'crawlspace',
        'roof'          => 'roof',
        'windows'       => 'windows',
        'doors'         => 'doors',
        'panels'        => 'panels',
        'heating'       => 'heating',
        'hot-water'     => 'hot-water',
        'solar-thermal' => 'solar-thermal',
        'ventilation'   => 'ventilation',
        'pv'            => 'pv',
        'cooling'       => 'cooling',
    ];

    /**
     * @param  array<int, array{label: string, answer: string}>  $general
     * @param  array<string, string>  $energy  Key => the value with its unit, in the order shown.
     * @param  array<string, array{execution: ?string, quality: ?string, area: ?string, lines: array<int, array{name: ?string, execution: ?string, quality: ?string, area: ?string}>, executed: array<int, array{measure: string, date: Carbon, description: ?string}>}>  $building
     * @param  array<string, array{summary: ?string, properties: array<int, array{label: string, answer: string}>, lines: array<int, string>, executed: array<int, array{measure: string, date: Carbon, description: ?string}>}>  $installations
     */
    public function __construct(
        public readonly ?BuildingFeature $features,
        public readonly ?string $address,
        public readonly array $general,
        public readonly ?string $residents,
        public readonly ?string $estimatedEnergyLabel,
        public readonly array $energy,
        public readonly ?Carbon $calculatedAt,
        public readonly array $building,
        public readonly array $installations,
    )
    {
    }

    public static function for(Building $building): self
    {
        $master = InputSource::master();
        $package = $building->smartTwinPackage;

        $features = $building->buildingFeatures()
            ->allInputSources()
            ->forInputSource($master)
            ->with(['buildingType', 'buildingTypeCategory', 'energyLabel'])
            ->first();

        // SmartTwin's last description of the dwelling, in the shape the readers take. Empty for a
        // package upgrade:fill-smart-twin-current-properties found no file for: the rows stand,
        // without lines, until the next import with advice.
        $response = ['current' => ['properties' => $package->current_properties ?? []]];
        $executed = self::executedByPart($building, $master);

        return new self(
            $features instanceof BuildingFeature ? $features : null,
            empty($building->street) ? null : $building->getAddress(),
            self::rows($building, $master, self::GENERAL_QUESTIONS),
            self::readable($building, $master, 'resident-count'),
            $package?->current_result['energyLabel'] ?? null,
            self::energy($package),
            $package?->imported_at,
            self::buildingParts($building, $master, $response, $executed),
            self::installations($building, $master, $response, $executed),
        );
    }

    /**
     * SmartTwin's calculation of the dwelling as it is. Only what is there: a package without a
     * calculation shows none of it.
     *
     * @return array<string, string>
     */
    private static function energy(?SmartTwinPackage $package): array
    {
        $result = $package->current_result ?? [];
        $energy = [];

        $figures = [
            'costs'            => 'energyCostPerMonth',
            'gas'              => 'energyConsumptionGas',
            'electricity'      => 'energyConsumptionElectricity',
            'production'       => 'totalElectricityProduction',
            'warmth'           => 'energyConsumptionWarmth',
            'co2'              => 'totalCo2Emission',
            'heat-demand'      => 'heatDemand',
            'heating-standard' => 'heatingStandard',
        ];

        foreach ($figures as $key => $field) {
            $value = $result[$field] ?? null;

            // Warmth only with a heat network: for everyone else it is 0 (H11).
            if (! is_numeric($value) || ('warmth' === $key && (float) $value <= 0)) {
                continue;
            }

            $energy[$key] = __(self::LANG . ".energy-values.{$key}", ['value' => NumberFormatter::format($value)]);
        }

        return $energy;
    }

    /**
     * @param  array<string, mixed>  $response
     * @param  array<string, array<int, array<string, mixed>>>  $executed
     * @return array<string, array<string, mixed>>
     */
    private static function buildingParts(Building $building, InputSource $master, array $response, array $executed): array
    {
        $readable = fn (string $short) => self::readable($building, $master, $short);
        $number = fn (string $short) => self::number($building, $master, $short);

        $facades = FacadeParts::fromResponse($response, 'current');
        $floors = FloorParts::fromResponse($response, 'current');
        $roofs = RoofParts::fromResponse($response, 'current');
        $windows = PartList::inAssemblies($response, 'current', ['facadeAssemblies' => 'windows', 'roofAssemblies' => 'windows']);
        // A window in a flat roof faces no side, whatever orientation SmartTwin gives with it.
        $windows = new PartList(array_map(
            fn (array $window) => is_numeric($window['inclination'] ?? null) && RoofShape::FLAT === RoofShape::forInclination((int) $window['inclination'])
                ? array_merge($window, ['orientation' => null])
                : $window,
            $windows->parts,
        ));
        $doors = PartList::inAssemblies($response, 'current', ['facadeAssemblies' => 'doors']);
        $panels = PartList::inAssemblies($response, 'current', ['facadeAssemblies' => 'panels']);

        $insulatedLine = fn (?string $name, ?string $execution, array $line) => self::line($name, $execution, self::rcValue($line['rc_value'] ?? null), $line['area'] ?? null);

        $parts = [
            'facade' => [
                // Without SmartTwin's description, the cavity question still tells a cavity wall.
                'execution' => SmartTwinLabels::facadeType($facades->dominantType('facadeType'))
                    ?? (1 === (int) $number('has-cavity-wall') ? SmartTwinLabels::facadeType(1) : null),
                'quality'   => $readable('current-wall-insulation'),
                'area'      => self::area($number('wall-surface')),
                // Per side rather than per part: SmartTwin can split a side into a part per room.
                'lines'     => array_map(
                    fn (array $line) => $insulatedLine(self::side($line['orientation']), SmartTwinLabels::facadeType($line['facadeType']), $line),
                    $facades->linesBy(['orientation', 'facadeType']),
                ),
            ],
            'roof' => [
                'execution' => $readable('current-roof-types'),
                'quality'   => $readable('current-roof-insulation'),
                'area'      => self::area(self::sum([$number('pitched-roof-surface'), $number('flat-roof-surface')])),
                // A flat roof faces no side, whatever orientation SmartTwin gives with it.
                'lines'     => array_map(fn (array $line) => $insulatedLine(
                    RoofShape::PITCHED->value === $line['shape'] ? self::side($line['orientation']) : null,
                    self::join([SmartTwinLabels::roofShape($line['shape']), Str::lower((string) SmartTwinLabels::roofType($line['roofType']))]),
                    $line,
                ), $roofs->linesBy(['shape', 'roofType', 'orientation'])),
            ],
            'floor' => [
                'execution' => SmartTwinLabels::floorType($floors->dominantType('floorType')),
                'quality'   => $readable('current-floor-insulation'),
                'area'      => self::area($number('floor-surface')),
                'lines'     => array_map(
                    fn (array $line) => $insulatedLine(null, SmartTwinLabels::floorType($line['floorType']), $line),
                    $floors->linesBy(['id', 'floorType']),
                ),
            ],
            'crawlspace' => [
                'execution' => self::crawlspace($building, $master),
                'quality'   => null,
                'area'      => null,
                'lines'     => [],
            ],
            // What the dossier holds goes first. Imports before 7 November 2026 did not fill the windows,
            // doors and panels in, so what is empty comes from SmartTwin's parts, the way the import
            // sums them up (GlazingMapper).
            'windows' => [
                'execution' => $readable('frame-type') ?? SmartTwinLabels::frameType(GlazingMapper::dominantFrameType($windows)),
                'quality'   => $readable('current-living-rooms-windows') ?? SmartTwinLabels::glassType(GlazingMapper::dominantGlassType($windows)),
                'area'      => self::area($number('total-window-surface') ?? $windows->sum('area')),
                'lines'     => array_map(
                    fn (array $line) => self::line(self::side($line['side']), SmartTwinLabels::frameType($line['frame']), SmartTwinLabels::glassType($line['glass']), $line['area']),
                    $windows->lines(['side' => 'orientation', 'glass' => 'glassType', 'frame' => 'frameType']),
                ),
            ],
            'doors' => [
                // Nothing says what a door is made of, so how many there are takes its place.
                'execution' => 0 === $doors->count() ? null : trans_choice(self::LANG . '.summaries.doors', $doors->count()),
                'quality'   => $readable('door-quality')
                    ?? SmartTwinLabels::doorQuality(GlazingMapper::dominantOption($doors, 'insulationInConstruction', GlazingMapper::DOOR_QUALITY)),
                'area'      => self::area($number('total-door-surface') ?? $doors->sum('area')),
                'lines'     => array_map(
                    fn (array $door) => self::line(self::side($door['orientation']), null, SmartTwinLabels::doorQuality($door['insulated']), $door['area']),
                    $doors->each(['orientation' => 'orientation', 'insulated' => 'insulationInConstruction', 'area' => 'area']),
                ),
            ],
            'panels' => [
                'execution' => $readable('panel-frame-type')
                    ?? SmartTwinLabels::panelFrameType(GlazingMapper::dominantOption($panels, 'frameType', GlazingMapper::PANEL_FRAME_TYPES)),
                'quality'   => $readable('panel-quality')
                    ?? SmartTwinLabels::panelQuality(GlazingMapper::dominantOption($panels, 'insulationPresent', GlazingMapper::PANEL_QUALITY)),
                'area'      => self::area($number('total-panel-surface') ?? $panels->sum('area')),
                'lines'     => array_map(
                    fn (array $line) => self::line(null, SmartTwinLabels::panelFrameType($line['frame']), SmartTwinLabels::panelQuality($line['quality']), $line['area']),
                    $panels->lines(['quality' => 'insulationPresent', 'frame' => 'frameType']),
                ),
            ],
        ];

        $shown = [];
        foreach ($parts as $part => $row) {
            $row['executed'] = $executed[$part] ?? [];

            if (! is_null($row['execution']) || ! is_null($row['quality']) || ! is_null($row['area']) || ! empty($row['lines']) || ! empty($row['executed'])) {
                $shown[$part] = $row;
            }
        }

        return $shown;
    }

    /**
     * Whether there is a crawlspace, and how high it is when there is.
     */
    private static function crawlspace(Building $building, InputSource $master): ?string
    {
        return match (self::answer($building, $master, 'has-crawlspace')) {
            'yes'   => self::readable($building, $master, 'crawlspace-height') ?? self::readable($building, $master, 'has-crawlspace'),
            'no'    => __(self::LANG . '.no-crawlspace'),
            null    => null,
            default => self::readable($building, $master, 'has-crawlspace'),
        };
    }

    /**
     * @param  array<string, mixed>  $response
     * @param  array<string, array<int, array<string, mixed>>>  $executed
     * @return array<string, array<string, mixed>>
     */
    private static function installations(Building $building, InputSource $master, array $response, array $executed): array
    {
        $installations = [];

        foreach (self::INSTALLATIONS as $part) {
            $row = match ($part) {
                'pv'            => self::pv($building, $master, $response),
                'solar-thermal' => self::solarThermal($response),
                'hot-water'     => self::hotWater($building, $master, $response),
                'cooling'       => self::cooling($building, $master, $response),
                default         => [
                    'summary'    => self::summary($building, $master, $part),
                    'properties' => self::properties($building, $master, FilledQuestions::BY_PART[$part]),
                    'lines'      => [],
                ],
            };

            $row['executed'] = $executed[$part] ?? [];

            if (! is_null($row['summary']) || ! empty($row['properties']) || ! empty($row['lines']) || ! empty($row['executed'])) {
                $installations[$part] = $row;
            }
        }

        return $installations;
    }

    private static function summary(Building $building, InputSource $master, string $part): ?string
    {
        return self::join(array_map(fn (string $short) => self::readableOrOther($building, $master, $short), self::SUMMARY[$part]));
    }

    /**
     * Hot water: the device as the dossier has it, and what SmartTwin says of each device. Not whether
     * there is shower heat recovery: every response so far says yes, so that first has to be asked of
     * SmartTwin. Nor the length of the pipes, which tells a resident little (H15).
     *
     * @param  array<string, mixed>  $response
     * @return array{summary: ?string, properties: array<int, array{label: string, answer: string}>, lines: array<int, string>}
     */
    private static function hotWater(Building $building, InputSource $master, array $response): array
    {
        $systems = app(ElementReader::class)->read(Element::HOT_WATER, $response, 'current')->lines;

        return [
            'summary'    => self::summary($building, $master, 'hot-water'),
            'properties' => array_merge(
                self::properties($building, $master, FilledQuestions::BY_PART['hot-water']),
                self::systemProperties('hot-water', $systems, fn (array $system) => [
                    'cw-class'       => SmartTwinLabels::cwClass($system['cw_class'] ?? null),
                    'combi'          => self::yesOrNo($system['combi'] ?? null),
                    'storage-vessel' => self::yesOrNo($system['storage_vessel'] ?? null),
                ]),
            ),
            'lines'      => [],
        ];
    }

    /**
     * Cooling: the kind, carrier and source of each system. Without any there is nothing to open:
     * the row already says "Geen koeling" (H15).
     *
     * @param  array<string, mixed>  $response
     * @return array{summary: ?string, properties: array<int, array{label: string, answer: string}>, lines: array<int, string>}
     */
    private static function cooling(Building $building, InputSource $master, array $response): array
    {
        $systems = app(ElementReader::class)->read(Element::COOLING, $response, 'current')->lines;

        return [
            'summary'    => self::summary($building, $master, 'cooling'),
            'properties' => self::systemProperties('cooling', $systems, fn (array $system) => [
                'type'    => SmartTwinLabels::coolingType($system['generator_type'] ?? null),
                'carrier' => SmartTwinLabels::coolingCarrier($system['energy_carrier'] ?? null),
                'source'  => SmartTwinLabels::heatPumpSource($system['heat_pump_source'] ?? null),
            ]),
            'lines'      => [],
        ];
    }

    /**
     * What SmartTwin says of each system as name and value, numbered when there is more than one.
     *
     * @param  array<int, array<string, mixed>>  $systems
     * @param  Closure(array<string, mixed>): array<string, ?string>  $answers
     * @return array<int, array{label: string, answer: string}>
     */
    private static function systemProperties(string $part, array $systems, Closure $answers): array
    {
        $properties = [];

        foreach ($systems as $index => $system) {
            foreach (array_filter($answers($system), fn (?string $answer) => ! is_null($answer)) as $key => $answer) {
                $label = __(self::LANG . ".properties.{$part}.{$key}");
                $properties[] = ['label' => count($systems) > 1 ? $label . ' (' . ($index + 1) . ')' : $label, 'answer' => $answer];
            }
        }

        return $properties;
    }

    private static function yesOrNo(mixed $value): ?string
    {
        return is_bool($value) ? __(self::LANG . ($value ? '.yes' : '.no')) : null;
    }

    /**
     * The solar panels: how many and how much power in the row, the answers under it, and a line
     * per system SmartTwin describes.
     *
     * @param  array<string, mixed>  $response
     * @return array{summary: ?string, properties: array<int, array{label: string, answer: string}>, lines: array<int, string>}
     */
    private static function pv(Building $building, InputSource $master, array $response): array
    {
        $summary = match (self::answer($building, $master, 'has-solar-panels')) {
            'yes'   => self::panels(
                self::number($building, $master, 'solar-panel-count'),
                self::number($building, $master, 'total-installed-power'),
            ),
            'no'    => __(self::LANG . '.summaries.no-pv'),
            default => null,
        };

        $systems = app(ElementReader::class)->read(Element::PV, $response, 'current');
        $lines = array_map(fn (array $system) => self::join([
            self::panels($system['panel_count'] ?? 0, $system['watt_peak'] ?? 0),
            SmartTwinLabels::orientation($system['orientation'] ?? null),
            is_numeric($system['inclination'] ?? null) ? NumberFormatter::format($system['inclination']) . '°' : null,
        ]), $systems->lines);

        return [
            'summary'    => $summary,
            'properties' => self::properties($building, $master, array_diff(FilledQuestions::BY_PART['pv'], ['has-solar-panels'])),
            'lines'      => $lines,
        ];
    }

    private static function panels(null|int|float $count, null|int|float $power): string
    {
        return trans_choice(self::LANG . '.summaries.pv', (int) $count, [
            'count' => NumberFormatter::format($count),
            'power' => NumberFormatter::format($power),
        ]);
    }

    /**
     * The solar boiler, which the dossier has no questions for: SmartTwin's description only.
     *
     * @param  array<string, mixed>  $response
     * @return array{summary: ?string, properties: array<int, array{label: string, answer: string}>, lines: array<int, string>}
     */
    private static function solarThermal(array $response): array
    {
        $system = app(ElementReader::class)->read(Element::SOLAR_THERMAL, $response, 'current')->summary;

        if (is_null($system)) {
            return ['summary' => null, 'properties' => [], 'lines' => []];
        }

        $area = self::area($system['collector_area'] ?? null);
        $orientation = SmartTwinLabels::orientation($system['orientation'] ?? null);
        $inclination = is_numeric($system['inclination'] ?? null) ? NumberFormatter::format($system['inclination']) . '°' : null;

        $properties = [];
        foreach (['area' => $area, 'orientation' => $orientation, 'inclination' => $inclination] as $key => $answer) {
            if (! is_null($answer)) {
                $properties[] = ['label' => __(self::LANG . ".properties.solar-thermal.{$key}"), 'answer' => $answer];
            }
        }

        return ['summary' => self::join([$area, $orientation, $inclination]), 'properties' => $properties, 'lines' => []];
    }

    /**
     * The answers of an installation as name and value. The free text of "Anders..." goes in the
     * place of "Anders...", rather than on a row of its own.
     *
     * @param  array<int, string>  $shorts
     * @return array<int, array{label: string, answer: string}>
     */
    private static function properties(Building $building, InputSource $master, array $shorts): array
    {
        $properties = [];

        foreach ($shorts as $short) {
            if (in_array($short, self::OTHER, true)) {
                continue;
            }

            $answer = self::readableOrOther($building, $master, $short);

            if (! is_null($answer)) {
                $label = self::LANG . ".properties.{$short}";
                $properties[] = [
                    'label'  => trans()->has($label) ? __($label) : self::questionName($short),
                    'answer' => $answer,
                ];
            }
        }

        return $properties;
    }

    /**
     * The measures marked as carried out, by the part of the dwelling they work on. A measure's part
     * follows from its step (ElementScope), as for SmartTwin's advice. An own measure has no step,
     * and so no part on this page.
     *
     * @return array<string, array<int, array{measure: string, date: Carbon, description: ?string}>>
     */
    private static function executedByPart(Building $building, InputSource $master): array
    {
        $byPart = [];

        $advices = UserActionPlanAdvice::withoutGlobalScopes()
            ->where('user_id', $building->user_id)
            ->where('input_source_id', $master->id)
            ->where('user_action_plan_advisable_type', MeasureApplication::class)
            ->whereNotNull('executed_at')
            ->orderBy('executed_at')
            ->get();

        foreach ($advices as $advice) {
            $measure = MeasureApplication::find($advice->user_action_plan_advisable_id);

            if (! $measure instanceof MeasureApplication) {
                continue;
            }

            $parts = [];
            foreach (ElementScope::forMeasure($measure->short, $measure->step->short) as $scope) {
                $parts[self::PART_OF_ELEMENT[$scope->element->value]] = true;
            }

            foreach (array_keys($parts) as $part) {
                $byPart[$part][] = [
                    'measure'     => $measure->getTranslation('measure_name', app()->getLocale()),
                    'date'        => Carbon::parse($advice->executed_at),
                    'description' => $advice->executed_description,
                ];
            }
        }

        return $byPart;
    }

    /**
     * The questions that have an answer, in the order given, as question and answer.
     *
     * @param  array<int, string>  $shorts
     * @return array<int, array{label: string, answer: string}>
     */
    private static function rows(Building $building, InputSource $master, array $shorts): array
    {
        $rows = [];

        foreach ($shorts as $short) {
            $answer = self::readable($building, $master, $short);

            if (! is_null($answer)) {
                $rows[] = ['label' => self::questionName($short), 'answer' => $answer];
            }
        }

        return $rows;
    }

    /** A question as the scans ask it, for a row that has no label of its own. */
    private static function questionName(string $short): string
    {
        $toolQuestion = ToolQuestion::findByShort($short);

        return $toolQuestion instanceof ToolQuestion
            ? Str::ucfirst(trim($toolQuestion->getTranslation('name', app()->getLocale())))
            : $short;
    }

    private static function answer(Building $building, InputSource $master, string $short): mixed
    {
        $toolQuestion = ToolQuestion::findByShort($short);
        $answer = $toolQuestion instanceof ToolQuestion ? $building->getAnswer($master, $toolQuestion) : null;

        if ((empty($answer) && ! is_numeric($answer)) || (is_array($answer) && empty(array_filter($answer, fn ($value) => ! is_null($value))))) {
            return null;
        }

        return $answer;
    }

    private static function number(Building $building, InputSource $master, string $short): ?float
    {
        $answer = self::answer($building, $master, $short);

        return is_numeric($answer) ? (float) $answer : null;
    }

    /**
     * An answer as the dossier's summaries show it, with the unit the question measures in, or null
     * when there is none. ToolQuestionHelper::getHumanReadableAnswer() escapes what someone typed.
     */
    private static function readable(Building $building, InputSource $master, string $short): ?string
    {
        $answer = self::answer($building, $master, $short);

        if (is_null($answer)) {
            return null;
        }

        $toolQuestion = ToolQuestionHelper::handleToolQuestionReplaceables($building, $master, ToolQuestion::findByShort($short));
        $readable = ToolQuestionHelper::getHumanReadableAnswer($building, $master, $toolQuestion, false, $answer);

        if (is_array($readable)) {
            $readable = collect($readable)->map(fn ($value, $name) => "{$name}: {$value}")->implode(', ');
        }

        if ('' === trim((string) $readable)) {
            return null;
        }

        $unit = self::UNITS[$short] ?? $toolQuestion->unit_of_measure;

        return is_numeric($answer) && ! empty($unit) ? "{$readable} {$unit}" : (string) $readable;
    }

    /** The answer, or the free text given with "Anders..." in its place. */
    private static function readableOrOther(Building $building, InputSource $master, string $short): ?string
    {
        $other = isset(self::OTHER[$short]) ? self::readable($building, $master, self::OTHER[$short]) : null;

        return $other ?? self::readable($building, $master, $short);
    }

    /**
     * @return array{name: ?string, execution: ?string, quality: ?string, area: ?string}
     */
    private static function line(?string $name, ?string $execution, ?string $quality, mixed $area): array
    {
        return ['name' => $name, 'execution' => $execution, 'quality' => $quality, 'area' => self::area($area)];
    }

    /** The side of the dwelling a part faces, to name it by. */
    private static function side(mixed $orientation): ?string
    {
        $side = SmartTwinLabels::orientation($orientation);

        return is_null($side) ? null : Str::ucfirst($side);
    }

    private static function area(mixed $area): ?string
    {
        return is_numeric($area) && (float) $area > 0 ? NumberFormatter::format($area, 1) . ' m²' : null;
    }

    private static function rcValue(mixed $rcValue): ?string
    {
        return is_numeric($rcValue) ? __(self::LANG . '.rc-value', ['value' => NumberFormatter::format($rcValue, 2)]) : null;
    }

    /**
     * @param  array<int, ?float>  $numbers
     */
    private static function sum(array $numbers): ?float
    {
        $numbers = array_filter($numbers, fn (?float $number) => ! is_null($number));

        return empty($numbers) ? null : array_sum($numbers);
    }

    /**
     * @param  array<int, ?string>  $parts
     */
    private static function join(array $parts): ?string
    {
        $parts = array_values(array_filter($parts, fn (?string $part) => ! is_null($part) && '' !== trim($part)));

        return empty($parts) ? null : implode(', ', $parts);
    }
}
