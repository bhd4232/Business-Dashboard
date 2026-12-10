# Executive Command Center — পূর্ণ রূপ দেওয়ার পরিকল্পনা (মালিক, 2026-12-10)

> মালিকের কথা (বাংলায় বলা, এখানে সংক্ষেপে)। প্রতিটা কাজ ERP-তে যা আছে তা-ই অ্যাপে সহজ করে আনা। **নতুন business rule বা নতুন হিসাব বানানো যাবে না**: web-এর service, permission আর নিয়ম ব্যবহার করতে হবে।

## ০. মূল নীতি
- Command Center-এর হোমে কোনো company chip ("All / Sample Company / Second Company") থাকবে না। হোমের সব টাইল সব company-র জন্য একসাথে।
- Company কোথায় দেখাবে: যে module-এর ভেতরে company আলাদা করা দরকার (যেমন Warehouse, Mailbox), সেখানে ভেতরে।
- এখানে company মানে মালিকের সব business: Noor Solar, ZamZam International, ZamZam Gadget, Tasnim Net Industry ইত্যাদি, যতগুলো ERP-তে সক্রিয় আছে।
- Website-এর বড় কাজ এখন নয়। আগে পুরো অ্যাপ তৈরি হবে, তারপর Website।

## ১. Warehouse পূর্ণ করা → **বড় agent A** (`agent-prompts/A-warehouse.md`)
1. **ওপরে company কলাম:** কোন company-র আমদানি বা পারচেজ এখন চলছে, তা দেখাবে। চাপলে সেই company-র তালিকা খুলবে।
2. **"+" দিয়ে নতুন পারচেজ:** web-এর `CreatePurchase`-এর নিয়মে।
3. **In-transit-এর প্রতিটা ধাপে কাজ করা সহজ হবে:** ধাপগুলো হলো Factory pickup, China port ইত্যাদি। কে, কী, কখন হ্যান্ডেল করে, তা সহজ করে দেখাতে হবে। এখন শুধু দেখা যায়।
4. **LC-র কাজ অ্যাপ থেকে:** LC update, LC-র কাগজ upload, নতুন LC। web-এর `LcFileService` আর `/trade`-এর নিয়মে।
5. মালিক নিজে Warehouse-এ কিছু UI বদলেছেন। সেগুলো রেখে আরও উন্নত করতে হবে।

## ২. Investment ঠিক করা
- ✅ **নিজে (2026-12-10):** Groups পেজে Running / Open / Closed চাপলে শুধু সেই group দেখায়।
- **ছোট agent C** (`agent-prompts/C-investment-polish.md`): Projects পেজে চলমান বা শেষ হওয়া project আলাদা করা। Investment Center-এ চলমান group আর project-এর সংখ্যা চাপা যাবে, চাপলে তালিকা খুলবে।

## ৩. Office (= "Approvals" ট্যাব) — মালিককে বোঝানো হলো
- সারাদিনের যত কাজ অনুমোদনের অপেক্ষায় থাকে, সব এখানে জমা হয়। যেমন: টাকা নিশ্চিত করা, KYC যাচাই, investor-এর অনুরোধ, নতুন আবেদন, লাভ প্রস্তাব, payout।
- এখান থেকে এক চাপে কাজ শেষ করা যায়।
- মালিক দেখে বলবেন আর কী লাগবে। আপাতত বদল নেই।

## ৪. Mailbox পূর্ণ করা → **বড় agent B** (`agent-prompts/B-mailbox.md`)
1. **ওপরে উজ্জ্বল company বাটন:** "কোন company-র জন্য ইমেইল লিখবেন?" বাছাই করলে সেই company-র ERP-তে থাকা সব mailbox দেখাবে। ERP-র সাথে পুরো dynamic সংযোগ থাকবে।
2. **এটাই আসল mailbox:** ERP-র সব mailbox এখানে থাকবে।
3. **Rich text লেখা:** bold, list, link। শুধু সাধারণ লেখা নয়।
4. **Attachment পাঠানো আর পড়া:** ERP-তে `OutboundEmailService::addAttachment()` আছে।
5. **নোটিফিকেশন চালু বা বন্ধ:** ERP-তে mailbox-এর `notify` setting আছে। চালু থাকলে Firebase দিয়ে ফোনে push আসবে (C8 হয়ে গেছে)।

## ৫. কাজের ভাগ
| কে | কী | branch |
|---|---|---|
| নিজে (মূল agent) | নোট, CEO হোম থেকে chip সরানো, Groups ফিল্টার, agent-দের কাজ merge করে ফোনে দেখা | `feature/ims-mobile-app` |
| বড় agent A | Warehouse পূর্ণ করা | `feature/ims-app-warehouse` |
| বড় agent B | Mailbox পূর্ণ করা | `feature/ims-app-mailbox` |
| ছোট agent C | Investment-এর বাকি ঘষামাজা | `feature/ims-app-investment-polish` |

**শেষ হলে:** মূল agent প্রতিটা branch normal merge করে ফোনে দেখবে। `main`-এ যাবে শুধু মালিকের স্পষ্ট হ্যাঁ পেলে।
