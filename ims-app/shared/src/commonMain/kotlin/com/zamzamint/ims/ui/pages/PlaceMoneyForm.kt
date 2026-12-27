package com.zamzamint.ims.ui.pages

import androidx.compose.foundation.layout.Arrangement
import com.zamzamint.ims.ui.desktop.deskCentre
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.MutableState
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import com.zamzamint.ims.*
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.Choice
import com.zamzamint.ims.data.CompanyChoices
import com.zamzamint.ims.data.InvestorDetail
import com.zamzamint.ims.data.PlaceChoice
import com.zamzamint.ims.data.PlaceMoney
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.platform.stringResource
import com.zamzamint.ims.platform.time.LocalDate
import com.zamzamint.ims.ui.auth.ErrorLine
import com.zamzamint.ims.ui.components.CeoIcons
import com.zamzamint.ims.ui.components.InfoTipButton
import com.zamzamint.ims.ui.components.LimeActionButton
import com.zamzamint.ims.ui.home.Loadable
import com.zamzamint.ims.ui.theme.Ims

/*
 * Owner 2026-12-17: an investor added from the app always joins a group or a project, with the money.
 * The same fields as the web's Add member (a group) and New investment (a project not in a group);
 * the server checks everything again (InvestorPlacementService).
 */

/** The form's values, kept across a turn of the phone. */
class PlaceMoneyState internal constructor(
    place: MutableState<String>,
    kind: MutableState<String>,
    amount: MutableState<String>,
    date: MutableState<String>,
    method: MutableState<String>,
    reference: MutableState<String>,
    pending: MutableState<Boolean>,
) {
    var place by place
    var kind by kind
    var amount by amount
    var date by date
    var method by method
    var reference by reference
    var pending by pending

    val amountOk: Boolean get() = (amount.toDoubleOrNull() ?: 0.0) > 0.0

    fun toMoney(): PlaceMoney = PlaceMoney(
        place = place, amount = amount.trim(), investedAt = date, paymentMethod = method,
        paymentReference = reference.trim().ifBlank { null }, pending = pending,
    )
}

@Composable
fun rememberPlaceMoney(startPlace: String = ""): PlaceMoneyState = PlaceMoneyState(
    rememberSaveable { mutableStateOf(startPlace) },
    rememberSaveable { mutableStateOf(startPlace.substringBefore(':').ifBlank { "group" }) },
    rememberSaveable { mutableStateOf("") },
    rememberSaveable { mutableStateOf(LocalDate.now().toString()) },
    rememberSaveable { mutableStateOf("cash") },
    rememberSaveable { mutableStateOf("") },
    rememberSaveable { mutableStateOf(false) },
)

/** What is still missing, named as the form names it (CEO-013). */
@Composable
fun placeMoneyMissing(state: PlaceMoneyState, places: List<PlaceChoice>): List<String> {
    val lPlace = stringResource(R.string.place_section)
    val lAmount = stringResource(R.string.place_amount)
    val lMethod = stringResource(R.string.place_method)
    return buildList {
        if (places.none { it.key == state.place }) add(lPlace)
        if (!state.amountOk) add(lAmount)
        if (state.method.isBlank()) add(lMethod)
    }
}

/** The group or project (a must), the amount, the day, how it was paid, and "the money has not arrived yet". */
@Composable
fun PlaceMoneyFields(state: PlaceMoneyState, places: List<PlaceChoice>, methods: List<Choice>, withMoney: Boolean = true) {
    Column(verticalArrangement = Arrangement.spacedBy(14.dp)) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Text(
                stringResource(R.string.place_section) + " *",
                style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, color = Ims.Ink,
                modifier = Modifier.weight(1f),
            )
            InfoTipButton(stringResource(if (withMoney) R.string.place_note else R.string.place_invite_note), stringResource(R.string.place_section))
        }
        PlacePicker(state, places)
        if (withMoney) {
            FormSection(stringResource(R.string.place_amount) + " *") { MoneyField(state.amount) { state.amount = it } }
            FormSection(stringResource(R.string.place_date) + " *") {
                com.zamzamint.ims.ui.components.PickDateField(state.date, { state.date = it }, title = stringResource(R.string.place_date), max = LocalDate.now())
            }
            FormSection(stringResource(R.string.place_method) + " *") {
                ChipPick(methods.ifEmpty { listOf(Choice("cash", "Cash")) }, state.method) { state.method = it }
            }
            FormSection(stringResource(R.string.place_reference)) { PlainField(state.reference, { state.reference = it.take(255) }) }
            OptionRow(CeoIcons.HourglassTop, stringResource(R.string.place_pending), state.pending, enabled = true) { state.pending = it }
        }
    }
}

/** Group / Project, then the open ones of that kind. */
@Composable
internal fun PlacePicker(state: PlaceMoneyState, places: List<PlaceChoice>) {
    if (places.isEmpty()) {
        Text(stringResource(R.string.place_none), style = MaterialTheme.typography.bodyMedium, color = Ims.Red)
        return
    }
    val kinds = places.map { it.kind }.distinct()
    val kind = state.kind.takeIf { it in kinds } ?: kinds.first()
    if (kinds.size > 1) {
        ChipPick(
            listOf(Choice("group", stringResource(R.string.place_kind_group)), Choice("project", stringResource(R.string.place_kind_project))),
            kind,
        ) { state.kind = it }
    }
    PickList(places.filter { it.kind == kind }.map { Choice(it.key, it.label) }, state.place) { state.place = it }
}

/** An investor already on the books joins a group or project with the money (owner 2026-12-17). */
@Composable
fun PlaceInvestorScreen(
    session: Session,
    load: suspend () -> Pair<InvestorDetail, CompanyChoices>,
    onSave: suspend (InvestorDetail, PlaceMoney) -> String?,
    onSaved: () -> Unit,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    val actions = rememberActions()
    val run = runner(actions) { onSaved() }

    PageFrame(stringResource(R.string.place_add), session, onBack, art = "ill_investors_people") {
        Loadable(load, onSignedOut) { (investor, options) ->
            val places = options.places.filter { it.companyId == investor.companyId }
            val state = rememberPlaceMoney(investor.invitedFor?.key?.takeIf { k -> places.any { it.key == k } }.orEmpty())
            var tried by rememberSaveable { mutableStateOf(false) }
            val missing = placeMoneyMissing(state, places)

            Column(
                Modifier.fillMaxSize().imePadding().verticalScroll(rememberScrollState()).deskCentre().padding(horizontal = 16.dp),
                verticalArrangement = Arrangement.spacedBy(14.dp),
            ) {
                Text(investor.name, style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.ExtraBold, color = Ims.Ink)
                PlaceMoneyFields(state, places, options.paymentMethods)
                if (tried && missing.isNotEmpty()) ErrorLine(stringResource(R.string.form_missing, missing.joinToString(", ")))
                LimeActionButton(
                    stringResource(R.string.place_save),
                    onClick = {
                        if (missing.isNotEmpty()) { tried = true; return@LimeActionButton }
                        run { onSave(investor, state.toMoney()) }
                    },
                    modifier = Modifier.fillMaxWidth(),
                    enabled = !actions.busy,
                )
                Spacer(Modifier.height(pageBottom()))
            }
        }
    }
    ActionErrorDialog(actions)
}
