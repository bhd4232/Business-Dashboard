package com.zamzamint.ims.ui.investor

import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import androidx.compose.runtime.Composable
import com.zamzamint.ims.platform.stringResource
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.InvestorHome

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

/**
 * Makes the statement and hands it on. Android: a PDF drawn on the phone (unchanged), shared to any
 * app (WhatsApp, e-mail, print). Web: the same page in the browser's print view, where the iPhone
 * saves it as a PDF or shares it. [shown] says which rows these are ("P-001 · Last 3 months"),
 * so a filtered statement is never read as the whole account.
 */
expect suspend fun shareStatement(t: StatementPdfText, rows: List<List<String>>, summary: InvestorHome?, shown: String)
