#!/usr/bin/env python3
"""Build every static LLCT website from its sources + core/data/company.json.
   Every run bumps the version in core/VERSION (shown at the bottom of every page); --no-bump to keep it.
   python3 build.py            → all sites
   python3 build.py ae o2iot   → only those
Then commit + push: the Raspberry Pi picks up the change within 5 minutes (pi/deploy.sh --auto)."""
import subprocess, sys, pathlib
ROOT = pathlib.Path(__file__).resolve().parent
VF = ROOT / 'core' / 'VERSION'
if '--no-bump' not in sys.argv:
    ma, mi, pa = (VF.read_text().strip().split('.') + ['0', '0'])[:3]
    VF.write_text(f'{ma}.{mi}.{int(pa) + 1}\n')
sys.argv = [a for a in sys.argv if a != '--no-bump']
print('version', VF.read_text().strip())
SITES = ['nexora', 'ae', 'o2iot']          # llct.net is WordPress — not built here
for s in (sys.argv[1:] or SITES):
    print(f'== {s}')
    subprocess.run([sys.executable, str(ROOT / 'sites' / s / 'build.py')], check=True)
