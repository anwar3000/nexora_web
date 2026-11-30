#!/usr/bin/env bash
# Downloads the o2iot.ae photos and PDFs (listed in pi/o2iot-media.txt) that are missing on the Pi.
# They are large, so they are not in git; deploy.sh never deletes them.
#
# IMPORTANT: run this BEFORE o2iot.ae is switched to the Pi in Cloudflare (setup.sh does it automatically),
# while https://o2iot.ae is still the old server. After the switch, point it at the old server instead:
#   sudo O2_MEDIA_SRC=http://OLD-SERVER-IP O2_MEDIA_HOST=o2iot.ae /opt/llct-sites/pi/fetch-o2-media.sh
# or copy the old assets/images + assets/files folders into /var/www/html/o2iot/assets/ by hand.
set -uo pipefail
REPO=${LLCT_REPO:-/opt/llct-sites}
DEST=${LLCT_WEB:-/var/www/html}/o2iot
SRC=${O2_MEDIA_SRC:-https://o2iot.ae}
HOSTHDR=()
[[ -n "${O2_MEDIA_HOST:-}" ]] && HOSTHDR=(-H "Host: $O2_MEDIA_HOST")

got=0; missing=0; failed=0
while read -r path; do
  [[ -z "$path" || "$path" == \#* ]] && continue
  if [[ -s "$DEST/$path" ]]; then continue; fi
  missing=$((missing+1))
  mkdir -p "$(dirname "$DEST/$path")"
  if curl -fsSL --max-time 300 "${HOSTHDR[@]}" -o "$DEST/$path.part" "$SRC/$path"; then
    mv "$DEST/$path.part" "$DEST/$path"; got=$((got+1))
  else
    rm -f "$DEST/$path.part"; failed=$((failed+1)); echo "  could not download $path"
  fi
done < "$REPO/pi/o2iot-media.txt"
chown -R root:www-data "$DEST/assets" 2>/dev/null || true
echo "o2iot media: $missing missing, $got downloaded, $failed failed"
