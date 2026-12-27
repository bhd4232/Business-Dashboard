package com.zamzamint.ims.ui.pages

import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import com.zamzamint.ims.ui.components.ImsAlertDialog as AlertDialog
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Switch
import androidx.compose.material3.Text
import com.zamzamint.ims.ui.components.ImsTextButton as TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateMapOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import com.zamzamint.ims.platform.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.data.AppError
import com.zamzamint.ims.data.AppException
import com.zamzamint.ims.data.Photo
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.data.WebProduct
import com.zamzamint.ims.ui.auth.errorText
import com.zamzamint.ims.ui.components.BentoCard
import com.zamzamint.ims.ui.components.LimeActionButton
import com.zamzamint.ims.ui.components.Pastel
import com.zamzamint.ims.ui.components.SoftChip
import com.zamzamint.ims.ui.components.SoftSection
import com.zamzamint.ims.ui.components.TintPillButton
import com.zamzamint.ims.ui.home.Loadable
import com.zamzamint.ims.ui.theme.Ims
import com.zamzamint.ims.ui.desktop.WhNarrow
import com.zamzamint.ims.ui.desktop.WhPair
import kotlinx.coroutines.launch
import kotlinx.serialization.json.JsonNull
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.addJsonObject
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.put
import kotlinx.serialization.json.putJsonArray

/*
 * The website part of a product (owner 2026-12-12: products, blog posts and leads are the three things the app
 * must control on the websites). The same fields as the web form's website sections: availability label, show
 * price, pre-order, brand, model number, short description, lead time, minimum-order text (each with its Bangla),
 * the specification table, the gallery pictures and the search-engine texts. Name, prices, stock, the main picture
 * and the description stay on the product page itself. The server decides every rule.
 */

/** The texts of the form: key → label. Each has a Bangla box under it. */
private val WEB_PRODUCT_TEXTS = listOf(
    "short_description" to R.string.webp_short_description,
    "lead_time" to R.string.webp_lead_time,
    "moq_text" to R.string.webp_moq_text,
)

private val WEB_PRODUCT_SEO = listOf(
    "meta_title" to R.string.webp_meta_title,
    "meta_description" to R.string.webp_meta_description,
)

private class SpecRow(label: String, labelBn: String, value: String, valueBn: String) {
    var label by mutableStateOf(label)
    var labelBn by mutableStateOf(labelBn)
    var value by mutableStateOf(value)
    var valueBn by mutableStateOf(valueBn)
}

private fun WebProduct.textOf(key: String): String = when (key) {
    "short_description" -> shortDescription
    "short_description_bn" -> shortDescriptionBn
    "lead_time" -> leadTime
    "lead_time_bn" -> leadTimeBn
    "moq_text" -> moqText
    "moq_text_bn" -> moqTextBn
    "meta_title" -> metaTitle
    "meta_title_bn" -> metaTitleBn
    "meta_description" -> metaDescription
    "meta_description_bn" -> metaDescriptionBn
    "brand" -> brand
    "model_number" -> modelNumber
    else -> null
}.orEmpty()

@Composable
fun WebProductScreen(
    session: Session,
    load: suspend () -> WebProduct,
    save: suspend (JsonObject) -> WebProduct,
    gallery: suspend (Photo?, String?) -> WebProduct,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    var reload by remember { mutableIntStateOf(0) }
    var live by remember { mutableStateOf<WebProduct?>(null) }
    PageFrame(stringResource(R.string.webp_title), session, onBack, info = stringResource(R.string.webp_info)) {
        Loadable(load = { load().also { live = it } }, onSignedOut = onSignedOut, reloadKey = reload) { fetched ->
            val p = live ?: fetched
            WebProductForm(p, save, gallery, onSignedOut) { updated -> live = updated }
        }
    }
}

