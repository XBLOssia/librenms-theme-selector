#!/usr/bin/env python3
"""Compare a synthetic port graph-data response with a skin's three-tone ramps."""
import json
import sys

data_path, conf_path, skin = sys.argv[1:]
try:
    with open(data_path, encoding='utf-8') as f:
        data = json.load(f)
    series = {s['key']: s for s in data['series']}
    if not data['timestamps'] or not all(any(v is not None for v in series[key]['avg']) for key in ('in', 'out')):
        raise ValueError('fixture did not produce both series of graph data')
    with open(conf_path, encoding='utf-8') as f:
        palette = dict(line.strip().split('=', 1) for line in f
                       if line.startswith(('graph_colours.port_in=', 'graph_colours.port_out=')))
    errors = []
    for direction in ('in', 'out'):
        colors = json.loads(palette['graph_colours.port_' + direction])
        if not isinstance(colors, list) or len(colors) != 3 or not all(isinstance(c, str) for c in colors):
            raise ValueError('expected a three-color palette')
        for field, expected in zip(('maxFillColor', 'fillColor', 'color'), colors):
            actual = series[direction][field]
            if not isinstance(actual, str) or actual.upper() != '#' + expected.upper():
                errors.append(f'{direction} {field}: expected #{expected}, got {actual}')
    if errors:
        print('FAIL:', skin + ':', '; '.join(errors), file=sys.stderr)
        sys.exit(1)
except (OSError, ValueError, KeyError, TypeError) as exc:
    print('FAIL:', skin + ': invalid graph response or palette:', exc, file=sys.stderr)
    sys.exit(1)
print('ok:', skin, 'interactive port colors follow its palette')
