# CEO-035 — App crashes immediately on launch (`NoClassDefFoundError: com.zamzamint.ims.R$string`)

| | |
|---|---|
| Side | CEO / Investor / Staff / Manager (All — crashes before sign-in) |
| Severity | P1 blocker |
| Type | broken |
| Page | App launch / Sign-in screen |
| Found | 2026-12-16, report `reports/2026-12-16-release-check.md`, step 0 |
| Sign-in mode | Real (crashed before sign-in) |
| Screenshot | `reports/shots/2026-12-16-release-check/01-launch-crash.png` |
| Status | fixed — waiting for the phone re-check |

## What happened

1. Pulled `main` (`ac610bc8`) and built `assembleDebug` in `ims-app/` (`BUILD SUCCESSFUL`).
2. Installed `app\build\outputs\apk\debug\app-debug.apk` on Nokia G10 via ADB (uninstalled the previous differently-signed `com.zamzamint.app` first, then `adb install` succeeded).
3. Launched `com.zamzamint.app`. The white splash logo showed briefly, then Android showed **"ZamZam One has stopped"** / **"ZamZam One keeps stopping"**.
4. Repeated launches (after granting `POST_NOTIFICATIONS` and via `am start -n com.zamzamint.app/com.zamzamint.ims.MainActivity`) crashed identically before reaching the sign-in screen. Checks A–F could not run.

## What was expected

The app opens cleanly to the sign-in screen so checks A–F can be run.

## Why it matters

I cannot even open the app on my phone — it stops right on startup before I can sign in or check anything.

## Error log (only for crashes / errors)

```
12-16 15:53:15.282 18423 18423 E AndroidRuntime: FATAL EXCEPTION: main
12-16 15:53:15.282 18423 18423 E AndroidRuntime: Process: com.zamzamint.app, PID: 18423
12-16 15:53:15.282 18423 18423 E AndroidRuntime: java.lang.NoClassDefFoundError: Failed resolution of: Lcom/zamzamint/ims/R$string;
12-16 15:53:15.282 18423 18423 E AndroidRuntime: 	at com.zamzamint.ims.ImsAppKt.<clinit>(ImsApp.kt:432)
12-16 15:53:15.282 18423 18423 E AndroidRuntime: 	at com.zamzamint.ims.ComposableSingletons$AppRootKt.lambda__427202742$lambda$0(AppRoot.kt:31)
...
12-16 15:53:15.284 18423 18423 E AndroidRuntime: Caused by: java.lang.ClassNotFoundException: Didn't find class "com.zamzamint.ims.R$string" on path: DexPathList[[zip file "/data/app/~~7AMcDAlkTSWiZEy3rfrqoA==/com.zamzamint.app-jaMxyoT_79sJxz38zG2AnQ==/base.apk"],nativeLibraryDirectories=[/data/app/~~7AMcDAlkTSWiZEy3rfrqoA==/com.zamzamint.app-jaMxyoT_79sJxz38zG2AnQ==/lib/arm64, /data/app/~~7AMcDAlkTSWiZEy3rfrqoA==/com.zamzamint.app-jaMxyoT_79sJxz38zG2AnQ==/base.apk!/lib/arm64-v8a, /system/lib64, /system/system_ext/lib64]]
```

## Seen again

- 

---

## Fix notes (filled in by Claude when fixed — tester leaves this empty)

- Fixed on: 2026-12-16
- Branch / commit: `claude/great-brown-hlvafu` (the commit after `Merge test report`)
- What changed: the app's texts / pictures class made by Compose Multiplatform was named `R` (`com.zamzamint.ims.R`). Android's library packaging drops every class called `R` / `R$…` from the code that goes into the APK (it treats them as Android's own resource classes), so the app compiled but `R$string` was missing on the phone and the first screen crashed. The class is now `Res`; the screens keep writing `R.string.x` through `import com.zamzamint.ims.Res as R`. The bug came in with the move to shared Android + iPhone code (2026-12-15), not with the 2026-12-16 fine-tune. CI now fails if the APK does not hold `Res$string`.
- Files: `ims-app/shared/build.gradle.kts` (`nameOfResClass = "Res"`), every shared `.kt` file that uses `R.` (import alias), `.github/workflows/ims-app.yml` (new step "Check the APK holds the app's texts").
- How it was checked: `assembleDebug` built in the cloud; the APK's code holds `com/zamzamint/ims/Res$string` and no reference to the old `com/zamzamint/ims/R`; `:shared:testAndroidHostTest` and the web build pass. The cloud has no phone or emulator: re-run `05-RELEASE-CHECK-2026-12-16.md` on the phone.
