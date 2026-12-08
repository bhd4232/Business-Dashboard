package com.zamzamint.ims.ui.home

import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.safeDrawingPadding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.rounded.KeyboardArrowRight
import androidx.compose.material.icons.automirrored.rounded.ShowChart
import androidx.compose.material.icons.rounded.AccountBalanceWallet
import androidx.compose.material.icons.rounded.Business
import androidx.compose.material.icons.rounded.Checklist
import androidx.compose.material.icons.rounded.Groups
import androidx.compose.material.icons.rounded.Inventory2
import androidx.compose.material.icons.rounded.LocalShipping
import androidx.compose.material.icons.rounded.Mail
import androidx.compose.material.icons.rounded.ShoppingBag
import androidx.compose.material.icons.rounded.ShoppingCart
import androidx.compose.material.icons.rounded.Storefront
import androidx.compose.material.icons.rounded.Warehouse
import androidx.compose.material.icons.rounded.Work
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import com.zamzamint.ims.R
import com.zamzamint.ims.data.AppError
import com.zamzamint.ims.data.AppException
import com.zamzamint.ims.data.AppUser
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.ui.components.ImsBackground
import com.zamzamint.ims.ui.components.LocalBarSpace
import com.zamzamint.ims.ui.components.PillTone
import com.zamzamint.ims.ui.components.SampleBadge
import com.zamzamint.ims.ui.components.ScreenHeader
import com.zamzamint.ims.ui.components.StatusPill
import com.zamzamint.ims.ui.components.pressable
import com.zamzamint.ims.ui.theme.Ims

/*
 * Staff ERP Home (docs/mobile-app/APP-VISION.md §1 & §3, ROLE-SPLIT.md):
 * Clean, flat, permission-gated ERP workspace for office staff (Manager,
 * Accountant, Sales Staff, Inventory Staff), separate from the Owner's 3D
 * Executive Command Center.
 */

enum class StaffArea {
    Profile,
    Settings,
    Orders,
    Courier,
    Products,
    Inventory,
    Purchasing,
    Reports,
    EmailSms,
    Resellers,
    ImsApprovals,
    ImsCenter,
    ImsInvestors,
    ImsProjects,
    ImsCompanies,
}

private data class ErpModuleTile(
    val area: StaffArea,
    val titleRes: Int,
    val icon: ImageVector,
    val permitted: Boolean,
    val live: Boolean = false,
)

@Composable
fun erpRoleLabel(erpRole: String?, isOwner: Boolean): String = when (erpRole) {
    "super_admin" -> stringResource(R.string.role_super_admin)
    "manager" -> stringResource(R.string.role_manager)
    "accountant" -> stringResource(R.string.role_accountant)
    "sales_staff" -> stringResource(R.string.role_sales_staff)
    "inventory_staff" -> stringResource(R.string.role_inventory_staff)
    else -> if (isOwner) stringResource(R.string.role_super_admin) else stringResource(R.string.side_office)
}

