{{--
    The order summary card as a real PDF page (owner request 2026-11-13): these partials are its sections, drawn one
    after the other by App\Services\OrderSummaryCardPdfService (mPDF, which shapes Bangla). Everything is text and
    vector shapes, so the page is sharp at any zoom and the "Track your Parcel" button is a real link. The look
    follows the card picture the browser draws: navy title band, orange accent, two detail cards, the items table,
    note + totals, thank-you line.

    Sizes are in pt; the page is 540 pt wide, so a pt here is half a pixel of the card picture. mPDF cannot round
    the corners of a table cell, so the rounded boxes (cards, button, due box, items header) are drawn by the
    service behind the text; their cells are left without a background here.
--}}
body { font-family: anekbangla; font-size: 13pt; color: #0f172a; margin: 0; padding: 0; }
table { border-collapse: separate; border-spacing: 0; }
td { vertical-align: top; padding: 0; }
.muted { color: #64748b; }
.card-title { font-size: 11pt; font-weight: bold; color: #0f2a43; line-height: 13pt; }
.label { color: #64748b; font-size: 11.5pt; }
.item-name { font-weight: normal; font-size: 14pt; line-height: 1.3; }
