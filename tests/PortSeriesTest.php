<?php

declare(strict_types=1);

use Xblossia\ThemeSelector\Graph\PortSeries;
use Xblossia\ThemeSelector\Graph\PortSeriesSupport;

/** Stand-ins for LibreNMS's RRD store, in every shape the guard has to judge. */
class PS_Good
{
    public function graph(array $options): string
    {
        return '';
    }
}
class PS_NoMethod
{
}
final class PS_Final
{
    public function graph(array $options): string
    {
        return '';
    }
}
class PS_FinalMethod
{
    final public function graph(array $options): string
    {
        return '';
    }
}
class PS_Static
{
    public static function graph(array $options): string
    {
        return '';
    }
}
class PS_Private
{
    private function graph(array $options): string
    {
        return '';
    }
}
class PS_Untyped
{
    public function graph($options): string
    {
        return '';
    }
}
class PS_NoReturnType
{
    public function graph(array $options)
    {
        return '';
    }
}
class PS_TwoParams
{
    public function graph(array $options, int $timeout = 5): string
    {
        return '';
    }
}
class PS_NullableReturn
{
    public function graph(array $options): ?string
    {
        return '';
    }
}
class PS_ObjectReturn
{
    public function graph(array $options): object
    {
        return new stdClass();
    }
}
class PS_Nullable
{
    public function graph(?array $options): string
    {
        return '';
    }
}
class PS_Ctor
{
    public function __construct(string $path)
    {
    }

    public function graph(array $options): string
    {
        return '';
    }
}
abstract class PS_Abstract
{
    abstract public function graph(array $options): string;
}

interface PS_BackendGood
{
    public function create(\LibreNMS\RRD\RrdPath $rrd, \LibreNMS\RRD\RrdDefinition $definition): void;
    public function update(\LibreNMS\RRD\RrdPath $rrd, array $values, ?int $timestamp = null): void;
    public function tune(\LibreNMS\RRD\RrdPath $rrd, array $limits): void;
    public function last(\LibreNMS\RRD\RrdPath $rrd): int;
    public function list(string $hostname, string $prefix = ''): array;
    public function graph(array $options, ?string $timezone = null): string;
    public function remote(): bool;
}
interface PS_BackendExtra extends PS_BackendGood { public function another(): void; }
interface PS_BackendXport extends PS_BackendGood { public function xport(array $options): array; }
interface PS_BackendXportWrong extends PS_BackendGood { public function xport(array $options): string; }
interface PS_BackendWrongGraph
{
    public function create(\LibreNMS\RRD\RrdPath $rrd, \LibreNMS\RRD\RrdDefinition $definition): void;
    public function update(\LibreNMS\RRD\RrdPath $rrd, array $values, ?int $timestamp = null): void;
    public function tune(\LibreNMS\RRD\RrdPath $rrd, array $limits): void;
    public function last(\LibreNMS\RRD\RrdPath $rrd): int;
    public function list(string $hostname, string $prefix = ''): array;
    public function graph(array $options, string $timezone): string;
    public function remote(): bool;
}

