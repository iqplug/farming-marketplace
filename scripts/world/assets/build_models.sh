#!/usr/bin/env bash
# Builds Farm World's CC0 models: FBX (Quaternius, CC0 1.0) -> GLB -> optimised GLB in world/models/, plus
# world/models/LICENSES/ and world/models/manifest.json. Runs on a developer machine, NOT on the host (the zip ships
# only the finished .glb files). Needs: git, node, tools/build/node_modules (npm i in tools/build), FBX2glTF.
#   SRC=<clone of github.com/beep2bleep/FreeAssetsByKenneyNLandQuaternius> FBX2GLTF=<path to FBX2glTF> scripts/world/assets/build_models.sh
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../../.." && pwd)"
SRC="${SRC:?set SRC to the asset mirror clone}"
FBX2GLTF="${FBX2GLTF:?set FBX2GLTF to the FBX2glTF binary}"
GT="$ROOT/tools/build/node_modules/.bin/gltf-transform"
OUT="$ROOT/world/models"; TMP="$(mktemp -d)"
PACK="FreeModels by Quaternius[Patreon]"
mkdir -p "$OUT/LICENSES"
( cd "$SRC" && git checkout HEAD -- "$PACK/License.txt" ) && cp "$SRC/$PACK/License.txt" "$OUT/LICENSES/quaternius-cc0.txt"
echo '[' > "$TMP/manifest"
first=1
while IFS='|' read -r name path tier ratio extra; do
  name="$(echo "$name" | xargs)"; [ -z "$name" ] || [[ "$name" == \#* ]] && continue
  path="$(echo "$path" | sed -E "s/^ +| +$//g")"; tier="$(echo "$tier" | xargs)"; ratio="$(echo "$ratio" | xargs)"
  ( cd "$SRC" && git checkout HEAD -- "$PACK/$path" )
  "$FBX2GLTF" --binary --input "$SRC/$PACK/$path" --output "$TMP/$name" >/dev/null
  in="$TMP/$name.glb"; [ -f "$in" ] || in="$TMP/${name}_out/$name.glb"
  extra="$(echo "${extra:-}" | sed -E "s/^ +| +$//g")"; post=()
  case "$extra" in
    tex=*) t="${extra#tex=}"; ( cd "$SRC" && git checkout HEAD -- "$PACK/$t" ); post=(--texture "$SRC/$PACK/$t") ;;
    col=*) post=(--colors "${extra#col=}") ;;
  esac
  if [ ${#post[@]} -gt 0 ]; then ( cd "$ROOT/tools/build" && node post_model.mjs "$in" "$TMP/$name.p.glb" "${post[@]}" ); in="$TMP/$name.p.glb"; fi
  "$GT" dedup "$in" "$TMP/$name.a.glb" >/dev/null
  "$GT" weld "$TMP/$name.a.glb" "$TMP/$name.w.glb" >/dev/null
  ( cd "$ROOT/tools/build" && node keep_anims.mjs "$TMP/$name.w.glb" "$TMP/$name.b.glb" >/dev/null )   # no combat clips
  if [ "$ratio" != "1" ]; then "$GT" simplify "$TMP/$name.b.glb" "$TMP/$name.c.glb" --ratio "$ratio" --error 0.002 >/dev/null; else cp "$TMP/$name.b.glb" "$TMP/$name.c.glb"; fi
  "$GT" resample "$TMP/$name.c.glb" "$TMP/$name.d.glb" >/dev/null
  "$GT" prune "$TMP/$name.d.glb" "$TMP/$name.e.glb" >/dev/null
  "$GT" meshopt "$TMP/$name.e.glb" "$OUT/$name.glb" --level medium >/dev/null
  bytes=$(stat -c%s "$OUT/$name.glb")
  [ $first -eq 1 ] && first=0 || echo ',' >> "$TMP/manifest"
  printf '{"name":"%s","file":"%s.glb","bytes":%s,"tier":"%s","source":"Quaternius, %s","licence":"CC0 1.0","licence_file":"LICENSES/quaternius-cc0.txt"}' \
    "$name" "$name" "$bytes" "$tier" "$(echo "$path" | sed 's/"/\\"/g')" >> "$TMP/manifest"
  echo "ok  $name  $bytes bytes  ($tier)"
done < "$ROOT/scripts/world/assets/models.txt"
# Image-based light for Medium/High (pmndrs/assets, CC0 1.0): one small EXR per time of day
ENV="$ROOT/world/env"; mkdir -p "$ENV"
PM="$ROOT/tools/build/node_modules/@pmndrs/assets"
cp "$PM/LICENSE" "$OUT/LICENSES/pmndrs-assets-cc0.txt"
for h in dawn sky sunset night; do
  node -e 'const fs=require("fs");const s=fs.readFileSync(process.argv[1],"utf8");const b64=s.slice(s.indexOf("base64,")+7,s.lastIndexOf("\x27"));fs.writeFileSync(process.argv[2],Buffer.from(b64,"base64"))' "$PM/hdri/$h.exr.js" "$ENV/$h.exr"
  bytes=$(stat -c%s "$ENV/$h.exr")
  printf ',\n{"name":"env_%s","file":"../env/%s.exr","bytes":%s,"tier":"med","source":"pmndrs/assets 1.7.0, hdri/%s","licence":"CC0 1.0","licence_file":"LICENSES/pmndrs-assets-cc0.txt"}' "$h" "$h" "$bytes" "$h" >> "$TMP/manifest"
  echo "ok  env/$h.exr  $bytes bytes"
done
echo ']' >> "$TMP/manifest"
node -e 'const fs=require("fs");const m=JSON.parse(fs.readFileSync(process.argv[1],"utf8"));fs.writeFileSync(process.argv[2],JSON.stringify({generated:new Date().toISOString().slice(0,10),models:m},null,1)+"\n")' "$TMP/manifest" "$OUT/manifest.json"
rm -rf "$TMP"
echo "wrote $OUT/manifest.json"
