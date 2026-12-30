#!/usr/bin/env bash
# Voicemail as text. "notes" adds call notes, "voice" adds a natural voice for the phone menu. All run on this server; no sound goes to another company.
# Usage: bash programs/setup.sh [notes] [voice] [data folder]     Run it as the user the website runs as.
set -euo pipefail
HERE="$(cd "$(dirname "$0")" && pwd)"; NOTES=no; VOICE=no; DATA="$HERE/../data"
for a in "$@"; do if [ "$a" = notes ]; then NOTES=yes; elif [ "$a" = voice ]; then VOICE=yes; else DATA="$a"; fi; done
umask 077; mkdir -p "$DATA/voicemail-text/models" "$DATA/line-voice/models"
cp "$HERE"/line-voice/*.py "$DATA/line-voice/"
cp "$HERE"/voicemail-text/*.py "$DATA/voicemail-text/"
python3 -m venv "$DATA/voicemail-text/venv"
"$DATA/voicemail-text/venv/bin/pip" install -q --upgrade pip faster-whisper
"$DATA/voicemail-text/venv/bin/python" - "$DATA/voicemail-text/models" <<'P'
import sys
from faster_whisper import WhisperModel
WhisperModel('large-v3-turbo', device='cpu', compute_type='int8', download_root=sys.argv[1])
P
echo "Voicemail as text is ready."
if [ "$VOICE" = yes ]; then
  python3 -m venv "$DATA/line-voice/venv"
  "$DATA/line-voice/venv/bin/pip" install -q --upgrade pip av kokoro-onnx misaki num2words spacy https://github.com/explosion/spacy-models/releases/download/en_core_web_sm-3.8.0/en_core_web_sm-3.8.0-py3-none-any.whl
  for f in kokoro-v1.0.onnx voices-v1.0.bin; do [ -s "$DATA/line-voice/models/$f" ] || { curl -fL --retry 3 -o "$DATA/line-voice/models/$f.part" "https://github.com/thewh1teagle/kokoro-onnx/releases/download/model-files-v1.0/$f" && mv "$DATA/line-voice/models/$f.part" "$DATA/line-voice/models/$f"; }; done
  echo "The voice of the phone menu is ready."
fi
if [ "$NOTES" = yes ]; then
  mkdir -p "$DATA/call-notes/models"; cp "$HERE"/call-notes/*.py "$DATA/call-notes/"
  python3 -m venv "$DATA/call-notes/venv"
  "$DATA/call-notes/venv/bin/pip" install -q --upgrade pip llama-cpp-python
  for n in 1 2; do f="qwen2.5-7b-instruct-q4_k_m-0000$n-of-00002.gguf"; [ -s "$DATA/call-notes/models/$f" ] || { curl -fL --retry 3 -o "$DATA/call-notes/models/$f.part" "https://huggingface.co/Qwen/Qwen2.5-7B-Instruct-GGUF/resolve/main/$f" && mv "$DATA/call-notes/models/$f.part" "$DATA/call-notes/models/$f"; }; done
  echo "Call notes are ready."
fi