function test_port_series(): void
{
    T::group('port graph colours: rewriting the six series options');
    $in = ['AA0001', 'AA0002', 'AA0003'];
    $out = ['BB0001', 'BB0002', 'BB0003'];

    // generic_data.inc.php's six options, as it writes them (not stacked: no alpha; stacked: '88').
    $stock = fn (string $a, string $f) => [
        "AREA:in{$f}_max#D7FFC7$a:",
        "AREA:in{$f}#90B040$a:",
        "LINE:in{$f}#608720:In ",
        "AREA:dout{$f}_max#E0E0FF$a:",
        "AREA:dout{$f}#8080C0$a:",
        "LINE:dout{$f}#606090:Out",
    ];
    $want = fn (string $a, string $f) => [
        "AREA:in{$f}_max#AA0001$a:",
        "AREA:in{$f}#AA0002$a:",
        "LINE:in{$f}#AA0003:In ",
        "AREA:dout{$f}_max#BB0001$a:",
        "AREA:dout{$f}#BB0002$a:",
        "LINE:dout{$f}#BB0003:Out",
    ];
    foreach (['bits', 'octets'] as $f) {
        foreach (['', '88'] as $a) {
            $label = "$f" . ($a === '' ? '' : ' stacked');
            T::ok("the six options are recoloured ($label)", PortSeries::recolour($stock($a, $f), $in, $out) === $want($a, $f), json_encode(PortSeries::recolour($stock($a, $f), $in, $out)));
        }
    }

    $modern = [
        'DEF:ds0raw=synthetic/port-id1.rrd:INOCTETS:AVERAGE',
        'DEF:ds1raw=synthetic/port-id1.rrd:OUTOCTETS:AVERAGE',
        'AREA:ds0max#3A4D24', 'AREA:ds1maxdrawn#35355A',
        'AREA:ds0#90B04088', 'AREA:ds1drawn#8080C0',
        'LINE1.25:ds0#A0D050:In', 'LINE1.25:ds1drawn#A0A0E0:Out',
        'HRULE:ds0p0#A0D050::dashes', 'HRULE:ds1p1line#A0A0E088::dashes',
        'HRULE:ds0p2#123456::dashes', 'HRULE:42#FF0000:threshold',
    ];
    $modernWant = [
        $modern[0], $modern[1], 'AREA:ds0max#AA0001', 'AREA:ds1maxdrawn#BB0001',
        'AREA:ds0#AA000288', 'AREA:ds1drawn#BB0002',
        'LINE1.25:ds0#AA0003:In', 'LINE1.25:ds1drawn#BB0003:Out',
        'HRULE:ds0p0#AA0003::dashes', 'HRULE:ds1p1line#BB000388::dashes', $modern[10], $modern[11],
    ];
    T::ok('new port image options follow both palettes and keep alpha', PortSeries::recolour($modern, $in, $out) === $modernWant);
    T::ok('new stock palettes keep the upstream dark-mode colors', PortSeries::recolour($modern, PortSeries::STOCK['in'], PortSeries::STOCK['out']) === $modern);
    $differentRrd = $modern;
    $differentRrd[1] = 'DEF:ds1raw=synthetic/port-id2.rrd:OUTOCTETS:AVERAGE';
    T::ok('unrelated series from different ports are not recolored', PortSeries::recolour($differentRrd, $in, $out) === $differentRrd);
    $custom = $modern;
    $custom[6] = 'LINE1.25:ds0#123456:In';
    T::ok('new caller-selected colors are retained', PortSeries::recolour($custom, $in, $out)[6] === $custom[6]);

    $surround = ['DEF:inbits=x.rrd:INOCTETS:AVERAGE', 'COMMENT:bps      Now', 'GPRINT:inbits:LAST:%6.2lf%s', 'HRULE:percentilehigh#FF0000:Highest', 'LINE1:percentile_in#aa0000', 'LINE2:ilsl#44aa55:\'In Linear Prediction\\n\':dashes=8', 7];
    $mixed = array_merge(array_slice($surround, 0, 3), $stock('', 'bits'), array_slice($surround, 3));
    $got = PortSeries::recolour($mixed, $in, $out);
    T::ok('options around them are untouched, and so is their order', array_merge(array_slice($surround, 0, 3), $want('', 'bits'), array_slice($surround, 3)) === $got);

    T::ok('lower-case hex in the stock options still matches', PortSeries::recolour(['AREA:inbits#90b040:'], $in, $out) === ['AREA:inbits#AA0002:']);
    T::ok('palette entries are applied as given, upper-cased', PortSeries::recolour(['AREA:inbits#90B040:'], ['aaaaaa', 'bbbbbb', 'cccccc'], null) === ['AREA:inbits#BBBBBB:']);

    T::group('port graph colours: what must not be touched');
    $same = fn (array $o, $i = null, $u = null) => PortSeries::recolour($o, $i ?? ['AA0001', 'AA0002', 'AA0003'], $u ?? ['BB0001', 'BB0002', 'BB0003']) === $o;
    T::ok('a colour that is not the stock literal is left alone (a caller chose it)', $same(['AREA:inbits#CDEB8B:', 'LINE:dout' . 'bits#000099:Out']));
    T::ok('a stock literal on the wrong role is left alone', $same(['AREA:inbits#608720:', 'AREA:inbits_max#90B040:', 'LINE:inbits#D7FFC7:In ']));
    T::ok('a stock "in" colour on an out series is left alone', $same(['AREA:doutbits#90B040:']));
    T::ok('a LINE of the _max series is left alone', $same(['LINE:inbits_max#608720:']));
    T::ok('other series names are left alone (generic_duplex, generic_simplex, ...)', $same(['AREA:in#90B040:', 'AREA:in_max#D7FFC7:', 'AREA:dout#8080C0:', 'AREA:ifInOctets#90B040:', 'AREA:inbitsX#90B040:']));
    T::ok('other commands are left alone', $same(['HRULE:inbits#90B040:', 'GPRINT:inbits#90B040:', 'LINE1:inbits#90B040:', 'XAREA:inbits#90B040:', ' AREA:inbits#90B040:']));
    T::ok('a longer hex or no hex is left alone', $same(['AREA:inbits#90B0401234:', 'AREA:inbits#90B04:', 'AREA:inbits:']));
    T::ok('already recoloured options are left alone (idempotent)', PortSeries::recolour(PortSeries::recolour($stock('', 'bits'), $in, $out), $in, $out) === $want('', 'bits'));
    T::ok('non-string entries survive', $same([1, null, ['AREA:inbits#90B040:'], 1.5, true]));

    T::group('port graph colours: a palette that cannot be used');
    foreach ([
        'null' => null, 'a string' => 'AA0001', 'an empty list' => [], 'two tones' => ['AA0001', 'AA0002'],
        'a non-hex tone' => ['AA0001', 'zzzzzz', 'AA0003'], 'a tone with a #' => ['#AA0001', 'AA0002', 'AA0003'],
        'a tone with alpha' => ['AA0001', 'AA0002', 'AA000388'], 'a short tone' => ['AA0001', 'AA002', 'AA0003'],
        'a number' => [111111, 222222, 333333], 'nested' => [['AA0001'], 'AA0002', 'AA0003'], 'an injection' => ['AA0001', 'AA0002', "AA0003:\nHRULE"], 'a tone with a trailing newline' => ['AA0001', 'AA0002', "AA0003\n"],
    ] as $label => $bad) {
        T::ok("$label leaves the series as core drew them", PortSeries::recolour($stock('', 'bits'), $bad, $bad) === $stock('', 'bits'));
    }
    $half = PortSeries::recolour($stock('', 'bits'), $in, null);
    T::ok('a usable "in" and an unusable "out" recolours only "in"', array_slice($half, 0, 3) === array_slice($want('', 'bits'), 0, 3) && array_slice($half, 3) === array_slice($stock('', 'bits'), 3));
    T::ok('a list with more than three tones uses the first three', PortSeries::recolour(['LINE:inbits#608720:In '], ['AA0001', 'AA0002', 'AA0003', 'AA0004'], null) === ['LINE:inbits#AA0003:In ']);
    T::ok('a list with keys is read in order', PortSeries::recolour(['LINE:inbits#608720:In '], ['x' => 'AA0001', 'y' => 'AA0002', 'z' => 'AA0003'], null) === ['LINE:inbits#AA0003:In ']);

    T::group('port graph colours: is it safe to subclass core\'s store?');
    $ok = fn (string $c) => PortSeriesSupport::compatible($c);
    T::ok('a store with graph(array): string is accepted', $ok('PS_Good'));
    T::ok('a class that does not exist is refused', ! $ok('PS_Missing_' . bin2hex(random_bytes(3))));
    foreach (['PS_NoMethod' => 'no graph()', 'PS_Final' => 'a final class', 'PS_FinalMethod' => 'a final graph()', 'PS_Static' => 'a static graph()',
        'PS_Private' => 'a private graph()', 'PS_Untyped' => 'an untyped parameter', 'PS_NoReturnType' => 'no return type', 'PS_TwoParams' => 'a second parameter',
        'PS_NullableReturn' => 'a nullable return', 'PS_ObjectReturn' => 'a different return type', 'PS_Nullable' => 'a nullable parameter',
        'PS_Ctor' => 'a constructor that needs arguments', 'PS_Abstract' => 'an abstract class'] as $class => $why) {
        T::ok("$why is refused", ! $ok($class));
    }
    T::ok('the real store is refused outside LibreNMS (not loaded)', ! PortSeriesSupport::compatible());
    T::group('port graph colours: the new backend contract');
    T::ok('the known backend interface is accepted', PortSeriesSupport::backendCompatible(PS_BackendGood::class));
    T::ok('the xport backend is accepted only by its own contract', PortSeriesSupport::backendXportCompatible(PS_BackendXport::class) && ! PortSeriesSupport::backendCompatible(PS_BackendXport::class));
    T::ok('a changed xport signature is refused', ! PortSeriesSupport::backendXportCompatible(PS_BackendXportWrong::class));
    T::ok('an added interface method is refused', ! PortSeriesSupport::backendCompatible(PS_BackendExtra::class));
    T::ok('a changed graph signature is refused', ! PortSeriesSupport::backendCompatible(PS_BackendWrongGraph::class));
    T::ok('a class and an absent interface are refused', ! PortSeriesSupport::backendCompatible(PS_Good::class) && ! PortSeriesSupport::backendCompatible('PS_BackendMissing'));
}
