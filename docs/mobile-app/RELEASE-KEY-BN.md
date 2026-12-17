# Release key বানানো (মালিকের জন্য, বাংলায়)

> **২০২৬-১২-১৬ থেকে এই ফাইলের পদ্ধতি আর লাগবে না।** অ্যাপের release key বানানো হয়ে গেছে (`zamzam-release.jks`, alias `zamzam`)। সেটা কোথায় রাখা আছে আর release কীভাবে যায়, দেখুন `docs/mobile-app/RELEASES.md`। নিচের key আর বানাবেন না: দুটো key থাকলে ফোনের অ্যাপ আপডেট হবে না।

এই key দিয়ে অ্যাপে সই করা হয়। **হারালে Play Store-এ অ্যাপ আর update করা যাবে না।** তাই বানিয়ে ৩ জায়গায় রাখুন। key বা পাসওয়ার্ড কখনো chat-এ, GitHub-এ বা কাউকে পাঠাবেন না।

## ১. key বানান (আপনার PC-তে, PowerShell-এ)
```powershell
& "C:\Users\USER\tools\jdk-21.0.13.1+2\bin\keytool.exe" -genkeypair -v -keystore "$env:USERPROFILE\zamzam-ims-release.jks" -alias zamzamims -keyalg RSA -keysize 2048 -validity 10000
```
পাসওয়ার্ড চাইবে: একটা লম্বা পাসওয়ার্ড দিন, **কাগজে বা password manager-এ লিখে রাখুন**। নাম/দেশ ইত্যাদি যা খুশি দিতে পারেন।

## ২. নিরাপদে রাখুন
- file `zamzam-ims-release.jks`-এর copy রাখুন: পেনড্রাইভ + অন্য একটা জায়গা (যেমন নিজের private cloud)।
- পাসওয়ার্ড password manager-এ।
- repo-র ভেতরে রাখবেন না।

## ৩. fingerprint বের করুন (এটা গোপন নয়)
```powershell
& "C:\Users\USER\tools\jdk-21.0.13.1+2\bin\keytool.exe" -list -v -keystore "$env:USERPROFILE\zamzam-ims-release.jks" -alias zamzamims
```
`SHA256:` লাইনের লম্বা কোড (AA:BB:CC:...) কপি করে আমাকে দিন। সার্ভারের `IMS_ANDROID_CERT_SHA256` setting-এ বসবে (VPS agent বসাবে)।

## ৪. build-এর জন্য file
`ims-app\keystore.properties` নামে একটা file বানান (git এটা নেবে না):
```
storeFile=C:/Users/USER/zamzam-ims-release.jks
storePassword=আপনার-পাসওয়ার্ড
keyAlias=zamzamims
keyPassword=আপনার-পাসওয়ার্ড
```
এরপর `assembleRelease` সই করা অ্যাপ বানাবে।

> Play Store-এ "Play App Signing" চালু করলে Google নিজের key-ও রাখে; তখন Play Console-এর "App signing" পাতার SHA-256-ও assetlinks-এ যোগ করতে হবে (কমা দিয়ে)।
