<?php

use Xblossia\ThemeSelector\Graph\InteractivePortSeries;

function test_interactive_port_series(): void
{
    T::group('interactive graph: port series colors');
    $in = ['AA0001', 'AA0002', 'AA0003'];
    $out = ['BB0001', 'BB0002', 'BB0003'];
    $data = ['timestamps' => [1], 'series' => [
        ['key' => 'in', 'stacked' => false, 'color' => '#A0D050', 'fillColor' => '#90B040', 'maxFillColor' => '#3A4D2488', 'percentileColor' => '#A0D050', 'avg' => [123]],
        ['key' => 'out', 'stacked' => false, 'color' => '#A0A0E0', 'fillColor' => '#8080C0', 'maxFillColor' => '#35355A', 'percentileColor' => '#FFFFFF', 'avg' => [456]],
        ['key' => 'other', 'stacked' => false, 'color' => '#A0D050'],
    ]];
    $got = InteractivePortSeries::recolour($data, $in, $out);
    T::ok('both series use their skin ramps, preserving alpha', $got['series'][0]['maxFillColor'] === '#AA000188'
        && $got['series'][0]['fillColor'] === '#AA0002' && $got['series'][0]['color'] === '#AA0003'
        && $got['series'][1]['maxFillColor'] === '#BB0001' && $got['series'][1]['fillColor'] === '#BB0002' && $got['series'][1]['color'] === '#BB0003');
    T::ok('percentile follows the line only when originally the same', $got['series'][0]['percentileColor'] === '#AA0003' && $got['series'][1]['percentileColor'] === '#FFFFFF');
    T::ok('data and unrelated series are unchanged', $got['timestamps'] === [1] && $got['series'][0]['avg'] === [123] && $got['series'][2] === $data['series'][2]);
    T::ok('invalid palettes leave the response alone', InteractivePortSeries::recolour($data, ['broken'], null) === $data);
    $custom = $data;
    $custom['series'][0]['color'] = '#123456';
    T::ok('a custom upstream color is preserved', InteractivePortSeries::recolour($custom, $in, $out)['series'][0]['color'] === '#123456');
    $stacked = $data;
    $stacked['series'][0]['stacked'] = true;
    T::ok('stacked series retain their configured ramps', InteractivePortSeries::recolour($stacked, $in, null) === $stacked);
    T::ok('unexpected responses are unchanged', InteractivePortSeries::recolour(['error' => 'not a graph'], $in, $out) === ['error' => 'not a graph']);
}
