# ==============================================================================
# FAST WASH: INSTALASI GIT HOOKS LOKAL (POWERSHELL)
# ==============================================================================
$ErrorActionPreference = 'Stop'

Write-Host "Mengonfigurasi core.hooksPath ke .githooks..." -ForegroundColor Cyan
git config core.hooksPath .githooks

$hp = git config --get core.hooksPath
if ($hp -eq '.githooks') {
    Write-Host "[BERHASIL] Git hooks Fast Wash aktif di direktori '$hp'." -ForegroundColor Green
    Write-Host "Daftar hook terpasang:" -ForegroundColor Gray
    Get-ChildItem -File .githooks | ForEach-Object { Write-Host " - $($_.Name)" -ForegroundColor Gray }
} else {
    Write-Error "[GAGAL] core.hooksPath gagal dikonfigurasi."
}