@Composable
fun StaffHomeScreen(
    session: Session,
    loadPending: suspend () -> Int?,
    onSignedOut: () -> Unit,
    onOpen: (StaffArea) -> Unit,
) {
    val user = session.user
    var pendingCount by remember(session.token, user.hasImsAccess) { mutableStateOf<Int?>(null) }

    LaunchedEffect(session.token, user.hasImsAccess) {
        if (!user.hasImsAccess) return@LaunchedEffect
        runCatching { loadPending() }
            .onSuccess { pendingCount = it }
            .onFailure { e ->
                if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut()
            }
    }

    val roleName = erpRoleLabel(user.erpRole, user.isOwner)
    val modules = remember(user) { buildErpModules(user) }

    ImsBackground {
        Column(Modifier.fillMaxSize().safeDrawingPadding()) {
            ScreenHeader(
                title = stringResource(R.string.staff_home_title),
                subtitle = stringResource(R.string.staff_home_subtitle),
                onAvatar = { onOpen(StaffArea.Profile) },
                onSettings = { onOpen(StaffArea.Settings) },
                settingsLabel = stringResource(R.string.settings),
                profileLabel = stringResource(R.string.profile),
            )
            if (session.sample) {
                Box(Modifier.padding(start = 20.dp)) { SampleBadge(stringResource(R.string.sample_badge)) }
            }
            Column(
                Modifier
                    .fillMaxSize()
                    .verticalScroll(rememberScrollState())
                    .padding(start = 16.dp, end = 16.dp, top = 10.dp, bottom = 10.dp + LocalBarSpace.current),
                verticalArrangement = Arrangement.spacedBy(14.dp),
            ) {
                StaffIdentityCard(user = user, roleName = roleName)

                if (modules.isNotEmpty()) {
                    SectionLabel(stringResource(R.string.staff_section_erp))
                    Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                        modules.chunked(2).forEach { pair ->
                            Row(
                                Modifier.fillMaxWidth(),
                                horizontalArrangement = Arrangement.spacedBy(10.dp),
                            ) {
                                pair.forEach { mod ->
                                    ErpModuleCard(
                                        title = stringResource(mod.titleRes),
                                        icon = mod.icon,
                                        tag = if (mod.live) null else stringResource(R.string.soon),
                                        onClick = { onOpen(mod.area) },
                                        modifier = Modifier.weight(1f),
                                    )
                                }
                                if (pair.size == 1) Spacer(Modifier.weight(1f))
                            }
                        }
                    }
                }

                if (user.hasImsAccess) {
                    SectionLabel(stringResource(R.string.staff_section_ims))
                    Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                        StaffActionRow(
                            icon = Icons.Rounded.Checklist,
                            title = stringResource(R.string.office_work_title),
                            note = stringResource(R.string.staff_ims_approvals_note),
                            badge = pendingCount?.takeIf { it > 0 }?.let { stringResource(R.string.pending_count, it) },
                            onClick = { onOpen(StaffArea.ImsApprovals) },
                        )
                        StaffActionRow(
                            icon = Icons.Rounded.AccountBalanceWallet,
                            title = stringResource(R.string.investment_center_title),
                            note = stringResource(R.string.investment_center_subtitle),
                            onClick = { onOpen(StaffArea.ImsCenter) },
                        )
                        StaffActionRow(
                            icon = Icons.Rounded.Groups,
                            title = stringResource(R.string.investors_title),
                            onClick = { onOpen(StaffArea.ImsInvestors) },
                        )
                        StaffActionRow(
                            icon = Icons.Rounded.Work,
                            title = stringResource(R.string.projects_title),
                            onClick = { onOpen(StaffArea.ImsProjects) },
                        )
                        StaffActionRow(
                            icon = Icons.Rounded.Business,
                            title = stringResource(R.string.all_companies_title),
                            onClick = { onOpen(StaffArea.ImsCompanies) },
                        )
                    }
                }

                Spacer(Modifier.height(16.dp))
            }
        }
    }
}

private fun buildErpModules(user: AppUser): List<ErpModuleTile> = listOf(
    ErpModuleTile(StaffArea.Orders, R.string.erp_orders_sales, Icons.Rounded.ShoppingCart, user.hasPermission("sales.view") || user.hasPermission("crm.view"), live = true),
    ErpModuleTile(StaffArea.Courier, R.string.erp_courier, Icons.Rounded.LocalShipping, user.hasPermission("sales.view"), live = true),
    ErpModuleTile(StaffArea.Products, R.string.erp_products, Icons.Rounded.Inventory2, user.hasPermission("inventory.view"), live = true),
    ErpModuleTile(StaffArea.Inventory, R.string.erp_inventory, Icons.Rounded.Warehouse, user.hasPermission("inventory.view"), live = true),
    ErpModuleTile(StaffArea.Purchasing, R.string.erp_purchasing, Icons.Rounded.ShoppingBag, user.hasPermission("purchasing.view"), live = true),
    ErpModuleTile(StaffArea.Reports, R.string.erp_reports, Icons.AutoMirrored.Rounded.ShowChart, user.hasPermission("reports.view") || user.hasPermission("finance.dashboard"), live = true),
    ErpModuleTile(StaffArea.EmailSms, R.string.erp_email_sms, Icons.Rounded.Mail, user.hasPermission("crm.view") || user.hasPermission("marketing.view"), live = true),
    ErpModuleTile(StaffArea.Resellers, R.string.erp_resellers, Icons.Rounded.Storefront, user.hasPermission("sales.view"), live = true),
).filter { it.permitted }

