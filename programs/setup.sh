#!/usr/bin/env bash
# Voicemail as text, and call notes ("bash setup.sh notes" adds them). Both run on this server; no sound goes to another company.
# Usage: bash programs/setup.sh [notes] [data folder]     Run it as the user the website runs as.
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"; NOTES=no; DATA="$HERE/../data"
for a in "$@"; do if [ "$a" = notes ]; then NOTES=yes; else DATA="$a"; fi; done
umask 077; mkdir -p "$DATA/voicemail-text/models"
cp "$HERE"/voicemail-text/*.py "$DATA/voicemail-text/"
python3 -m venv "$DATA/voicemail-text/venv"
"$DATA/voicemail-text/venv/bin/pip" install -q --upgrade pip faster-whisper
"$DATA/voicemail-text/venv/bin/python" - "$DATA/voicemail-text/models" <<'P'
import sys
from faster_whisper import WhisperModel
WhisperModel('large-v3-turbo', device='cpu', compute_type='int8', download_root=sys.argv[1])
P
echo "Voicemail as text is ready."
if [ "$NOTES" = yes ]; then
  mkdir -p "$DATA/call-notes/models"; cp "$HERE"/call-notes/*.py "$DATA/call-notes/"
  python3 -m venv "$DATA/call-notes/venv"
  "$DATA/call-notes/venv/bin/pip" install -q --upgrade pip llama-cpp-python
  for n in 1 2; do f="qwen2.5-7b-instruct-q4_k_m-0000$n-of-00002.gguf"; [ -s "$DATA/call-notes/models/$f" ] || { curl -fL --retry 3 -o "$DATA/call-notes/models/$f.part" "https://huggingface.co/Qwen/Qwen2.5-7B-Instruct-GGUF/resolve/main/$f" && mv "$DATA/call-notes/models/$f.part" "$DATA/call-notes/models/$f"; }; done
  echo "Call notes are ready."
fi