@Composable
private fun WebProductForm(
    p: WebProduct,
    save: suspend (JsonObject) -> WebProduct,
    gallery: suspend (Photo?, String?) -> WebProduct,
    onSignedOut: () -> Unit,
    onChanged: (WebProduct) -> Unit,
) {
    val scope = rememberCoroutineScope()
    val doneText = stringResource(R.string.done_ok)
    val unreadable = stringResource(R.string.photo_unreadable)
    val editable = p.canUpdate

    // The form keeps its own copy; it starts again from the server's answer after each save.
    val texts = remember(p) {
        mutableStateMapOf<String, String>().apply {
            (listOf("brand", "model_number") + (WEB_PRODUCT_TEXTS + WEB_PRODUCT_SEO).flatMap { listOf(it.first, it.first + "_bn") })
                .forEach { put(it, p.textOf(it)) }
        }
    }
    var availability by remember(p) { mutableStateOf(p.availabilityMode) }
    var showPrice by remember(p) { mutableStateOf(p.showPrice) }
    var preorder by remember(p) { mutableStateOf(p.isPreorder) }
    val specs = remember(p) { mutableStateListOf<SpecRow>().apply { p.specs.forEach { add(SpecRow(it.label, it.labelBn.orEmpty(), it.value, it.valueBn.orEmpty())) } } }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<Throwable?>(null) }
    var picking by remember { mutableStateOf(false) }
    var showSeo by remember { mutableStateOf(false) }

    fun run(block: suspend () -> WebProduct, after: () -> Unit = {}) {
        busy = true
        error = null
        scope.launch {
            runCatching { block() }
                .onSuccess { updated ->
                    com.zamzamint.ims.ui.components.AppToast.show(updated.message?.takeIf { it.isNotBlank() } ?: doneText)
                    onChanged(updated)
                    after()
                }
                .onFailure { e -> if ((e as? AppException)?.error == AppError.SignedOut) onSignedOut() else error = e }
            busy = false
        }
    }

    // Desktop: the form keeps a comfortable width, English and বাংলা side by side (DESKTOP-WEB-PLAN.md §4).
    WhNarrow(920.dp) {
    Column(
        Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 8.dp),
        verticalArrangement = Arrangement.spacedBy(10.dp),
    ) {
        Text(p.name, style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold, color = Ims.Ink)
        Muted(p.companyName, maxLines = 1)

        // ---------------------------------------------------------------- how it shows
        SoftSection(stringResource(R.string.webp_listing))
        BentoCard(Modifier.fillMaxWidth()) {
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                Muted(stringResource(R.string.webp_availability))
                Row(horizontalArrangement = Arrangement.spacedBy(6.dp), modifier = Modifier.fillMaxWidth()) {
                    Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                        p.availabilityOptions.chunked(3).forEach { row ->
                            Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                                row.forEach { o -> SoftChip(o.label, availability == o.value, { if (editable) availability = o.value }) }
                            }
                        }
                    }
                }
                HorizontalDivider(color = Ims.Outline)
                SwitchLine(stringResource(R.string.webp_show_price), showPrice, editable) { showPrice = it }
                SwitchLine(stringResource(R.string.webp_preorder), preorder, editable) { preorder = it }
            }
        }
        WhPair(
            { PlainBox(stringResource(R.string.webp_brand), texts, "brand", editable, 255) },
            { PlainBox(stringResource(R.string.webp_model_number), texts, "model_number", editable, 120) },
        )
        WEB_PRODUCT_TEXTS.forEach { (key, label) ->
            val max = if (key == "short_description") 500 else 191
            WhPair(
                { PlainBox(stringResource(label), texts, key, editable, max, lines = if (key == "short_description") 2 else 1) },
                { PlainBox(stringResource(R.string.web_in_bangla, stringResource(label)), texts, key + "_bn", editable, max, lines = if (key == "short_description") 2 else 1) },
            )
        }

        // ---------------------------------------------------------------- specification table
        SoftSection(stringResource(R.string.webp_specs))
        if (specs.isEmpty()) Muted(stringResource(R.string.webp_specs_none))
        specs.forEachIndexed { index, row ->
            BentoCard(Modifier.fillMaxWidth()) {
                Column(verticalArrangement = Arrangement.spacedBy(6.dp)) {
                    WhPair(
                        { SmallBox(stringResource(R.string.webp_spec_label), row.label, editable, 191) { row.label = it } },
                        { SmallBox(stringResource(R.string.webp_spec_value), row.value, editable, 2000) { row.value = it } },
                    )
                    WhPair(
                        { SmallBox(stringResource(R.string.web_in_bangla, stringResource(R.string.webp_spec_label)), row.labelBn, editable, 191) { row.labelBn = it } },
                        { SmallBox(stringResource(R.string.web_in_bangla, stringResource(R.string.webp_spec_value)), row.valueBn, editable, 2000) { row.valueBn = it } },
                    )
                    if (editable) {
                        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            if (index > 0) TintPillButton(stringResource(R.string.webp_move_up), { specs.add(index - 1, specs.removeAt(index)) }, Modifier.weight(1f), tone = Pastel.Sky)
                            TintPillButton(stringResource(R.string.webp_remove_row), { specs.removeAt(index) }, Modifier.weight(1f), tone = Pastel.Neutral)
                        }
                    }
                }
            }
        }
        if (editable && specs.size < 60) {
            TintPillButton(stringResource(R.string.webp_add_row), { specs.add(SpecRow("", "", "", "")) }, Modifier.fillMaxWidth(), tone = Pastel.Lime)
        }

        // ---------------------------------------------------------------- search engines
        SoftSection(stringResource(R.string.webp_seo))
        if (!showSeo) {
            TintPillButton(stringResource(R.string.webp_seo_open), { showSeo = true }, Modifier.fillMaxWidth(), tone = Pastel.Neutral)
        } else {
            WEB_PRODUCT_SEO.forEach { (key, label) ->
                val max = if (key == "meta_title") 191 else 320
                WhPair(
                    { PlainBox(stringResource(label), texts, key, editable, max, lines = if (key == "meta_title") 1 else 2) },
                    { PlainBox(stringResource(R.string.web_in_bangla, stringResource(label)), texts, key + "_bn", editable, max, lines = if (key == "meta_title") 1 else 2) },
                )
            }
        }

        error?.let { Text(errorText(it), style = MaterialTheme.typography.bodyMedium, color = Ims.Red) }
        if (editable) {
            LimeActionButton(stringResource(R.string.save), {
                run({ save(webProductJson(texts, availability, showPrice, preorder, specs)) })
            }, Modifier.fillMaxWidth(), enabled = !busy && specs.all { it.label.isNotBlank() && it.value.isNotBlank() })
            if (specs.any { it.label.isBlank() || it.value.isBlank() }) Muted(stringResource(R.string.webp_spec_fill))
        }

        // ---------------------------------------------------------------- gallery (saved at once)
        SoftSection(stringResource(R.string.webp_gallery, p.gallery.size, p.maxGallery))
        p.gallery.forEachIndexed { index, pic ->
            BentoCard(Modifier.fillMaxWidth()) {
                Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    Text(stringResource(R.string.webp_picture_n, index + 1), style = MaterialTheme.typography.bodyLarge, color = Ims.Ink, modifier = Modifier.weight(1f))
                    pic.url?.let { url ->
                        TextButton(onClick = { com.zamzamint.ims.platform.openUrl(url) }) {
                            Text(stringResource(R.string.webp_view), color = Ims.Ink)
                        }
                    }
                    if (editable) TextButton(onClick = { run({ gallery(null, pic.path) }) }, enabled = !busy) {
                        Text(stringResource(R.string.web_picture_remove), color = Ims.Red)
                    }
                }
            }
        }
        if (editable && p.gallery.size < p.maxGallery) {
            TintPillButton(stringResource(R.string.webp_add_picture), { picking = true }, Modifier.fillMaxWidth(), tone = Pastel.Sky)
        }

        // ---------------------------------------------------------------- downloads (web only)
        if (p.documents.isNotEmpty()) {
            SoftSection(stringResource(R.string.webp_documents))
            BentoCard(Modifier.fillMaxWidth()) {
                Column(verticalArrangement = Arrangement.spacedBy(4.dp)) {
                    p.documents.forEach { d -> Text(d.title, style = MaterialTheme.typography.bodyMedium, color = Ims.Ink) }
                }
            }
        }
        Spacer(Modifier.height(pageBottom()))
    }
    }

    if (picking) {
        val photos = remember { mutableStateListOf<com.zamzamint.ims.platform.PlatformFile>() }
        AlertDialog(
            onDismissRequest = { if (!busy) picking = false },
            title = { Text(stringResource(R.string.webp_add_picture)) },
            text = { Column(verticalArrangement = Arrangement.spacedBy(8.dp)) { PhotoPicker(photos = photos, max = 1, enabled = !busy) } },
            confirmButton = {
                TextButton(onClick = {
                    scope.launch {
                        val read = readPhotos(photos.toList())?.firstOrNull()
                        if (read == null) com.zamzamint.ims.ui.components.AppToast.info(unreadable)
                        else run({ gallery(read, null) }) { picking = false }
                    }
                }, enabled = !busy && photos.isNotEmpty()) { Text(stringResource(R.string.save)) }
            },
            dismissButton = { TextButton(onClick = { picking = false }, enabled = !busy) { Text(stringResource(R.string.cancel)) } },
            containerColor = Ims.Surface,
        )
    }
}

