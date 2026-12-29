package com.zamzamint.ims.ui.pages

import com.zamzamint.ims.*

import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.ModalBottomSheet
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.AppUser
import com.zamzamint.ims.platform.stringResource
import com.zamzamint.ims.ui.components.CeoIcons
import com.zamzamint.ims.ui.components.ImsSheetHandle
import com.zamzamint.ims.ui.components.ImsSheetShape
import com.zamzamint.ims.ui.components.Pastel
import com.zamzamint.ims.ui.components.Soft
import com.zamzamint.ims.ui.components.SoftListRow
import com.zamzamint.ims.ui.components.pressable
import com.zamzamint.ims.ui.staff.canQuickSell
import com.zamzamint.ims.ui.theme.Ims

/*
 * The "+" on the Executive Command Center (owner 2026-12-29): the same two jobs as the Staff home's "+"
 * (owner 2026-12-27) — a new quotation and a new sale, each with the lithium battery QR scan — reached
 * from the CEO home in the CEO look. The home has no top bar (owner 2026-12-10), so on a phone the "+"
 * floats at the bottom right, just above the glass bar, where the thumb is; on a desktop it sits next to
 * the page title. New quotation opens the one quotation form in the CEO look (CeoQuotationFormScreen,
 * owner 2026-12-26); New sale opens the one quick-sale form (QuickSaleScreen). Nothing new on the server:
 * the same permissions as the Staff "+" (canQuickSell) and the same endpoints.
 */

/** Whether the CEO home shows the "+" at all: the same rule as the Staff home's. */
fun AppUser.showsCeoPlus(): Boolean = canQuickSell()

/**
 * The round "+": the soft dark pill of the glass bar's active tab with a lime "+", so it belongs to the
 * CEO look (no harsh black slab).
 */
@Composable
fun CeoPlusButton(onClick: () -> Unit, modifier: Modifier = Modifier, size: Dp = 60.dp) {
    Box(
        modifier
            .size(size)
            .shadow(16.dp, CircleShape, ambientColor = Soft.Shadow.copy(alpha = 0.45f), spotColor = Soft.Shadow.copy(alpha = 0.40f))
            .clip(CircleShape)
            .background(Brush.verticalGradient(listOf(Color(0xFF363A31), Soft.ActivePill)))
            .border(1.dp, Color.White.copy(alpha = 0.18f), CircleShape)
            .pressable(onClick),
        contentAlignment = Alignment.Center,
    ) {
        Icon(CeoIcons.Add, contentDescription = stringResource(R.string.qs_plus), tint = Ims.Lime, modifier = Modifier.size(size * 0.46f))
    }
}

/**
 * What the CEO "+" opens: New quotation and New sale, each only when permitted. When the person may quote
 * for more than one company, New quotation first asks which one (the CEO form is for one company).
 */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun CeoQuickSheet(
    user: AppUser,
    onDismiss: () -> Unit,
    onNewQuotation: (companyId: Long) -> Unit,
    onNewSale: () -> Unit,
) {
    var pickCompany by remember { mutableStateOf(false) }
    val companies = user.quotationCompanies
    val canQuote = user.canOpenQuotations && user.canManageQuotations && companies.isNotEmpty()
    val canSell = user.hasPermission("sales.create")
    ModalBottomSheet(onDismissRequest = onDismiss, containerColor = Color.White, shape = ImsSheetShape, dragHandle = { ImsSheetHandle() }) {
        Column(
            Modifier.fillMaxWidth().navigationBarsPadding().padding(start = 16.dp, end = 16.dp, bottom = 24.dp),
            verticalArrangement = Arrangement.spacedBy(10.dp),
        ) {
            if (!pickCompany) {
                Text(
                    stringResource(R.string.qs_menu_title), style = MaterialTheme.typography.titleLarge,
                    fontWeight = FontWeight.ExtraBold, color = Ims.Ink, modifier = Modifier.padding(start = 4.dp, bottom = 2.dp),
                )
                if (canQuote) {
                    SoftListRow(
                        CeoIcons.Description, Pastel.Lime, stringResource(R.string.qs_new_quote),
                        subtitle = stringResource(R.string.qs_new_quote_note),
                        onClick = { if (companies.size == 1) onNewQuotation(companies.first().id) else pickCompany = true },
                    )
                }
                if (canSell) {
                    SoftListRow(
                        CeoIcons.ShoppingBag, Pastel.Mint, stringResource(R.string.qs_new_sale),
                        subtitle = stringResource(R.string.qs_new_sale_note),
                        onClick = onNewSale,
                    )
                }
            } else {
                Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.padding(bottom = 2.dp)) {
                    Box(
                        Modifier.size(40.dp).clip(CircleShape).background(Pastel.Neutral.bg).pressable { pickCompany = false },
                        contentAlignment = Alignment.Center,
                    ) {
                        Icon(CeoIcons.ArrowBack, contentDescription = stringResource(R.string.back), tint = Ims.Ink, modifier = Modifier.size(20.dp))
                    }
                    Spacer(Modifier.width(10.dp))
                    Text(stringResource(R.string.web_which_company), style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.ExtraBold, color = Ims.Ink)
                }
                companies.forEach { c ->
                    SoftListRow(CeoIcons.Business, Pastel.Sky, c.name, onClick = { onNewQuotation(c.id) })
                }
            }
        }
    }
}
