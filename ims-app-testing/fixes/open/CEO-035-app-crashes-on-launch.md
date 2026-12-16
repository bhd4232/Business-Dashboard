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
| Status | open |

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

- Fixed on:
- Branch / commit:
- What changed:
- Files:
- How it was checked:
