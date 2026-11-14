# Fund Transfers — approved compact section design

**Status:** approved by the owner on 2026-11-14 and implemented in production
on `feature/erp-pages-pilot`. The implementation is tested by
`tests/Feature/FundTransfersWidgetTest.php`; production screenshots are in
`docs/design/vouchers-pilot/fund-transfers/`.

## Direction

- Fund Transfers is **one folded ledger card below the Vouchers list**, not another table.
- Closed state: title + live pending/month summary + chevron.
- Open state: compact rows with transfer/date/requester, from → to, amount/cost and status.
- One primary **Approve** action and a `⋯` menu for **Reject**.
- Phone: the same card stacked; no table header, search or filter chrome.
- The Vouchers list remains the main surface; the section does not add a second page or navigation.
- `New transfer` opens the existing voucher form with Fund Transfer selected.
- `?ftStatus=pending|approved|rejected` deep-links from the summary cards, opens the fold and filters it.

## Files

- `index.html`
- `fund-transfers-board.png`
- `fund-transfers-desktop.png`
- `fund-transfers-phone-closed.png`
- `fund-transfers-phone-expanded.png`

## Scope note

The owner used the phrase “Fund Source”. The implemented section is the
**Fund Transfers** ledger under Vouchers, which is the visible old table on that
page. The separate Fund Sources master page is retired and has no registered
route.
