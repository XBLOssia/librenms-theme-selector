<?php

namespace Xblossia\ThemeSelector\Graph;

/**
 * Recolours the port traffic series in an rrdtool option list.
 *
 * includes/html/graphs/generic_data.inc.php (port_bits and 19 other graph types) writes its six
 * in/out series colours as literals and reads no config, so config alone can't reach them. This
 * rewrites exactly those six options just before rrdtool runs, and nothing else, which needs no
 * edit to any LibreNMS file (see RecolouringRrd, PortSeriesSupport and docs/PLUGIN.md).
 *
 * The six options look like (the optional two hex digits are the stacked-graph alpha):
 *
 *   AREA:inbits_max#D7FFC7[88]:      AREA:dout... _max#E0E0FF[88]:
 *   AREA:inbits#90B040[88]:          AREA:dout... #8080C0[88]:
 *   LINE:inbits#608720:In            LINE:dout... #606090:Out
 *
 * An option is only rewritten when its colour is still the stock literal for its role, so
 * - a caller that passes its own colour to a similar helper keeps it,
 * - a helper that already reads the palette itself (an upstream change, or the old core patch)
 *   is left alone,
 * - and whatever core changes about these lines, the worst outcome is that nothing matches and
 *   the graph is drawn in stock colours.
 */
final class PortSeries
{
    /** The literals generic_data.inc.php hard-codes, palest first: max fill, area fill, outline. */
    public const STOCK = [
        'in' => ['D7FFC7', '90B040', '608720'],
        'out' => ['E0E0FF', '8080C0', '606090'],
    ];

    private const OPTION = '~^(AREA|LINE):((?:in|dout)(?:bits|octets))(_max)?#([0-9A-Fa-f]{6})([0-9A-Fa-f]{2})?(:.*)?$~s';
    private const MODERN_OPTION = '~^(AREA|LINE(?:[0-9]+(?:\.[0-9]+)?)?):(ds[0-9]+)(max)?(?:drawn)?#([0-9A-Fa-f]{6})([0-9A-Fa-f]{2})?(:.*)?$~s';
    private const MODERN_PERCENTILE = '~^HRULE:(ds[0-9]+)p[0-9]+(?:line)?#([0-9A-Fa-f]{6})(?:[0-9A-Fa-f]{2})?(?::.*)?$~s';
    private const MODERN_STOCK = [
        'in' => [['D7FFC7', '3A4D24'], ['90B040'], ['608720', 'A0D050']],
        'out' => [['E0E0FF', '35355A'], ['8080C0'], ['606090', 'A0A0E0']],
    ];

    /**
     * @param  array<int, mixed>  $options  the rrdtool graph options
     * @param  mixed  $in  graph_colours.port_in: at least three six-digit hex strings, or anything else to leave the direction alone
     * @param  mixed  $out  graph_colours.port_out
     * @return array<int, mixed>
     */
    public static function recolour(array $options, mixed $in, mixed $out): array
    {
        $palette = ['in' => self::tones($in), 'out' => self::tones($out)];
        if ($palette['in'] === null && $palette['out'] === null) {
            return $options;
        }

        $modern = self::modernPortIds($options);
        foreach ($options as $i => $option) {
            if (is_string($option) && $modern !== [] && preg_match(self::MODERN_PERCENTILE, $option, $m)
                && isset($modern[$m[1]])) {
                $direction = $modern[$m[1]];
                $tones = $palette[$direction];
                if ($tones !== null && $tones !== self::STOCK[$direction]
                    && in_array(strtoupper($m[2]), self::MODERN_STOCK[$direction][2], true)) {
                    $options[$i] = substr_replace($option, $tones[2], strpos($option, '#') + 1, 6);
                }
                continue;
            }
            if (is_string($option) && $modern !== [] && preg_match(self::MODERN_OPTION, $option, $m)
                && isset($modern[$m[2]])) {
                $direction = $modern[$m[2]];
                $tones = $palette[$direction];
                $line = str_starts_with($m[1], 'LINE');
                $role = $line ? 2 : (($m[3] ?? '') !== '' ? 0 : 1);
                if ($tones !== null && $tones !== self::STOCK[$direction] && ! ($line && ($m[3] ?? '') !== '')
                    && in_array(strtoupper($m[4]), self::MODERN_STOCK[$direction][$role], true)) {
                    $options[$i] = substr_replace($option, $tones[$role], strpos($option, '#') + 1, 6);
                }
                continue;
            }
            if (! is_string($option) || ! preg_match(self::OPTION, $option, $m)) {
                continue;
            }

            $direction = str_starts_with($m[2], 'in') ? 'in' : 'out';
            $max = ($m[3] ?? '') !== '';
            if ($m[1] === 'LINE' && $max) {
                continue;
            }
            $role = $m[1] === 'LINE' ? 2 : ($max ? 0 : 1);

            $tones = $palette[$direction];
            if ($tones === null || strtoupper($m[4]) !== self::STOCK[$direction][$role]) {
                continue;
            }

            $options[$i] = $m[1] . ':' . $m[2] . ($m[3] ?? '') . '#' . $tones[$role] . ($m[5] ?? '') . ($m[6] ?? '');
        }

        return $options;
    }

    /** Only recognize a two-direction port traffic graph reading the same RRD. */
    private static function modernPortIds(array $options): array
    {
        $found = [];
        foreach ($options as $option) {
            if (is_string($option) && preg_match('~^DEF:(ds[0-9]+)raw=([^:]+/port-[^:]+\.rrd):(INOCTETS|OUTOCTETS):AVERAGE(?:[:]|\z)~', $option, $m)) {
                $found[] = [$m[1], $m[2], $m[3]];
            }
        }
        if (count($found) !== 2 || $found[0][0] === $found[1][0] || $found[0][1] !== $found[1][1]
            || $found[0][2] === $found[1][2]) {
            return [];
        }
        // The new port graph defines the logical In series first (even when
        // the user's inverse option swaps the underlying RRD data sources).
        return [$found[0][0] => 'in', $found[1][0] => 'out'];
    }

    /**
     * @return array{0: string, 1: string, 2: string}|null three six-digit hex colours, or null
     */
    public static function tones(mixed $palette): ?array
    {
        if (! is_array($palette)) {
            return null;
        }
        $palette = array_values($palette);
        if (count($palette) < 3) {
            return null;
        }
        $tones = [];
        for ($k = 0; $k < 3; $k++) {
            if (! is_string($palette[$k]) || ! preg_match('/^[0-9A-Fa-f]{6}\z/', $palette[$k])) {
                return null;
            }
            $tones[] = strtoupper($palette[$k]);
        }

        return $tones;
    }
}
