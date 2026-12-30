#!/usr/bin/env python3
# SPDX-License-Identifier: EUPL-1.2
# SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
"""Write the components block of sigrid.yaml from sigrid.components.yaml.

sigrid.components.yaml lists the functional components in order, and a file
belongs to the first component whose patterns match it. The scan instead wants
every file to match exactly one component, so this script gives each component
an exclude list of the earlier patterns that would also claim its files. It
checks that every lib/ and src/ file (lib/Migration excepted, which the scan
skips) then lands in exactly one component.

Usage: python3 scripts/sigrid-components.py [--check]
  --check  exit 1 when sigrid.yaml's block differs from what would be written.
"""

import re
import subprocess
import sys
from pathlib import Path

import yaml

ROOT = Path(__file__).resolve().parent.parent
MAP = ROOT / 'sigrid.components.yaml'
TARGET = ROOT / 'sigrid.yaml'
BEGIN = '# BEGIN GENERATED components: scripts/sigrid-components.py writes this block from sigrid.components.yaml. Do not edit by hand.'
END = '# END GENERATED components'


def measured_files():
	"""The tracked files the components must cover, as the scan sees their paths."""
	out = subprocess.check_output(['git', 'ls-files'], cwd=ROOT, text=True).split('\n')
	keep = re.compile(r'(lib/.*[.]php|src/.*[.](js|vue|ts)|appinfo/[^/]*[.]php|templates/.*[.]php)$')
	return ['larpinq/' + f for f in out if keep.match(f) and not f.startswith('lib/Migration/')]


def matches(patterns, path):
	return any(re.fullmatch(p, path) for p in patterns)


def components():
	"""Each component with its includes and the earlier patterns it must exclude."""
	blocks = yaml.safe_load(MAP.read_text())['components']
	names = [b['name'] for b in blocks]
	if len(names) != len(set(names)):
		sys.exit('sigrid.components.yaml: every component name must appear once')

	files = measured_files()
	result = []
	earlier = []
	for block in blocks:
		mine = [f for f in files if matches(block['include'], f)]
		exclude = [p for p in earlier if any(re.fullmatch(p, f) for f in mine)]
		result.append({'name': block['name'], 'include': block['include'], 'exclude': exclude})
		earlier += block['include']

	problems = []
	for f in files:
		owners = [c['name'] for c in result if matches(c['include'], f) and not matches(c['exclude'], f)]
		if len(owners) != 1:
			problems.append(f'{f}: {owners or "no component"}')
	if problems:
		sys.exit('Every file needs exactly one component:\n  ' + '\n  '.join(problems))
	return result


def block():
	lines = [BEGIN, 'components:']
	for c in components():
		lines.append(f'  - name: {c["name"]}')
		lines.append('    include:')
		lines += [f'      - "{p}"' for p in c['include']]
		if c['exclude']:
			lines.append('    exclude:')
			lines += [f'      - "{p}"' for p in c['exclude']]
	lines.append(END)
	return '\n'.join(lines)


def main():
	text = TARGET.read_text()
	start, end = text.find(BEGIN), text.find(END)
	if start < 0 or end < 0:
		sys.exit('sigrid.yaml has no generated components block')
	new = text[:start] + block() + text[end + len(END):]
	if '--check' in sys.argv:
		if new != text:
			print('sigrid.yaml components block is stale: run python3 scripts/sigrid-components.py')
			return 1
		return 0
	TARGET.write_text(new)
	return 0


if __name__ == '__main__':
	sys.exit(main())
