#!/usr/bin/env python3
"""Compare a synthetic graph-data response with a skin's traffic ramps."""
import json
import sys

data_path, conf_path, skin, graph_type = sys.argv[1:]
try:
    with open(data_path, encoding='utf-8') as f:
        data = json.load(f)
    series = {s['key']: s for s in data['series']}
    if not data['timestamps']:
        raise ValueError('fixture did not produce graph data')
    with open(conf_path, encoding='utf-8') as f:
        palette = {key: json.loads(value) for key, value in
                   (line.strip().split('=', 1) for line in f if line.startswith('graph_colours.'))}
    errors = []
    if graph_type == 'device_bits':
        for direction, ramp in (('in', 'greens'), ('out', 'purples')):
            stack = [s for s in series.values() if s['key'].startswith(direction + '_') and s['stacked']]
            if (len(stack) != 2 or any(s['invert'] != (direction == 'out') or
                    not any(v is not None for v in s['avg']) for s in stack)):
                raise ValueError(f'expected two populated {direction} stack series')
            expected = ['#' + color.upper() for color in palette['graph_colours.' + ramp][:2]]
            for field in ('color', 'fillColor'):
                actual = [s[field].upper() for s in stack]
                if actual != expected:
                    errors.append(f'{direction} {field}: expected {expected}, got {actual}')
    else:
        for direction in ('in', 'out'):
            if not any(v is not None for v in series[direction]['avg']):
                raise ValueError(f'fixture did not produce {direction} series data')
            colors = palette['graph_colours.port_' + direction]
            if not isinstance(colors, list) or len(colors) != 3 or not all(isinstance(c, str) for c in colors):
                raise ValueError('expected a three-color palette')
            for field, expected in zip(('maxFillColor', 'fillColor', 'color'), colors):
                actual = series[direction][field]
                if not isinstance(actual, str) or actual.upper() != '#' + expected.upper():
                    errors.append(f'{direction} {field}: expected #{expected}, got {actual}')
    if errors:
        print('FAIL:', skin + ':', '; '.join(errors), file=sys.stderr)
        sys.exit(1)
except (OSError, ValueError, KeyError, TypeError, AttributeError) as exc:
    print('FAIL:', skin + ': invalid graph response or palette:', exc, file=sys.stderr)
    sys.exit(1)
print('ok:', skin, 'interactive', graph_type, 'colors follow its palette')
