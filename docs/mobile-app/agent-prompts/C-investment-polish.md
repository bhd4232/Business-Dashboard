# Task C (small agent): Investment polish

**Branch:** `feature/ims-app-investment-polish` (start: `git fetch origin`, `git checkout -b feature/ims-app-investment-polish origin/feature/ims-mobile-app`). First read `_COMMON.md`. App code only, unless step 3 needs a field the server does not send.

**Already done (do not redo):** on the Groups page (`ui/pages/GroupScreens.kt`), tapping Running / Open / Closed shows only those groups.

## What to do
1. **Projects page** (`ui/pages/InvestmentManageScreens.kt`, `ProjectsScreen`): status chips at the top (All / Running / Open / Ended, whatever statuses the server sends). Tapping one shows only those projects. The numbers in the Bento summary at the top can also be tapped to do the same.
2. **Investment Center** (`ui/home/HomeScreens.kt`, `InvestmentBody`): one small tile each for "Running groups" and "Running projects" showing the count. Tapping opens the Groups or Projects page with that status already picked (pass the status in the route, e.g. `groups?status=running`). Make the counts from the data the existing lists already send. If they are not there, add a count to `OfficeController`'s investment-center response from the same queries the lists use, with a test.
3. Make sure the Bangla strings fit on a 360dp-wide screen (Nokia G10).

## Done means
`assembleDebug` builds, `CHANGELOG.md` and `UPDATE_NOTES.md` are updated, then commit and push to `feature/ims-app-investment-polish`. Report in short Bangla.
