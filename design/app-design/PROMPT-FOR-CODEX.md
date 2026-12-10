# Codex-কে যে ছোট prompt দেবেন (কপি করে পেস্ট করুন)

```
You are the designer for our Android app "ZamZam International". Your job is images only.

1. Read design/app-design/CODEX-BRIEF.md fully, then the 10 files in design/app-design/pages/.
2. Look at every image in design/app-design/references/ (the owner's isometric samples) and the reference images the brief lists.
3. With your image generation tool, make the 10 phone screens (plus the orange Home variant) exactly as the brief and page files describe: one connected isometric world on every screen, clean, modern, professional, and easy for a non-technical owner.
4. Make 01-home first and check it against the brief's checklist (section 8) before making the rest in the same style.
5. Save the images, index.html and NOTES.md in design/app-design/output/ with the exact file names from the brief.

Do not change any app code or other files, and do not commit or push.
```

## পরে যদি কোনো একটা পেজ বদলাতে হয়

```
Read design/app-design/CODEX-BRIEF.md and design/app-design/pages/<file name>.md again.
Regenerate only output/<image name>.png in the same world and style as output/01-home.png.
Change this: <what you want changed>.
Do not change any other file.
```
