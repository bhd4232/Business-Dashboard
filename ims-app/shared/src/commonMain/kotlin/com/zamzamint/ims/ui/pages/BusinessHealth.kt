package com.zamzamint.ims.ui.pages

import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import androidx.compose.foundation.background
import com.zamzamint.ims.ui.components.CeoIcons
import com.zamzamint.ims.ui.components.ceoIconSet
import androidx.compose.foundation.layout.Arrangement
import com.zamzamint.ims.ui.desktop.deskCentre
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.Checklist
import androidx.compose.material.icons.rounded.DirectionsBoat
import androidx.compose.material.icons.rounded.Inventory2
import androidx.compose.material.icons.rounded.MonitorHeart
import androidx.compose.material.icons.rounded.PointOfSale
import androidx.compose.material.icons.rounded.Savings
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import com.zamzamint.ims.platform.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.BusinessHealth
import com.zamzamint.ims.data.CeoHome
import com.zamzamint.ims.data.HealthAlert
import com.zamzamint.ims.data.Money
import com.zamzamint.ims.data.SalesToday
import com.zamzamint.ims.ui.home.Loadable
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.ui.components.BentoCard
import com.zamzamint.ims.ui.components.Pastel
import com.zamzamint.ims.ui.components.PastelBadge
import com.zamzamint.ims.ui.components.PillTone
import com.zamzamint.ims.ui.components.SoftListRow
import com.zamzamint.ims.ui.components.StatusPill
import com.zamzamint.ims.ui.theme.Ims

/*
 * Business health (CEO-006/007/025, owner 2026-12-10: "do it the way industrial ERPs do").
 * One traffic light per area and a short alert list, worst first. The server decides the
 * colours (OfficeController::health); the app only shows them.
 */

private fun toneOf(status: String) = when (status) {
    "red" -> PillTone.Red
    "amber" -> PillTone.Amber
    else -> PillTone.Lime
}

private fun pastelOf(status: String) = when (status) {
    "red" -> Pastel.Rose
    "amber" -> Pastel.Amber
    else -> Pastel.Lime
}

@Composable
private fun statusLabel(status: String) = stringResource(
    when (status) {
        "red" -> R.string.health_red
        "amber" -> R.string.health_amber
        else -> R.string.health_green
    },
)

/** One alert in plain words, e.g. "1 import stuck at the port — 7 days (4 free days)". */
@Composable
fun healthAlertText(alert: HealthAlert, health: BusinessHealth): String = when (alert.key) {
    "port_overdue" -> stringResource(R.string.alert_port_overdue, alert.count, alert.days ?: 0, health.portFreeDays)
    "imports_late" -> stringResource(R.string.alert_imports_late, alert.count, alert.days ?: 0)
    "out_of_stock" -> stringResource(R.string.alert_out_of_stock, alert.count)
    "low_stock" -> stringResource(R.string.alert_low_stock, alert.count)
    "approvals_overdue" -> stringResource(R.string.alert_approvals_overdue, alert.count, health.approvalSlaDays, alert.days ?: 0)
    "capital_due" -> stringResource(R.string.alert_capital_due, alert.count)
    else -> alert.key
}

/** Which area an alert belongs to, so a tap opens the right page. */
fun healthAlertArea(key: String) = when (key) {
    "port_overdue", "imports_late" -> "imports"
    "out_of_stock", "low_stock" -> "stock"
    "approvals_overdue" -> "approvals"
    "capital_due" -> "capital"
    else -> "approvals"
}

@Composable
private fun salesLine(sales: List<SalesToday>): String? =
    if (sales.isEmpty()) null else sales.map { stringResource(R.string.sales_today_value, Money.short(it.amount, it.currency), it.orders) }.joinToString("  ·  ")

