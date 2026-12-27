package com.zamzamint.ims.ui.pages

import com.zamzamint.ims.*
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.LazyListScope
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.ModalBottomSheet
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.runtime.staticCompositionLocalOf
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.widthIn
import androidx.compose.ui.layout.Layout
import androidx.compose.ui.layout.layoutId
import androidx.compose.ui.unit.Constraints
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.Repository
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.platform.stringResource
import com.zamzamint.ims.ui.components.BentoCard
import com.zamzamint.ims.ui.components.CeoIcons
import com.zamzamint.ims.ui.components.ImsSheetHandle
import com.zamzamint.ims.ui.components.ImsSheetShape
import com.zamzamint.ims.ui.components.LimeActionButton
import com.zamzamint.ims.ui.components.Pastel
import com.zamzamint.ims.ui.components.PastelBadge
import com.zamzamint.ims.ui.components.PickDateField
import com.zamzamint.ims.ui.components.SoftChip
import com.zamzamint.ims.ui.components.SoftListRow
import com.zamzamint.ims.ui.components.SoftSearchField
import com.zamzamint.ims.ui.components.StatusPill
import com.zamzamint.ims.ui.components.TintPillButton
import com.zamzamint.ims.ui.components.pressable
import com.zamzamint.ims.ui.staff.QuoteFormBody
import com.zamzamint.ims.ui.staff.QuoteFormLook
import com.zamzamint.ims.ui.staff.QuoteSection
import com.zamzamint.ims.ui.theme.Ims

/**
 * "New quotation" from the CEO Command Center (owner 2026-12-26: the CEO look, one form). The form,
 * its checks and its save are the staff portal's QuoteFormBody (QuotationService on the server);
 * only the look is the CEO's: PageFrame, white Bento cards, pastel badges, soft chips, sheets.
 */
@Composable
fun CeoQuotationFormScreen(
    session: Session,
    repo: Repository,
    companyId: Long,
    onBack: () -> Unit,
    onSignedOut: () -> Unit,
    onSaved: (companyId: Long, id: Long) -> Unit,
) {
    PageFrame(stringResource(R.string.cq_new), session, onBack) {
        if (com.zamzamint.ims.ui.desktop.isDesktop()) {
            // Desktop: the form at a comfortable width (DESKTOP-WEB-PLAN.md §4: forms max ~720 dp), centred.
            Box(Modifier.fillMaxSize(), contentAlignment = Alignment.TopCenter) {
                Box(Modifier.widthIn(max = com.zamzamint.ims.ui.desktop.CeoFormWidth).fillMaxSize()) {
                    QuoteFormBody(session, repo, companyId, editId = null, look = CeoQuoteLook, onSignedOut = onSignedOut, onSaved = onSaved)
                }
            }
        } else {
            QuoteFormBody(session, repo, companyId, editId = null, look = CeoQuoteLook, onSignedOut = onSignedOut, onSaved = onSaved)
        }
    }
}

/** Inside a form section on a desktop: short one-line fields pair up two to a row. */
private val LocalPairFields = staticCompositionLocalOf { false }

private const val HALF = "quote-half-field"

/** A ColumnScope for [PairedFields]: the form's sections use no column-only modifiers. */
private object PairScope : ColumnScope {
    override fun Modifier.weight(weight: Float, fill: Boolean): Modifier = this
    override fun Modifier.align(alignment: Alignment.Horizontal): Modifier = this
    override fun Modifier.alignBy(alignmentLine: androidx.compose.ui.layout.VerticalAlignmentLine): Modifier = this
    override fun Modifier.alignBy(alignmentLineBlock: (androidx.compose.ui.layout.Measured) -> Int): Modifier = this
}

/**
 * Desktop only: a section's content one under the other, as on the phone, except two short fields
 * next to each other share a row (name + mobile, needed by + payment …). A field alone stays full width.
 */
@Composable
private fun PairedFields(content: @Composable ColumnScope.() -> Unit) {
    CompositionLocalProvider(LocalPairFields provides true) {
        Layout(content = { PairScope.content() }) { measurables, c ->
            val w = c.maxWidth
            val gap = 14.dp.roundToPx()
            val vgap = 10.dp.roundToPx()
            val half = (w - gap) / 2
            val rows = mutableListOf<List<androidx.compose.ui.layout.Placeable>>()
            var i = 0
            while (i < measurables.size) {
                val m = measurables[i]
                val next = measurables.getOrNull(i + 1)
                if (m.layoutId == HALF && next?.layoutId == HALF) {
                    val cc = Constraints(minWidth = half, maxWidth = half)
                    rows += listOf(m.measure(cc), next.measure(cc))
                    i += 2
                } else {
                    rows += listOf(m.measure(Constraints(maxWidth = w)))
                    i += 1
                }
            }
            val height = rows.sumOf { r -> r.maxOf { it.height } } + vgap * (rows.size - 1).coerceAtLeast(0)
            layout(w, height) {
                var y = 0
                rows.forEach { r ->
                    r.forEachIndexed { k, p -> p.place(if (k == 0) 0 else half + gap, y) }
                    y += r.maxOf { it.height } + vgap
                }
            }
        }
    }
}

/** The CEO look of the quotation form: few fields on show, short labels, no help text. */
object CeoQuoteLook : QuoteFormLook {
    override val simple = true

    @Composable override fun CompanyTag(name: String) = StatusPill(name, com.zamzamint.ims.ui.components.PillTone.Neutral)

