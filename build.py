#!/usr/bin/env python3
"""Build every static LLCT website from its sources + core/data/company.json.
   Every run bumps the version in core/VERSION (shown at the bottom of every page); --no-bump to keep it.
   python3 build.py            → all sites
   python3 build.py ae o2iot   → only those
   python3 build.py --zip      → also make upload-ready zips in dist/ for the Dev console (http://192.168.10.250/dev):
                                 nexora-v1.2.3.zip, ae-v1.2.3.zip, o2iot-v1.2.3.zip, shared-v1.2.3.zip, dev-v1.2.3.zip
Then commit + push: the Raspberry Pi picks up the change within 5 minutes (pi/deploy.sh --auto)."""
import subprocess, sys, pathlib, zipfile, os
ROOT = pathlib.Path(__file__).resolve().parent
VF = ROOT / 'core' / 'VERSION'
if '--no-bump' not in sys.argv:
    ma, mi, pa = (VF.read_text().strip().split('.') + ['0', '0'])[:3]
    VF.write_text(f'{ma}.{mi}.{int(pa) + 1}\n')
MAKE_ZIP = '--zip' in sys.argv
sys.argv = [a for a in sys.argv if a not in ('--no-bump', '--zip')]
print('version', VF.read_text().strip())
(ROOT / 'dev' / 'VERSION').write_text(VF.read_text())   # the Dev console shows the same version
SITES = ['nexora', 'ae', 'o2iot']          # llct.net is WordPress — not built here
for s in [a for a in (sys.argv[1:] or SITES) if a not in ('shared', 'dev')]:
    print(f'== {s}')
    subprocess.run([sys.executable, str(ROOT / 'sites' / s / 'build.py')], check=True)

if MAKE_ZIP:
    ver = VF.read_text().strip(); dist = ROOT / 'dist'; dist.mkdir(exist_ok=True)
    def pack(name, parts):
        out = dist / f'{name}-v{ver}.zip'
        with zipfile.ZipFile(out, 'w', zipfile.ZIP_DEFLATED) as z:
            for src, prefix in parts:
                for f in sorted(src.rglob('*')):
                    if f.is_file() and '__pycache__' not in f.parts and f.name != '.DS_Store':
                        z.write(f, prefix + f.relative_to(src).as_posix())
        print(f'zip  {out.relative_to(ROOT)}  ({out.stat().st_size // 1024} KB)')
    for s in [a for a in (sys.argv[1:] or SITES) if a not in ('shared', 'dev')]:
        pack(s, [(ROOT / 'sites' / s / 'public', '')])
    if not sys.argv[1:] or 'shared' in sys.argv[1:]:
        tmp = ROOT / 'dist' / '.VERSION'; tmp.write_text(ver + '\n')
        out = dist / f'shared-v{ver}.zip'
        with zipfile.ZipFile(out, 'w', zipfile.ZIP_DEFLATED) as z:
            for base, prefix in [(ROOT / 'core' / 'api', 'api/'), (ROOT / 'core' / 'data', 'data/')]:
                for f in sorted(base.rglob('*')):
                    if f.is_file(): z.write(f, prefix + f.relative_to(base).as_posix())
            z.write(tmp, 'api/VERSION')
        tmp.unlink(); print(f'zip  {out.relative_to(ROOT)}  ({out.stat().st_size // 1024} KB)')
    if not sys.argv[1:] or 'dev' in sys.argv[1:]:
        pack('dev', [(ROOT / 'dev', '')])
    print('Upload these in the Dev console › Deploy:  http://192.168.10.250/dev  (office network)')
