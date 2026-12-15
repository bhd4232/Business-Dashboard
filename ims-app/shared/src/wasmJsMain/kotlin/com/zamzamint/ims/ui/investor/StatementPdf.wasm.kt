@file:OptIn(ExperimentalWasmJsInterop::class)

package com.zamzamint.ims.ui.investor

import com.zamzamint.ims.data.InvestorHome
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.platform.time.DateTimeFormatter
import com.zamzamint.ims.platform.time.LocalDate
import com.zamzamint.ims.platform.time.Locale

/*
 * The web app's statement: the same page as the Android PDF (brand, title, date, the rows on screen,
 * the four summary figures), laid out as A4 in the browser's print view. On iPhone the print sheet's
 * Share button saves it as a PDF (Files) or sends it (WhatsApp, Mail).
 */
actual suspend fun shareStatement(t: StatementPdfText, rows: List<List<String>>, summary: InvestorHome?, shown: String) {
    val today = localDigits(LocalDate.now().format(DateTimeFormatter.ofPattern("d MMM yyyy", Locale.getDefault())))
    val html = StringBuilder()
    html.append("<div class='zz-brand'>").append(esc(t.brand)).append("</div>")
    html.append("<div class='zz-head'><b>").append(esc(t.title)).append("</b><span>").append(esc("${t.made} $today")).append("</span></div>")
    html.append("<div class='zz-shown'>").append(esc(shown)).append("</div>")
    if (summary != null) {
        val values = listOf(summary.capitalAtWork, summary.totalInvested, summary.profitReceived, summary.profitPending)
        html.append("<div class='zz-sum'>")
        t.summary.forEachIndexed { i, label ->
            html.append("<div><span>").append(esc(label)).append("</span><b>")
                .append(esc(localDigits(Money.full(values[i], summary.currency)))).append("</b></div>")
        }
        html.append("</div>")
    }
    html.append("<table><thead><tr>")
    t.columns.forEachIndexed { i, c -> html.append(if (i == 3) "<th class='r'>" else "<th>").append(esc(c)).append("</th>") }
    html.append("</tr></thead><tbody>")
    if (rows.isEmpty()) html.append("<tr><td colspan='4' class='m'>").append(esc(t.empty)).append("</td></tr>")
    rows.forEach { r ->
        html.append("<tr><td>").append(esc(r[0])).append("</td><td>").append(esc(r[1]))
            .append("</td><td class='m'>").append(esc(r[2])).append("</td><td class='r'><b>")
            .append(esc(localDigits(r[3]))).append("</b></td></tr>")
    }
    html.append("</tbody></table>")
    jsPrint(html.toString(), "statement-${LocalDate.now()}")
}

private fun esc(s: String): String =
    s.replace("&", "&amp;").replace("<", "&lt;").replace(">", "&gt;").replace("\"", "&quot;").replace("'", "&#39;")

/** Puts [html] in a print-only layer over the app, opens the print sheet, then removes it. */
private fun jsPrint(html: String, title: String) {
    js(
        """(function(){
            var style = document.getElementById('zz-print-style');
            if (!style) {
                style = document.createElement('style');
                style.id = 'zz-print-style';
                style.textContent = "#zz-print{display:none}" +
                    "@media print{@page{size:A4;margin:14mm}body>*:not(#zz-print){display:none!important}" +
                    "#zz-print{display:block;font-family:'Noto Sans Bengali','Plus Jakarta Sans',sans-serif;color:#121212;font-size:10pt}" +
                    "#zz-print .zz-brand{font-size:18pt;font-weight:700}" +
                    "#zz-print .zz-head{display:flex;justify-content:space-between;margin-top:4pt}#zz-print .zz-head span,#zz-print .zz-shown,#zz-print .m{color:#6B7075}" +
                    "#zz-print .zz-shown{margin:4pt 0 12pt}" +
                    "#zz-print .zz-sum{display:flex;margin-bottom:12pt}#zz-print .zz-sum div{flex:1;display:flex;flex-direction:column}#zz-print .zz-sum span{color:#6B7075}" +
                    "#zz-print table{width:100%;border-collapse:collapse}#zz-print th{text-align:left;border-bottom:0.8pt solid #DDD;padding:0 0 4pt}" +
                    "#zz-print td{border-bottom:0.8pt solid #DDD;padding:5pt 4pt 5pt 0}#zz-print .r{text-align:right}}";
                document.head.appendChild(style);
            }
            var old = document.getElementById('zz-print');
            if (old) old.remove();
            var layer = document.createElement('div');
            layer.id = 'zz-print';
            layer.innerHTML = html;
            document.body.appendChild(layer);
            var oldTitle = document.title;
            document.title = title;
            var done = function(){ document.title = oldTitle; layer.remove(); window.removeEventListener('afterprint', done); };
            window.addEventListener('afterprint', done);
            setTimeout(function(){ window.print(); }, 50);
        })()""",
    )
}