    @Composable override fun Section(section: QuoteSection, title: String, tip: String?, content: @Composable ColumnScope.() -> Unit) {
        val (icon, tone) = when (section) {
            QuoteSection.Customer -> CeoIcons.Person to Pastel.Sky
            QuoteSection.Price -> CeoIcons.Payments to Pastel.Lime
            QuoteSection.Items -> CeoIcons.Inventory2 to Pastel.Peach
            QuoteSection.Details -> CeoIcons.Description to Pastel.Lavender
        }
        BentoCard(Modifier.fillMaxWidth()) {
            Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    PastelBadge(icon, tone, 36.dp)
                    Spacer(Modifier.width(10.dp))
                    Text(title, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, color = Ims.Ink)
                }
                if (com.zamzamint.ims.ui.desktop.isDesktop()) PairedFields(content) else content()
            }
        }
    }

    @Composable override fun Field(value: String, onChange: (String) -> Unit, label: String, keyboard: KeyboardType, minLines: Int, required: Boolean, modifier: Modifier) {
        OutlinedTextField(
            value = value,
            onValueChange = onChange,
            label = { Text(if (required) "$label *" else label) },
            singleLine = minLines == 1,
            minLines = minLines,
            keyboardOptions = KeyboardOptions(keyboardType = keyboard),
            shape = MaterialTheme.shapes.large,
            modifier = if (LocalPairFields.current && minLines == 1) modifier.layoutId(HALF) else modifier,
        )
    }

    @Composable override fun PickField(label: String, shown: String?, hint: String, onClear: () -> Unit, onOpen: () -> Unit) {
        SoftListRow(
            if (shown == null) CeoIcons.Search else CeoIcons.CheckCircle,
            if (shown == null) Pastel.Neutral else Pastel.Mint,
            shown ?: label,
            subtitle = if (shown == null) hint else null,
            onClick = onOpen,
            trailing = if (shown != null) {
                { Icon(CeoIcons.Close, stringResource(R.string.mgr_clear_choice), tint = Ims.TextMuted, modifier = Modifier.size(22.dp).pressable(onClear)) }
            } else null,
        )
    }

    @Composable override fun DateField(value: String, onChange: (String) -> Unit, label: String) =
        PickDateField(value, onChange, label = label, optional = true)

    @Composable override fun Label(text: String) =
        Text(text, fontSize = 13.sp, fontWeight = FontWeight.SemiBold, color = Ims.TextMuted, modifier = Modifier.padding(start = 4.dp))

    @Composable override fun Chip(text: String, selected: Boolean, onClick: () -> Unit) = SoftChip(text, selected, onClick)

    @Composable override fun LineBox(title: String, onRemove: (() -> Unit)?, content: @Composable ColumnScope.() -> Unit) {
        CompositionLocalProvider(LocalPairFields provides false) { CeoLineBox(title, onRemove, content) }
    }

    @Composable private fun CeoLineBox(title: String, onRemove: (() -> Unit)?, content: @Composable ColumnScope.() -> Unit) {
        Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Text(title, fontSize = 14.sp, fontWeight = FontWeight.Bold, color = Ims.Ink, modifier = Modifier.weight(1f))
                if (onRemove != null) {
                    Icon(CeoIcons.Delete, stringResource(R.string.quote_remove_line), tint = Ims.TextMuted, modifier = Modifier.size(22.dp).pressable(onRemove))
                }
            }
            content()
            Spacer(Modifier.height(2.dp))
        }
    }

    @Composable override fun ErrorText(text: String) = Text(text, fontSize = 13.sp, fontWeight = FontWeight.Medium, color = Ims.Red)

    @Composable override fun AddButton(text: String, onClick: () -> Unit) = TintPillButton("+ $text", onClick, tone = Pastel.Sky)

    @Composable override fun MoreButton(text: String, onClick: () -> Unit) = TintPillButton(text, onClick, tone = Pastel.Neutral)

    @Composable override fun SaveButtons(busy: Boolean, draftText: String, sendText: String, onDraft: () -> Unit, onSend: () -> Unit) {
        Box(Modifier.fillMaxWidth(), contentAlignment = Alignment.Center) {
            if (busy) CircularProgressIndicator(color = Ims.Ink, strokeWidth = 3.dp)
            else Row(horizontalArrangement = Arrangement.spacedBy(10.dp), verticalAlignment = Alignment.CenterVertically) {
                TintPillButton(draftText, onDraft, tone = Pastel.Neutral)
                LimeActionButton(sendText, onSend)
            }
        }
    }

    @OptIn(ExperimentalMaterial3Api::class)
    @Composable override fun Picker(
        title: String,
        query: String,
        onQuery: (String) -> Unit,
        searchHint: String,
        loading: Boolean,
        error: String?,
        onDismiss: () -> Unit,
        rows: LazyListScope.() -> Unit,
    ) {
        ModalBottomSheet(onDismissRequest = onDismiss, containerColor = Color.White, shape = ImsSheetShape, dragHandle = { ImsSheetHandle() }) {
            Column(Modifier.padding(horizontal = 16.dp).navigationBarsPadding(), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                Text(title, style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.ExtraBold, color = Ims.Ink)
                SoftSearchField(query, onQuery, searchHint)
                if (loading) Box(Modifier.fillMaxWidth().padding(16.dp), contentAlignment = Alignment.Center) {
                    CircularProgressIndicator(color = Ims.Ink, strokeWidth = 3.dp)
                }
                if (error != null) ErrorText(error)
                LazyColumn(Modifier.heightIn(max = 460.dp), verticalArrangement = Arrangement.spacedBy(8.dp), content = rows)
                Spacer(Modifier.height(12.dp))
            }
        }
    }

    @Composable override fun PickerRow(title: String, note: String?, onClick: () -> Unit) =
        SoftListRow(CeoIcons.Description, Pastel.Neutral, title, subtitle = note, onClick = onClick, subtitleLines = 1)
}
