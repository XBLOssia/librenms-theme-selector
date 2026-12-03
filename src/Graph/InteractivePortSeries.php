<?php

namespace Xblossia\ThemeSelector\Graph;

/** Apply skin tones to the known upstream port_bits graph-data response. */
final class InteractivePortSeries
{
    private const STOCK = [
        'in' => [
            'maxFillColor' => ['D7FFC7', '3A4D24'],
            'fillColor' => ['90B040'],
            'color' => ['608720', 'A0D050'],
        ],
        'out' => [
            'maxFillColor' => ['E0E0FF', '35355A'],
            'fillColor' => ['8080C0'],
            'color' => ['606090', 'A0A0E0'],
        ],
    ];

    /** @param array<mixed> $data @return array<mixed> */
    public static function recolour(array $data, mixed $in, mixed $out): array
    {
        if (! is_array($data['series'] ?? null)) {
            return $data;
        }
        $palettes = ['in' => PortSeries::tones($in), 'out' => PortSeries::tones($out)];
        foreach ($data['series'] as &$series) {
            if (! is_array($series) || ! is_string($series['key'] ?? null)) {
                continue;
            }
            $direction = $series['key'];
            $tones = $palettes[$direction] ?? null;
            // Stacked series already use LibreNMS's configured color ramps.
            if ($tones === null || ($series['stacked'] ?? null) !== false) {
                continue;
            }
            $originalLine = $series['color'] ?? null;
            foreach (['maxFillColor', 'fillColor', 'color'] as $index => $field) {
                $value = $series[$field] ?? null;
                if (is_string($value) && preg_match('/^#([0-9A-Fa-f]{6})([0-9A-Fa-f]{2})?\z/', $value, $match)
                    && in_array(strtoupper($match[1]), self::STOCK[$direction][$field], true)) {
                    $series[$field] = '#' . $tones[$index] . ($match[2] ?? '');
                }
            }
            // A percentile line inherits the series color; don't change a
            // distinct upstream or caller-supplied percentile color.
            if (is_string($originalLine) && ($series['percentileColor'] ?? null) === $originalLine
                && ($series['color'] ?? null) !== $originalLine) {
                $series['percentileColor'] = $series['color'];
            }
        }
        unset($series);
        return $data;
    }
}