/** The compact card on the CEO home, under the four tiles. Tap = the full Business health page. */
@Composable
fun HealthCard(home: CeoHome, onOpen: () -> Unit) {
    val health = home.health ?: return
    BentoCard(Modifier.fillMaxWidth(), onClick = onOpen) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            PastelBadge(CeoIcons.MonitorHeart, pastelOf(health.status), 44.dp)
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(stringResource(R.string.health_title), style = MaterialTheme.typography.titleMedium, color = Ims.Ink, fontWeight = FontWeight.Bold)
            }
            StatusPill(statusLabel(health.status), toneOf(health.status), dot = true, compact = true)
        }
        Spacer(Modifier.height(10.dp))
        if (health.alerts.isEmpty()) {
            Text(stringResource(R.string.health_all_clear), style = MaterialTheme.typography.bodyMedium, color = Ims.Ink)
        } else {
            Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                health.alerts.take(3).forEach { alert ->
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Box(Modifier.size(8.dp).clip(CircleShape).background(if (alert.tone == "red") Pastel.Rose.fg else Pastel.Amber.fg))
                        Spacer(Modifier.width(8.dp))
                        Text(healthAlertText(alert, health), style = MaterialTheme.typography.bodyMedium, color = Ims.Ink, maxLines = 2, overflow = TextOverflow.Ellipsis)
                    }
                }
                if (health.alerts.size > 3) {
                    Text(stringResource(R.string.health_more, health.alerts.size - 3), style = MaterialTheme.typography.bodySmall, color = Ims.TextMuted)
                }
            }
        }
        salesLine(home.salesToday)?.let {
            Spacer(Modifier.height(10.dp))
            Row(verticalAlignment = Alignment.CenterVertically) {
                Icon(CeoIcons.PointOfSale, contentDescription = null, tint = Ims.TextMuted, modifier = Modifier.size(18.dp))
                Spacer(Modifier.width(6.dp))
                Text(stringResource(R.string.sales_today) + ": " + it, style = MaterialTheme.typography.bodyMedium, color = Ims.Ink, fontWeight = FontWeight.SemiBold, maxLines = 2)
            }
        }
    }
}

/**
 * The all-business page the hub and "Go to Dashboard" open (CEO-006): today's sales, one row
 * per area with its traffic light, then every alert. Each row opens its area.
 */
@Composable
fun BusinessHealthScreen(session: Session, load: suspend () -> CeoHome, onSignedOut: () -> Unit, onBack: () -> Unit, onArea: (String) -> Unit) {
    PageFrame(stringResource(R.string.health_title), session, onBack, info = stringResource(R.string.health_info)) {
        Loadable(load, onSignedOut) { home ->
            val health = home.health ?: com.zamzamint.ims.data.BusinessHealth()
            val ic = ceoIconSet // icons for the side on screen (lists below are not @Composable)
            LazyColumn(
                // Desktop: one readable column, centred (four areas and their alerts).
                Modifier.fillMaxSize().deskCentre(com.zamzamint.ims.ui.desktop.CeoReadingWidth),
                contentPadding = PaddingValues(start = 16.dp, end = 16.dp, top = 6.dp, bottom = pageBottom()),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                item {
                    BentoCard(Modifier.fillMaxWidth()) {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            PastelBadge(CeoIcons.MonitorHeart, pastelOf(health.status), 52.dp)
                            Spacer(Modifier.width(14.dp))
                            Column(Modifier.weight(1f)) {
                                Text(statusLabel(health.status), style = MaterialTheme.typography.headlineSmall, color = Ims.Ink, fontWeight = FontWeight.ExtraBold)
                                salesLine(home.salesToday)?.let { Text(stringResource(R.string.sales_today) + ": " + it, style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted) }
                            }
                        }
                    }
                }
                val areas = listOf(
                    Triple("imports", R.string.health_area_imports, ic.DirectionsBoat),
                    Triple("stock", R.string.health_area_stock, ic.Inventory2),
                    Triple("approvals", R.string.health_area_approvals, ic.Checklist),
                    Triple("capital", R.string.health_area_capital, ic.Savings),
                ).filter { health.areas.containsKey(it.first) }
                items(areas) { (key, label, icon) ->
                    val status = health.areas[key] ?: "green"
                    SoftListRow(
                        icon, pastelOf(status), stringResource(label),
                        subtitle = health.alerts.filter { healthAlertArea(it.key) == key }.map { healthAlertText(it, health) }.joinToString("\n").ifBlank { stringResource(R.string.health_green) },
                        subtitleLines = 5,
                        onClick = { onArea(key) },
                        // A small traffic-light dot; the row's own arrow shows it opens (the text keeps the width).
                        trailing = { Box(Modifier.size(12.dp).clip(CircleShape).background(pastelOf(status).fg)) },
                    )
                }
                item { Spacer(Modifier.height(4.dp)) }
            }
        }
    }
}

/** "Waiting 3 days" for an approval line; red past the 2-day target (CEO-017). */
@Composable
fun WaitingPill(oldestAt: String?, slaDays: Int = 2) {
    val days = waitingDays(oldestAt) ?: return
    StatusPill(
        when (days) { 0L -> stringResource(R.string.waiting_today); 1L -> stringResource(R.string.waiting_one_day); else -> stringResource(R.string.waiting_days, days.toInt()) },
        if (days > slaDays) PillTone.Red else PillTone.Neutral,
        compact = true,
    )
}

fun waitingDays(oldestAt: String?): Long? = oldestAt?.take(10)?.let {
    runCatching { com.zamzamint.ims.platform.time.ChronoUnit.DAYS.between(com.zamzamint.ims.platform.time.LocalDate.parse(it), com.zamzamint.ims.platform.time.LocalDate.now()).coerceAtLeast(0) }.getOrNull()
}
