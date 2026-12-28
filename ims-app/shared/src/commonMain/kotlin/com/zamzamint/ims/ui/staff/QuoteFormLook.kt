package com.zamzamint.ims.ui.staff

import com.zamzamint.ims.ui.desktop.handCursor
import com.zamzamint.ims.ui.desktop.isDesktop
import com.zamzamint.ims.*
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ColumnScope
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.LazyListScope
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.Delete
import androidx.compose.material.icons.outlined.Info
import androidx.compose.material.icons.outlined.Inventory2
import androidx.compose.material.icons.outlined.Person
import androidx.compose.material.icons.outlined.Sell
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.platform.stringResource
import com.zamzamint.ims.ui.components.ImsAlertDialog as AlertDialog
import com.zamzamint.ims.ui.components.ImsTextButton as TextButton
import com.zamzamint.ims.ui.manager.MgrDateField
import com.zamzamint.ims.ui.manager.MgrField
import com.zamzamint.ims.ui.manager.MgrLabel
import com.zamzamint.ims.ui.manager.MgrPickField
import com.zamzamint.ims.ui.manager.MgrTip

/** The four parts of the quotation form. */
enum class QuoteSection { Customer, Price, Items, Details }

/**
 * How the one quotation form is drawn (owner 2026-12-26: the CEO opens the same form in the CEO look).
 * The form's fields, checks and server calls live once in QuoteForm; a look only draws them.
 * [StaffQuoteLook] is the staff portal's look; the CEO look is CeoQuoteLook (ui/pages/CeoQuotationForm.kt).
 */
interface QuoteFormLook {
    /** CEO side: few options on show (owner: easy, clean, beginner-friendly); the rest folds under "More details". */
    val simple: Boolean

    @Composable fun CompanyTag(name: String)

    @Composable fun Section(section: QuoteSection, title: String, tip: String?, content: @Composable ColumnScope.() -> Unit)

    @Composable fun Field(value: String, onChange: (String) -> Unit, label: String, keyboard: KeyboardType, minLines: Int, required: Boolean, modifier: Modifier)

    @Composable fun PickField(label: String, shown: String?, hint: String, onClear: () -> Unit, onOpen: () -> Unit)

    @Composable fun DateField(value: String, onChange: (String) -> Unit, label: String)

    @Composable fun Label(text: String)

    @Composable fun Chip(text: String, selected: Boolean, onClick: () -> Unit)

    /** One item's box inside the Items section. */
    @Composable fun LineBox(title: String, onRemove: (() -> Unit)?, content: @Composable ColumnScope.() -> Unit)

    @Composable fun ErrorText(text: String)

    @Composable fun AddButton(text: String, onClick: () -> Unit)

    /** "More details" / "Fewer details" on the simple look. */
    @Composable fun MoreButton(text: String, onClick: () -> Unit)

    @Composable fun SaveButtons(busy: Boolean, draftText: String, sendText: String, onDraft: () -> Unit, onSend: () -> Unit)

    /** A searchable list (old customers, catalogue products): a dialog on the staff look, a sheet on the CEO look. */
    @Composable fun Picker(
        title: String,
        query: String,
        onQuery: (String) -> Unit,
        searchHint: String,
        loading: Boolean,
        error: String?,
        onDismiss: () -> Unit,
        rows: LazyListScope.() -> Unit,
    )

    @Composable fun PickerRow(title: String, note: String?, onClick: () -> Unit)
}

/** The staff portal's look, unchanged. */
object StaffQuoteLook : QuoteFormLook {
    override val simple = false

    @Composable override fun CompanyTag(name: String) = StaffPill(name, white = true, height = 28.dp)