@Composable
private fun StaffIdentityCard(user: AppUser, roleName: String) {
    Surface(
        shape = RoundedCornerShape(18.dp),
        color = Ims.Surface,
        border = BorderStroke(1.dp, Ims.Outline),
        modifier = Modifier.fillMaxWidth(),
    ) {
        Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                Text(
                    user.name,
                    style = MaterialTheme.typography.titleLarge,
                    color = Ims.Ink,
                    maxLines = 1,
                    overflow = TextOverflow.Ellipsis,
                    modifier = Modifier.weight(1f),
                )
                StatusPill(roleName, PillTone.Lime)
            }
            if (user.companies.isNotEmpty()) {
                val names = user.companies.joinToString(" · ") { it.name }
                Text(
                    names,
                    style = MaterialTheme.typography.bodyMedium,
                    color = Ims.TextMuted,
                    maxLines = 2,
                    overflow = TextOverflow.Ellipsis,
                )
            }
        }
    }
}

@Composable
private fun SectionLabel(text: String) {
    Text(
        text,
        style = MaterialTheme.typography.titleMedium,
        color = Ims.Ink,
        modifier = Modifier.padding(top = 2.dp, start = 2.dp),
    )
}

@Composable
private fun ErpModuleCard(
    title: String,
    icon: ImageVector,
    tag: String?,
    onClick: () -> Unit,
    modifier: Modifier = Modifier,
) {
    Surface(
        shape = RoundedCornerShape(16.dp),
        color = Ims.Surface,
        border = BorderStroke(1.dp, Ims.Outline),
        modifier = modifier.pressable(onClick),
    ) {
        Column(
            Modifier.padding(14.dp),
            verticalArrangement = Arrangement.spacedBy(10.dp),
        ) {
            Row(
                Modifier.fillMaxWidth(),
                horizontalArrangement = Arrangement.SpaceBetween,
                verticalAlignment = Alignment.CenterVertically,
            ) {
                Box(
                    Modifier.size(38.dp).clip(CircleShape).background(if (tag == null) Ims.Lime else Ims.LimeSoft),
                    contentAlignment = Alignment.Center,
                ) {
                    Icon(icon, contentDescription = null, tint = Ims.Ink, modifier = Modifier.size(20.dp))
                }
                if (tag != null) {
                    Text(
                        tag,
                        style = MaterialTheme.typography.labelSmall,
                        color = Ims.TextMuted,
                    )
                }
            }
            Text(
                title,
                style = MaterialTheme.typography.titleSmall,
                color = Ims.Ink,
                maxLines = 2,
                overflow = TextOverflow.Ellipsis,
            )
        }
    }
}

@Composable
private fun StaffActionRow(
    icon: ImageVector,
    title: String,
    note: String? = null,
    badge: String? = null,
    onClick: () -> Unit,
) {
    Surface(
        shape = RoundedCornerShape(16.dp),
        color = Ims.Surface,
        border = BorderStroke(1.dp, Ims.Outline),
        modifier = Modifier.fillMaxWidth().pressable(onClick),
    ) {
        Row(
            Modifier.padding(horizontal = 14.dp, vertical = 12.dp),
            verticalAlignment = Alignment.CenterVertically,
        ) {
            Box(
                Modifier.size(38.dp).clip(CircleShape).background(Ims.LimeSoft),
                contentAlignment = Alignment.Center,
            ) {
                Icon(icon, contentDescription = null, tint = Ims.Ink, modifier = Modifier.size(20.dp))
            }
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(title, style = MaterialTheme.typography.titleMedium, color = Ims.Ink)
                if (note != null) {
                    Text(note, style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted, maxLines = 1, overflow = TextOverflow.Ellipsis)
                }
            }
            if (badge != null) {
                StatusPill(badge, PillTone.Amber)
                Spacer(Modifier.width(6.dp))
            }
            Icon(Icons.AutoMirrored.Rounded.KeyboardArrowRight, contentDescription = null, tint = Ims.TextMuted)
        }
    }
}
