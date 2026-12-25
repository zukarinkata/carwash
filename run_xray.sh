#!/bin/sh
# ============================================================
#  Xray کارواش — اجرای دستی در Android / KSWeb / Termux
#  ابتدا از پنل ربات تلگرام فایل runtime/xray/config.json را تولید کنید.
# ============================================================

XRAY_BIN="${XRAY_BIN:-xray}"
SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"
CONFIG_FILE="${XRAY_CONFIG:-$SCRIPT_DIR/runtime/xray/config.json}"

if ! command -v "$XRAY_BIN" >/dev/null 2>&1; then
    echo "[ERROR] دستور xray پیدا نشد."
    echo "اگر مسیر خاصی دارد، این متغیر را تنظیم کنید:"
    echo "  XRAY_BIN=/path/to/xray sh $0"
    exit 1
fi

if [ ! -f "$CONFIG_FILE" ]; then
    echo "[ERROR] فایل config پیدا نشد: $CONFIG_FILE"
    echo "ابتدا در پنل تلگرام دکمه تولید فایل config Xray را بزنید."
    exit 1
fi

"$XRAY_BIN" run -config "$CONFIG_FILE"
