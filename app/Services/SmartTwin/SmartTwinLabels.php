<?php

namespace App\Services\SmartTwin;

use App\Enums\GlassType;
use App\Models\Element;
use App\Models\ElementValue;
use App\Models\PvPanelOrientation;
use App\Models\ToolQuestion;
use App\Models\ToolQuestionCustomValue;
use App\Services\SmartTwin\Mapping\Mappers\CoolingMapper;
use App\Services\SmartTwin\Mapping\Mappers\GlazingMapper;
use Illuminate\Support\Facades\Lang;

/**
 * SmartTwin's codes for the parts of a dwelling, in words, for "Gegevens woning bekijken".
 *
 * Where Hoomdossier has an option for a code, the option's label is used: the code goes through the
 * same table the import answers with, so a window line says what the dossier's question would.
 * Hoomdossier has no question for the construction of a facade, floor or roof; those labels are
 * their own (decision 2026-11-10-smarttwin-huidige-toestand-indeling, H2). SmartTwin's own
 * descriptions are not used: they are no fixed text per code.
 */
final class SmartTwinLabels
{
    private const LANG = 'cooperation/frontend/tool.my-plan.house-data.codes';

    public static function facadeType(mixed $code): ?string
    {
        return self::translated('facade-types', $code);
    }

    public static function floorType(mixed $code): ?string
    {
        return self::translated('floor-types', $code);
    }

    public static function roofType(mixed $code): ?string
    {
        return self::translated('roof-types', $code);
    }

    public static function roofShape(?string $shape): ?string
    {
        return is_null($shape) ? null : self::translated('roof-shapes', $shape);
    }

    /** A window's glassType, as the glass question of the scans names it. */
    public static function glassType(mixed $code): ?string
    {
        $glassType = is_numeric($code) ? (GlazingMapper::GLASS_TYPES[(int) $code] ?? null) : null;

        return $glassType instanceof GlassType ? self::elementValue('living-rooms-windows', $glassType->value) : null;
    }

    /** A window's frameType, as frame-type names it. */
    public static function frameType(mixed $code): ?string
    {
        $order = is_numeric($code) ? (GlazingMapper::FRAME_TYPES[(int) $code] ?? null) : null;

        return is_null($order) ? null : self::elementValue('frames', $order);
    }

    /** A door's insulationInConstruction, as door-quality names it. */
    public static function doorQuality(mixed $insulated): ?string
    {
        return is_null($insulated) ? null : self::customValue('door-quality', GlazingMapper::DOOR_QUALITY[(int) (bool) $insulated]);
    }

    /** A panel's insulationPresent (0 = yes, 1 = no, 2 = unknown), as panel-quality names it. */
    public static function panelQuality(mixed $code): ?string
    {
        return is_numeric($code) ? self::customValue('panel-quality', GlazingMapper::PANEL_QUALITY[(int) $code] ?? null) : null;
    }

    /** A panel's frameType, as panel-frame-type names it. */
    public static function panelFrameType(mixed $code): ?string
    {
        return is_numeric($code) ? self::customValue('panel-frame-type', GlazingMapper::PANEL_FRAME_TYPES[(int) $code] ?? null) : null;
    }

    /** An orientation (0 horizontal, 1 north, clockwise), as the panel orientations name it. */
    public static function orientation(mixed $code): ?string
    {
        $short = is_numeric($code) ? (InstallationOptions::ORIENTATIONS[(int) $code]['short'] ?? null) : null;
        $orientation = is_null($short) ? null : PvPanelOrientation::where('short', $short)->first();

        return $orientation instanceof PvPanelOrientation ? $orientation->getTranslation('name', app()->getLocale()) : null;
    }

    /** A cooling system's generatorType, as cooling-type names it. */
    public static function coolingType(mixed $code): ?string
    {
        return is_numeric($code) ? self::customValue('cooling-type', CoolingMapper::TYPES[(int) $code] ?? null) : null;
    }

    public static function coolingCarrier(mixed $code): ?string
    {
        return self::translated('cooling-carriers', $code);
    }

    /** A heatPumpSource; null when SmartTwin does not know it. */
    public static function heatPumpSource(mixed $code): ?string
    {
        return self::translated('heat-pump-sources', $code);
    }

    /** A hot water device's cwClass; null when SmartTwin does not know it. */
    public static function cwClass(mixed $code): ?string
    {
        return self::translated('cw-classes', $code);
    }

    private static function translated(string $group, mixed $code): ?string
    {
        if (! is_numeric($code) && ! is_string($code)) {
            return null;
        }

        $key = self::LANG . ".{$group}.{$code}";

        return Lang::has($key) ? __($key) : null;
    }

    private static function elementValue(string $elementShort, int $order): ?string
    {
        $element = Element::findByShort($elementShort);
        $elementValue = $element instanceof Element ? $element->values()->where('order', $order)->first() : null;

        return $elementValue instanceof ElementValue ? $elementValue->getTranslation('value', app()->getLocale()) : null;
    }

    private static function customValue(string $toolQuestionShort, ?string $short): ?string
    {
        $toolQuestion = is_null($short) ? null : ToolQuestion::findByShort($toolQuestionShort);
        $customValue = $toolQuestion instanceof ToolQuestion
            ? $toolQuestion->toolQuestionCustomValues()->where('short', $short)->first()
            : null;

        return $customValue instanceof ToolQuestionCustomValue ? $customValue->getTranslation('name', app()->getLocale()) : null;
    }
}
