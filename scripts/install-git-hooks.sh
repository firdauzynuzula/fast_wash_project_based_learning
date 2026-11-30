#!/bin/sh
# ==============================================================================
# FAST WASH: INSTALASI GIT HOOKS LOKAL (BASH / POSIX)
# ==============================================================================
set -e

echo "Mengonfigurasi core.hooksPath ke .githooks..."
git config core.hooksPath .githooks

# Pastikan izin eksekusi aktif pada sistem berbasis Unix / POSIX
if [ -d ".githooks" ]; then
  chmod +x .githooks/* 2>/dev/null || true
fi

hp=$(git config --get core.hooksPath || true)
if [ "$hp" = ".githooks" ]; then
  echo "[BERHASIL] Git hooks Fast Wash aktif di direktori '$hp'."
else
  echo "[GAGAL] core.hooksPath gagal dikonfigurasi." >&2
  exit 1
fi
