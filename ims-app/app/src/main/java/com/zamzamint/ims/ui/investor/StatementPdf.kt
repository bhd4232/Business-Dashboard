package com.zamzamint.ims.ui.investor

import android.content.Context
import android.content.Intent
import android.graphics.Paint
import android.graphics.Typeface
import android.graphics.pdf.PdfDocument
import androidx.compose.runtime.Composable
import androidx.compose.ui.res.stringResource
import androidx.core.content.FileProvider
import com.zamzamint.ims.R
import com.zamzamint.ims.data.InvestorHome
import com.zamzamint.ims.data.Money
import java.io.File
import java.time.LocalDate
import java.time.format.DateTimeFormatter
import java.util.Locale

/*
 * The account statement as a PDF (INV-006/012): exactly the rows on the Activity page (after its
 * filters), with the summary figures from Home on top. Made on the phone from what the server
 * sent; nothing is added up here. Shared to any app (WhatsApp, e-mail, print).
 */

/** The words of the PDF, read once in the app's language. */
class StatementPdfText(
    val title: String,
    val brand: String,
    val made: String,
    val columns: List<String>,
    val summary: List<String>,
    val empty: String,
    val share: String,
)

@Composable
fun statementPdfText() = StatementPdfText(
    title = stringResource(R.string.fin_pdf_title),
    brand = stringResource(R.string.inv_brand),
    made = stringResource(R.string.fin_pdf_made_on),
    columns = listOf(
        stringResource(R.string.fin_r_date), stringResource(R.string.fin_pdf_what),
        stringResource(R.string.fin_r_project), stringResource(R.string.fin_pdf_amount),
    ),
    summary = listOf(
        stringResource(R.string.capital_at_work), stringResource(R.string.total_invested),
        stringResource(R.string.profit_received), stringResource(R.string.profit_pending),
    ),
    empty = stringResource(R.string.empty_list),
    share = stringResource(R.string.fin_share),
)

/** Writes the PDF into the app's shared documents folder and returns it. */
/** [shown] says which rows these are ("P-001 · Last 3 months"), so a filtered PDF is never read as the whole account. */
fun writeStatementPdf(context: Context, t: StatementPdfText, rows: List<List<String>>, summary: InvestorHome?, shown: String): File {
    val pageW = 595
    val pageH = 842
    val margin = 40f
    val doc = PdfDocument()
    val ink = Paint().apply { isAntiAlias = true; textSize = 10f; color = 0xFF121212.toInt() }
    val muted = Paint(ink).apply { color = 0xFF6B7075.toInt() }
    val bold = Paint(ink).apply { typeface = Typeface.DEFAULT_BOLD }
    val big = Paint(bold).apply { textSize = 18f }
    val line = Paint().apply { color = 0xFFDDDDDD.toInt(); strokeWidth = 0.8f }
    val colX = listOf(margin, margin + 78f, margin + 230f, pageW - margin)

    var number = 0
    var page: PdfDocument.Page? = null
    var y = 0f

    fun fit(text: String, width: Float, p: Paint): String {
        if (p.measureText(text) <= width) return text
        var s = text
        while (s.isNotEmpty() && p.measureText("$s…") > width) s = s.dropLast(1)
        return "$s…"
    }

    fun header() {
        page?.let(doc::finishPage)
        number += 1
        val pg = doc.startPage(PdfDocument.PageInfo.Builder(pageW, pageH, number).create())
        page = pg
        val c = pg.canvas
        y = margin + 10f
        c.drawText(t.brand, margin, y, big)
        y += 18f
        c.drawText(t.title, margin, y, bold)
        val today = localDigits(LocalDate.now().format(DateTimeFormatter.ofPattern("d MMM yyyy", Locale.getDefault())))
        c.drawText("${t.made} $today", pageW - margin - muted.measureText("${t.made} $today"), y, muted)
        y += 16f
        c.drawText(fit(shown, pageW - 2 * margin, muted), margin, y, muted)
        y += 22f
        if (number == 1 && summary != null) {
            val values = listOf(summary.capitalAtWork, summary.totalInvested, summary.profitReceived, summary.profitPending)
            val w = (pageW - 2 * margin) / 4
            t.summary.forEachIndexed { i, label ->
                c.drawText(fit(label, w - 6, muted), margin + i * w, y, muted)
                c.drawText(localDigits(Money.full(values[i], summary.currency)), margin + i * w, y + 14f, bold)
            }
            y += 34f
        }
        t.columns.forEachIndexed { i, col ->
            val x = if (i == 3) colX[3] - bold.measureText(col) else colX[i]
            c.drawText(col, x, y, bold)
        }
        y += 6f
        c.drawLine(margin, y, pageW - margin, y, line)
        y += 14f
    }

    header()
    if (rows.isEmpty()) page!!.canvas.drawText(t.empty, margin, y, muted)
    rows.forEach { r ->
        if (y > pageH - margin) header()
        val c = page!!.canvas
        c.drawText(fit(r[0], 74f, ink), colX[0], y, ink)
        c.drawText(fit(r[1], 148f, ink), colX[1], y, ink)
        c.drawText(fit(r[2], colX[3] - colX[2] - 90f, muted), colX[2], y, muted)
        val amount = localDigits(r[3])
        c.drawText(amount, colX[3] - bold.measureText(amount), y, bold)
        y += 7f
        c.drawLine(margin, y, pageW - margin, y, line)
        y += 15f
    }
    page?.let(doc::finishPage)

    val dir = File(context.cacheDir, "documents").apply { mkdirs() }
    val file = File(dir, "statement-${LocalDate.now()}.pdf")
    file.outputStream().use { doc.writeTo(it) }
    doc.close()
    return file
}

/** Opens the share sheet with the PDF. */
fun sharePdf(context: Context, file: File, title: String) {
    val uri = FileProvider.getUriForFile(context, context.packageName + ".files", file)
    val send = Intent(Intent.ACTION_SEND).setType("application/pdf").putExtra(Intent.EXTRA_STREAM, uri).addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION)
    context.startActivity(Intent.createChooser(send, title))
}
