# Builds a signed release APK and publishes it as the next GitHub release.
# The installed app (Updater.kt) checks the latest release on start and offers the new APK.
#
# Run from ims-app:   .\release.ps1
# Needs: release.env next to this script (copy release.env.example), gh logged in (gh auth status).
# Release tags are plain integers (2, 3, 4 ...) and equal the APK's versionCode.

# Not 'Stop': Windows PowerShell 5.1 then treats any stderr line of gh / gradlew (progress, warnings,
# "release not found" before the first release) as a fatal error. Every step checks its exit code instead.
$ErrorActionPreference = 'Continue'
Set-Location $PSScriptRoot

# 1. Load KEY=VALUE lines from release.env into this process's environment. Values are never printed.
$envFile = Join-Path $PSScriptRoot 'release.env'
if (-not (Test-Path $envFile)) { throw "release.env not found. Copy release.env.example to release.env and fill it in." }
foreach ($line in Get-Content $envFile) {
    $t = $line.Trim()
    if ($t -eq '' -or $t.StartsWith('#') -or -not $t.Contains('=')) { continue }
    $i = $t.IndexOf('=')
    $name = $t.Substring(0, $i).Trim()
    $value = $t.Substring($i + 1).Trim().Trim('"').Trim("'")
    Set-Item -Path "Env:$name" -Value $value
}
foreach ($k in 'KEYSTORE_PATH', 'KEYSTORE_PASSWORD', 'KEY_ALIAS', 'KEY_PASSWORD') {
    if (-not (Get-Item "Env:$k" -ErrorAction SilentlyContinue).Value) { throw "$k is empty in release.env." }
}
if (-not (Test-Path $env:KEYSTORE_PATH)) { throw "KEYSTORE_PATH does not point at a file." }

# The repository the releases go to (and that the app checks): the public, APK-only repository.
# Must match the default in app/build.gradle.kts. UPDATE_REPO in release.env overrides both.
if (-not $env:UPDATE_REPO) { $env:UPDATE_REPO = 'bhd4232/zamzam-one-releases' }
$repo = $env:UPDATE_REPO

# 2. Next version = latest release tag + 1, at least 2 (installed builds without VERSION_CODE are 1).
$last = 0
$tag = gh release view --repo $repo --json tagName -q .tagName 2>$null
if ($LASTEXITCODE -eq 0 -and $tag) {
    if (-not [int]::TryParse($tag.Trim(), [ref]$last)) { throw "Latest release tag '$tag' in $repo is not a number." }
}
$global:LASTEXITCODE = 0
$next = [Math]::Max($last + 1, 2)
$env:VERSION_CODE = "$next"
Write-Host "Building version $next for $repo ..."

# 3. Signed release build.
& .\gradlew.bat assembleRelease
if ($LASTEXITCODE -ne 0) { throw "assembleRelease failed (exit $LASTEXITCODE)." }
$apk = 'app\build\outputs\apk\release\app-release.apk'
if (-not (Test-Path $apk)) { throw "$apk not found: the build was not signed. Check release.env." }

# 4. Publish.
gh release create "$next" $apk --repo $repo --title "v$next" --notes "App version $next"
if ($LASTEXITCODE -ne 0) { throw "gh release create failed (exit $LASTEXITCODE)." }

Write-Host "Released version $next ($repo)."
