#!/usr/bin/env python3
"""Build every static LLCT website from its sources + core/data/company.json.
   python3 build.py            → all sites
   python3 build.py ae o2iot   → only those
Then commit + push: the Raspberry Pi picks up the change within 5 minutes (pi/deploy.sh --auto)."""
import subprocess, sys, pathlib
ROOT = pathlib.Path(__file__).resolve().parent
SITES = ['nexora', 'ae', 'o2iot']          # llct.net is WordPress — not built here
for s in (sys.argv[1:] or SITES):
    print(f'== {s}')
    subprocess.run([sys.executable, str(ROOT / 'sites' / s / 'build.py')], check=True)
