#!/usr/bin/env bash
# ==============================================================================
# Sea College Dive Club — Deterministic Native Android APK Builder (API 35)
# Compiles, aligns, and signs `SeaCollege-ERP-v3.8.apk` -> `assets/erp/downloads/sea-college-erp.apk`
# ==============================================================================
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
SRC_DIR="${ROOT_DIR}/docs/android-apk"
OUT_DIR="${ROOT_DIR}/assets/erp/downloads"
BUILD_TMP="$(mktemp -d /tmp/sc_apk_build_XXXXXX)"
trap 'rm -rf "${BUILD_TMP}"' EXIT

SDK_ROOT="${ANDROID_SDK_ROOT:-/opt/android-sdk}"
BUILD_TOOLS="${SDK_ROOT}/build-tools/35.0.0"
PLATFORM_JAR="${SDK_ROOT}/platforms/android-35/android.jar"

mkdir -p "${OUT_DIR}"

# 1) Generate multi-density launcher & round medallion icons from official Sea College crest
python3 - "${ROOT_DIR}/assets/images/logo.png" "${SRC_DIR}/res" <<'PY'
import os, sys
from PIL import Image, ImageDraw

logo_path, res_dir = sys.argv[1], sys.argv[2]
src = Image.open(logo_path).convert("RGBA")

sizes = {
    "mipmap-mdpi": 48,
    "mipmap-hdpi": 72,
    "mipmap-xhdpi": 96,
    "mipmap-xxhdpi": 144,
    "mipmap-xxxhdpi": 192,
}

for folder, px in sizes.items():
    out_f = os.path.join(res_dir, folder)
    os.makedirs(out_f, exist_ok=True)

    # Square padded medallion icon
    bg = Image.new("RGBA", (px, px), (6, 21, 38, 255))
    pad = max(2, int(px * 0.04))
    resized = src.resize((px - 2 * pad, px - 2 * pad), Image.Resampling.LANCZOS)
    bg.paste(resized, (pad, pad), resized)
    bg.save(os.path.join(out_f, "ic_launcher.png"), "PNG", optimize=True)

    # Circular masked round icon
    round_img = Image.new("RGBA", (px, px), (0, 0, 0, 0))
    mask = Image.new("L", (px, px), 0)
    draw = ImageDraw.Draw(mask)
    draw.ellipse((0, 0, px - 1, px - 1), fill=255)
    full_logo = src.resize((px, px), Image.Resampling.LANCZOS)
    circle_bg = Image.new("RGBA", (px, px), (255, 255, 255, 255))
    circle_bg.paste(full_logo, (0, 0), full_logo)
    round_img.paste(circle_bg, (0, 0), mask)
    round_img.save(os.path.join(out_f, "ic_launcher_round.png"), "PNG", optimize=True)
PY

# 2) Compile resources with aapt2 & generate R.java + base APK
mkdir -p "${BUILD_TMP}/compiled_res" "${BUILD_TMP}/gen" "${BUILD_TMP}/classes" "${BUILD_TMP}/dex"
"${BUILD_TOOLS}/aapt2" compile --dir "${SRC_DIR}/res" -o "${BUILD_TMP}/compiled_res/res.zip"

"${BUILD_TOOLS}/aapt2" link \
  -I "${PLATFORM_JAR}" \
  --manifest "${SRC_DIR}/AndroidManifest.xml" \
  --java "${BUILD_TMP}/gen" \
  -o "${BUILD_TMP}/unaligned.apk" \
  --auto-add-overlay \
  "${BUILD_TMP}/compiled_res/res.zip"

# 3) Compile Java sources against Android API 35 SDK
javac --release 11 \
  -cp "${PLATFORM_JAR}" \
  -d "${BUILD_TMP}/classes" \
  "${BUILD_TMP}/gen/com/seacollegediveclub/erp/R.java" \
  "${SRC_DIR}/src/com/seacollegediveclub/erp/MainActivity.java"

# 4) Convert JVM bytecode to Dalvik DEX (`classes.dex`) via d8
CLASS_FILES=()
while IFS= read -r -d '' cf; do
  CLASS_FILES+=("${cf}")
done < <(find "${BUILD_TMP}/classes" -name "*.class" -print0)

"${BUILD_TOOLS}/d8" \
  --lib "${PLATFORM_JAR}" \
  --min-api 24 \
  --output "${BUILD_TMP}/dex" \
  "${CLASS_FILES[@]}"

# 5) Add classes.dex into APK archive and 4-byte align with zipalign
python3 - "${BUILD_TMP}/unaligned.apk" "${BUILD_TMP}/dex/classes.dex" <<'PY'
import sys, zipfile
apk_path, dex_path = sys.argv[1], sys.argv[2]
with zipfile.ZipFile(apk_path, "a", compression=zipfile.ZIP_DEFLATED) as zf:
    zf.write(dex_path, "classes.dex")
PY

"${BUILD_TOOLS}/zipalign" -f -p 4 "${BUILD_TMP}/unaligned.apk" "${BUILD_TMP}/aligned.apk"

# 6) Sign with v1 + v2 + v3 Android APK signature schemes (keystore kept outside git repo!)
KEYSTORE_PATH="${SC_APK_KEYSTORE:-/tmp/sea_college_release_signing.jks}"
KEY_PASS="${SC_APK_KEY_PASS:-SeaCollegeApkSign2026}"
if [[ ! -f "${KEYSTORE_PATH}" ]]; then
  keytool -genkeypair \
    -v \
    -keystore "${KEYSTORE_PATH}" \
    -storepass "${KEY_PASS}" \
    -keypass "${KEY_PASS}" \
    -alias seacollege \
    -keyalg RSA \
    -keysize 2048 \
    -validity 10000 \
    -dname "CN=Sea College Dive Club, OU=Mobile ERP, O=Sea College Dive Club, L=Sharm El Sheikh, ST=South Sinai, C=EG" >/dev/null 2>&1
fi

FINAL_APK="${OUT_DIR}/sea-college-erp.apk"
"${BUILD_TOOLS}/apksigner" sign \
  --ks "${KEYSTORE_PATH}" \
  --ks-key-alias seacollege \
  --ks-pass "pass:${KEY_PASS}" \
  --key-pass "pass:${KEY_PASS}" \
  --v1-signing-enabled true \
  --v2-signing-enabled true \
  --v3-signing-enabled true \
  --out "${FINAL_APK}" \
  "${BUILD_TMP}/aligned.apk"

"${BUILD_TOOLS}/apksigner" verify --verbose "${FINAL_APK}"

SHA256_SUM="$(sha256sum "${FINAL_APK}" | awk '{print $1}')"
SIZE_BYTES="$(stat -c%s "${FINAL_APK}")"
echo "✅ Built & Verified Signed Android APK: ${FINAL_APK} (${SIZE_BYTES} bytes, sha256=${SHA256_SUM})"