@Composable
private fun SwitchLine(label: String, checked: Boolean, enabled: Boolean, onChange: (Boolean) -> Unit) {
    Row(Modifier.fillMaxWidth(), verticalAlignment = Alignment.CenterVertically) {
        Text(label, style = MaterialTheme.typography.bodyLarge, color = Ims.Ink, modifier = Modifier.weight(1f))
        Switch(checked = checked, onCheckedChange = onChange, enabled = enabled)
    }
}

@Composable
private fun PlainBox(label: String, values: MutableMap<String, String>, key: String, enabled: Boolean, max: Int, lines: Int = 1) {
    OutlinedTextField(
        value = values[key].orEmpty(),
        onValueChange = { values[key] = it.take(max) },
        label = { Text(label) },
        enabled = enabled,
        singleLine = lines == 1,
        minLines = lines,
        shape = MaterialTheme.shapes.large,
        modifier = Modifier.fillMaxWidth(),
    )
}

@Composable
private fun SmallBox(label: String, value: String, enabled: Boolean, max: Int, onChange: (String) -> Unit) {
    OutlinedTextField(
        value = value,
        onValueChange = { onChange(it.take(max)) },
        label = { Text(label) },
        enabled = enabled,
        singleLine = true,
        shape = MaterialTheme.shapes.large,
        modifier = Modifier.fillMaxWidth(),
    )
}

private fun webProductJson(
    texts: Map<String, String>,
    availability: String,
    showPrice: Boolean,
    preorder: Boolean,
    specs: List<SpecRow>,
): JsonObject = buildJsonObject {
    texts.forEach { (key, value) -> if (value.isBlank()) put(key, JsonNull) else put(key, value.trim()) }
    put("availability_mode", availability)
    put("show_price", showPrice)
    put("is_preorder", preorder)
    putJsonArray("specs") {
        specs.forEach { row ->
            addJsonObject {
                put("label", row.label.trim())
                put("value", row.value.trim())
                if (row.labelBn.isNotBlank()) put("label_bn", row.labelBn.trim())
                if (row.valueBn.isNotBlank()) put("value_bn", row.valueBn.trim())
            }
        }
    }
}