    @Composable override fun Section(section: QuoteSection, title: String, tip: String?, content: @Composable ColumnScope.() -> Unit) {
        val icon = when (section) {
            QuoteSection.Customer -> Icons.Outlined.Person
            QuoteSection.Price -> Icons.Outlined.Sell
            QuoteSection.Items -> Icons.Outlined.Inventory2
            QuoteSection.Details -> Icons.Outlined.Info
        }
        StaffCard {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Box(Modifier.weight(1f)) { CardHeader(icon, title) }
                if (tip != null) MgrTip(tip)
            }
            Spacer(Modifier.height(8.dp))
            Column(verticalArrangement = Arrangement.spacedBy(if (section == QuoteSection.Items) 10.dp else 8.dp), content = content)
        }
    }

    @Composable override fun Field(value: String, onChange: (String) -> Unit, label: String, keyboard: KeyboardType, minLines: Int, required: Boolean, modifier: Modifier) =
        MgrField(value, onChange, label, keyboard = keyboard, minLines = minLines, required = required, modifier = modifier)

    @Composable override fun PickField(label: String, shown: String?, hint: String, onClear: () -> Unit, onOpen: () -> Unit) =
        MgrPickField(label, shown, hint, onClear = onClear, onOpen = onOpen)

    @Composable override fun DateField(value: String, onChange: (String) -> Unit, label: String) =
        MgrDateField(value, onChange, label, optional = true, allowFuture = true)

    @Composable override fun Label(text: String) = MgrLabel(text)

    @Composable override fun Chip(text: String, selected: Boolean, onClick: () -> Unit) = StaffChip(text, selected, onClick = onClick)

    @Composable override fun LineBox(title: String, onRemove: (() -> Unit)?, content: @Composable ColumnScope.() -> Unit) {
        Column(
            Modifier.fillMaxWidth().clip(RoundedCornerShape(20.dp)).background(Staff.PageSoft).padding(12.dp),
            verticalArrangement = Arrangement.spacedBy(8.dp),
        ) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Text(title, style = staffText(13.sp, FontWeight.SemiBold), modifier = Modifier.weight(1f))
                if (onRemove != null) {
                    Icon(Icons.Outlined.Delete, stringResource(R.string.quote_remove_line), tint = Staff.Muted, modifier = Modifier.size(22.dp).then(if (isDesktop()) Modifier.handCursor() else Modifier).clickable(onClick = onRemove))
                }
            }
            content()
        }
    }

    @Composable override fun ErrorText(text: String) = Text(text, style = staffText(13.sp, FontWeight.Medium, Staff.Red))

    @Composable override fun AddButton(text: String, onClick: () -> Unit) = StaffActionPill("+ $text", Tint.Sky, onClick = onClick)

    @Composable override fun MoreButton(text: String, onClick: () -> Unit) = StaffActionPill(text, Tint.Plain, onClick = onClick)

    @Composable override fun SaveButtons(busy: Boolean, draftText: String, sendText: String, onDraft: () -> Unit, onSend: () -> Unit) {
        Box(Modifier.fillMaxWidth(), contentAlignment = Alignment.Center) {
            if (busy) CircularProgressIndicator(color = Staff.Ink, strokeWidth = 3.dp)
            else Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                StaffActionPill(draftText, Tint.Plain, onClick = onDraft)
                StaffActionPill(sendText, strong = true, onClick = onSend)
            }
        }
    }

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
        AlertDialog(
            onDismissRequest = onDismiss,
            containerColor = Color.White,
            shape = RoundedCornerShape(28.dp),
            title = { Text(title, style = staffText(18.sp, FontWeight.SemiBold)) },
            text = {
                Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    StaffSearch(query, onQuery, searchHint)
                    if (loading) Box(Modifier.fillMaxWidth().padding(16.dp), contentAlignment = Alignment.Center) {
                        CircularProgressIndicator(color = Staff.Ink, strokeWidth = 3.dp)
                    }
                    if (error != null) Text(error, style = staffText(13.sp, FontWeight.Medium, Staff.Red))
                    LazyColumn(Modifier.heightIn(max = 380.dp), verticalArrangement = Arrangement.spacedBy(6.dp), content = rows)
                }
            },
            confirmButton = { TextButton(onClick = onDismiss) { Text(stringResource(R.string.mgr_close)) } },
        )
    }

    @Composable override fun PickerRow(title: String, note: String?, onClick: () -> Unit) {
        // Desktop: the hand cursor over a row that can be picked (DESKTOP-WEB-PLAN §4.4).
        val cursor = if (isDesktop()) Modifier.handCursor() else Modifier
        Column(Modifier.fillMaxWidth().background(Staff.PageSoft, RoundedCornerShape(16.dp)).then(cursor).clickable(onClick = onClick).padding(horizontal = 12.dp, vertical = 10.dp)) {
            Text(title, style = staffText(14.sp, FontWeight.SemiBold), maxLines = 2, overflow = TextOverflow.Ellipsis)
            if (!note.isNullOrBlank()) Text(note, style = staffText(12.sp, FontWeight.Normal, Staff.Muted), maxLines = 1, overflow = TextOverflow.Ellipsis)
        }
    }
}
