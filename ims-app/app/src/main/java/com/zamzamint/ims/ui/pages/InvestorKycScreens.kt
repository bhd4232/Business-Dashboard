package com.zamzamint.ims.ui.pages

import android.app.Activity
import android.app.DatePickerDialog
import com.zamzamint.ims.ui.components.CeoIcons
import android.content.Context
import android.content.ContextWrapper
import android.graphics.BitmapFactory
import android.net.Uri
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.IntentSenderRequest
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.Image
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.*
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import com.zamzamint.ims.ui.components.ImsTextButton as TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.produceState
import androidx.compose.runtime.remember
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.ImageBitmap
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import androidx.core.content.FileProvider
import com.google.mlkit.vision.documentscanner.GmsDocumentScannerOptions
import com.google.mlkit.vision.documentscanner.GmsDocumentScanning
import com.google.mlkit.vision.documentscanner.GmsDocumentScanningResult
import com.zamzamint.ims.R
import kotlinx.coroutines.launch
import com.zamzamint.ims.data.AgreementList
import com.zamzamint.ims.data.AgreementRow
import com.zamzamint.ims.data.AppError
import com.zamzamint.ims.data.AppException
import com.zamzamint.ims.data.Choice
import com.zamzamint.ims.data.KycForm
import com.zamzamint.ims.data.KycItem
import com.zamzamint.ims.data.KycList
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.ui.components.BentoCard
import com.zamzamint.ims.ui.components.BentoStat
import com.zamzamint.ims.ui.components.BentoSummary
import com.zamzamint.ims.ui.components.LimeActionButton
import com.zamzamint.ims.ui.components.Pastel
import com.zamzamint.ims.ui.components.PastelBadge
import com.zamzamint.ims.ui.components.PillTone
import com.zamzamint.ims.ui.components.SoftEmpty
import com.zamzamint.ims.ui.components.SoftSection
import com.zamzamint.ims.ui.components.StatusPill
import com.zamzamint.ims.ui.components.TintPillButton
import com.zamzamint.ims.ui.home.Loadable
import com.zamzamint.ims.ui.theme.Ims
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import java.io.File
import java.time.LocalDate
import java.time.ZoneId
import java.time.format.DateTimeFormatter
import java.util.Locale

/*
 * Investor Portal phase 2 (docs/mobile-app/ARCHITECTURE.md I11, I6): KYC and
 * agreements. The ERP decides everything with the same services as the web
 * portal (KycService, AgreementService). The NID card is scanned with
 * Google's on-device document scanner (ML Kit, through Google Play
 * services): it finds the card's edges, straightens and crops it, and the
 * picture never leaves the phone except to our own server. Where the
 * scanner is not available the phone camera is used instead.
 */

// ---------------------------------------------------------------- I11 KYC

@Composable
fun MyKycScreen(
    session: Session,
    load: suspend () -> KycList,
    onSend: suspend (KycForm) -> String?,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    val context = LocalContext.current
    val actions = rememberActions()
    var reload by remember { mutableStateOf(0) }
    val run = runner(actions) { reload++ }

    PageFrame(stringResource(R.string.my_kyc_title), session, onBack) {
        Loadable(load, onSignedOut, reloadKey = reload) { list ->
            if (list.items.isEmpty()) {
                Column(Modifier.fillMaxSize().padding(horizontal = 16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                    NoteBento(stringResource(R.string.kyc_not_open))
                    SoftEmpty()
                }
                return@Loadable
            }

            var companyId by rememberSaveable { mutableStateOf(list.items.first().companyId) }
            val item = list.items.firstOrNull { it.companyId == companyId } ?: list.items.first()
            var nid by rememberSaveable { mutableStateOf("") }
            var dob by rememberSaveable { mutableStateOf("") }
            var front by rememberSaveable { mutableStateOf<Uri?>(null) }
            var back by rememberSaveable { mutableStateOf<Uri?>(null) }
            var selfie by rememberSaveable { mutableStateOf<Uri?>(null) }

            val scanFront = rememberCardScanner { front = it }
            val scanBack = rememberCardScanner { back = it }
            val takeSelfie = rememberCameraShot { selfie = it }

            // What still stops "Send for checking", named under the button so nobody is left guessing.
            val lNid = stringResource(R.string.kyc_nid_number)
            val lDob = stringResource(R.string.kyc_birth_date)
            val lFront = stringResource(R.string.kyc_nid_front)
            val lBack = stringResource(R.string.kyc_nid_back)
            val lSelfie = stringResource(R.string.kyc_selfie_short)
            val missing = buildList {
                if (item.needsNidNumber && nid.length !in 10..17) add(lNid)
                if (item.needsDateOfBirth && !isBirthDate(dob)) add(lDob)
                if (front == null) add(lFront)
                if (back == null) add(lBack)
                if (selfie == null) add(lSelfie)
            }
            val ready = missing.isEmpty()

            Column(
                Modifier.fillMaxSize().imePadding().verticalScroll(rememberScrollState()).padding(horizontal = 16.dp),
                verticalArrangement = Arrangement.spacedBy(14.dp),
            ) {
                if (list.items.size > 1) {
                    FormSection(stringResource(R.string.support_which_company)) {
                        PickList(list.items.map { Choice(it.companyId.toString(), it.company) }, companyId.toString()) { companyId = it.toLong() }
                    }
                }
                KycStatusCard(item)

                if (item.canSend) {
                    NoteBento(stringResource(R.string.kyc_tip))
                    if (item.needsNidNumber) {
                        FormSection(stringResource(R.string.kyc_nid_number)) {
                            // Bangla digits (০-৯) are turned into 0-9, so either keyboard works.
                            PlainField(nid, { nid = asciiDigits(it).filter { c -> c in '0'..'9' }.take(17) }, keyboard = KeyboardType.Number)
                        }
                    }
                    if (item.needsDateOfBirth) {
                        FormSection(stringResource(R.string.kyc_birth_date)) {
                            BirthDateField(dob) { dob = it }
                        }
                    }
                    PictureSlot(stringResource(R.string.kyc_nid_front), CeoIcons.CreditCard, front, stringResource(R.string.kyc_scan), actions.busy, scanFront)
                    PictureSlot(stringResource(R.string.kyc_nid_back), CeoIcons.CreditCard, back, stringResource(R.string.kyc_scan), actions.busy, scanBack)
                    PictureSlot(stringResource(R.string.kyc_selfie), CeoIcons.Face, selfie, stringResource(R.string.kyc_take_selfie), actions.busy, takeSelfie)
                    if (missing.isNotEmpty()) {
                        Text(
                            stringResource(R.string.kyc_still_needed, missing.joinToString(", ")),
                            style = MaterialTheme.typography.bodyMedium, color = Ims.TextMuted,
                            modifier = Modifier.fillMaxWidth(),
                        )
                    }
                    LimeActionButton(
                        stringResource(R.string.kyc_send),
                        onClick = {
                            val uris = listOfNotNull(front, back, selfie)
                            run {
                                val photos = readPhotos(context, uris)?.takeIf { it.size == 3 }
                                    ?: throw AppException(AppError.Refused(context.getString(R.string.photo_unreadable)))
                                onSend(KycForm(item.companyId, photos[0], photos[1], photos[2], nid, dob)).also {
                                    // Sent: the ID card and selfie copies in the app's cache are not kept (security, 2026-12-16).
                                    withContext(Dispatchers.IO) { File(context.cacheDir, "photos").listFiles()?.filter { it.name.startsWith("kyc-") || it.name.startsWith("upload-") }?.forEach { it.delete() } }
                                }
                            }
                        },
                        modifier = Modifier.fillMaxWidth(),
                        enabled = ready && !actions.busy,
                    )
                }
                Spacer(Modifier.height(pageBottom()))
            }
        }
    }
    ActionErrorDialog(actions)
}

@Composable
private fun KycStatusCard(item: KycItem) {
    val (tone, pill) = when (item.status) {
        "verified" -> Pastel.Lime to PillTone.Lime
        "pending" -> Pastel.Sky to PillTone.Amber
        "rejected" -> Pastel.Rose to PillTone.Red
        else -> Pastel.Lavender to PillTone.Amber
    }
    BentoCard(Modifier.fillMaxWidth().padding(top = 4.dp)) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            PastelBadge(if (item.status == "verified") CeoIcons.VerifiedUser else CeoIcons.Badge, tone, 44.dp)
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Title(stringResource(R.string.kyc_your_kyc))
                Muted(item.company)
            }
            StatusPill(item.statusLabel.ifBlank { item.status }, pill)
        }
        Spacer(Modifier.height(10.dp))
        Text(
            stringResource(
                when (item.status) {
                    "verified" -> R.string.kyc_state_verified
                    "pending" -> R.string.kyc_state_pending
                    "rejected" -> R.string.kyc_state_rejected
                    else -> R.string.kyc_state_new
                },
            ),
            style = MaterialTheme.typography.bodyMedium, color = Ims.Ink,
        )
        item.note?.takeIf { it.isNotBlank() }?.let {
            Spacer(Modifier.height(6.dp))
            Text(stringResource(R.string.kyc_not_accepted, it), style = MaterialTheme.typography.bodyMedium, color = Ims.Red)
        }
    }
}

/** 0-9 for any digit the keyboard gives (Bangla ০-৯ included); everything else is kept as it is. */
internal fun asciiDigits(text: String): String = buildString(text.length) {
    text.forEach { c -> val d = Character.digit(c, 10); append(if (d >= 0) ('0' + d) else c) }
}

/** A date the server takes as a date of birth: year-month-day, a real day, 18 years old or more (the web form's rule). */
internal fun isBirthDate(value: String): Boolean =
    runCatching { LocalDate.parse(value) }.getOrNull()?.let { !it.isAfter(LocalDate.now().minusYears(18)) } == true

/**
 * Date of birth chosen from the calendar, never typed: many phone number pads have
 * no "-" key, and a typed date in Bangla digits never matched. Sent as 1990-01-31.
 */
@Composable
private fun BirthDateField(value: String, onChange: (String) -> Unit) {
    val context = LocalContext.current
    val day = runCatching { LocalDate.parse(value) }.getOrNull()
    val shown = day?.format(DateTimeFormatter.ofPattern("d MMM yyyy", Locale.getDefault())) ?: ""
    val latest = LocalDate.now().minusYears(18)
    Box(Modifier.fillMaxWidth()) {
        OutlinedTextField(
            value = shown, onValueChange = {}, readOnly = true, singleLine = true,
            placeholder = { Text(stringResource(R.string.kyc_pick_birth_date)) },
            trailingIcon = { Icon(Icons.Rounded.CalendarMonth, contentDescription = null) },
            shape = MaterialTheme.shapes.large, modifier = Modifier.fillMaxWidth(),
        )
        // A clear layer on top takes the tap (a read-only field would swallow it).
        Box(
            Modifier.matchParentSize().clickable {
                val start = day ?: latest.minusYears(12)
                DatePickerDialog(context, { _, y, m, d -> onChange(LocalDate.of(y, m + 1, d).toString()) }, start.year, start.monthValue - 1, start.dayOfMonth)
                    .apply { datePicker.maxDate = latest.atStartOfDay(ZoneId.systemDefault()).toInstant().toEpochMilli() }
                    .show()
            },
        )
    }
}

/**
 * One of the pictures: a small preview once taken, and the button to take (or take again).
 * With [onUpload] (owner 2026-12-15) the card has two buttons under it: "Scan" (Google's
 * scanner) and "Upload image" (a photo already on the phone), so a card can be added by hand too.
 */
@Composable
internal fun PictureSlot(
    title: String,
    icon: androidx.compose.ui.graphics.vector.ImageVector,
    uri: Uri?,
    action: String,
    busy: Boolean,
    onTake: () -> Unit,
    onUpload: (() -> Unit)? = null,
) {
    val context = LocalContext.current
    val preview by produceState<ImageBitmap?>(null, uri) { value = uri?.let { thumbnail(context, it) } }
    BentoCard(Modifier.fillMaxWidth()) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            val image = preview
            if (image != null) {
                Image(image, null, Modifier.size(64.dp).clip(RoundedCornerShape(14.dp)), contentScale = ContentScale.Crop)
            } else {
                PastelBadge(icon, Pastel.Sky, 64.dp)
            }
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Title(title)
                if (uri != null) StatusPill(stringResource(R.string.kyc_picture_ready), PillTone.Lime, compact = true) else Muted(stringResource(R.string.kyc_picture_missing))
            }
            if (onUpload == null) {
                TextButton(onClick = onTake, enabled = !busy) {
                    Text(if (uri == null) action else stringResource(R.string.kyc_again), color = Ims.Ink, style = MaterialTheme.typography.labelLarge)
                }
            }
        }
        if (onUpload != null) {
            Spacer(Modifier.height(12.dp))
            Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                TintPillButton(
                    if (uri == null) action else stringResource(R.string.kyc_scan_again),
                    onTake, Modifier.weight(1f), tone = Pastel.Lime, strong = true, enabled = !busy,
                )
                TintPillButton(stringResource(R.string.kyc_upload_image), onUpload, Modifier.weight(1f), tone = Pastel.Sky, enabled = !busy)
            }
        }
    }
}

/**
 * A picture already on the phone (gallery, Files, Drive): the phone's own picker. The picture is
 * copied into the app's private cache at once, so it is still there when the form is sent even if
 * the other app's permission has ended by then.
 */
@Composable
internal fun rememberImagePicker(onPicture: (Uri) -> Unit): () -> Unit {
    val context = LocalContext.current
    val scope = androidx.compose.runtime.rememberCoroutineScope()
    val latest by androidx.compose.runtime.rememberUpdatedState(onPicture)
    val launcher = rememberLauncherForActivityResult(ActivityResultContracts.GetContent()) { picked ->
        if (picked != null) {
            scope.launch {
                val copy = withContext(Dispatchers.IO) {
                    runCatching {
                        val dir = File(context.cacheDir, "photos").apply { mkdirs() }
                        val file = File(dir, "upload-${System.currentTimeMillis()}.jpg")
                        context.contentResolver.openInputStream(picked)?.use { input -> file.outputStream().use { input.copyTo(it) } } ?: return@runCatching null
                        FileProvider.getUriForFile(context, context.packageName + ".files", file)
                    }.getOrNull()
                }
                latest(copy ?: picked)
            }
        }
    }
    return remember(launcher) { { launcher.launch("image/*") } }
}

private suspend fun thumbnail(context: Context, uri: Uri): ImageBitmap? = withContext(Dispatchers.IO) {
    runCatching {
        val bounds = BitmapFactory.Options().apply { inJustDecodeBounds = true }
        context.contentResolver.openInputStream(uri)?.use { BitmapFactory.decodeStream(it, null, bounds) }
        var sample = 1
        while (maxOf(bounds.outWidth, bounds.outHeight) / (sample * 2) >= 200) sample *= 2
        context.contentResolver.openInputStream(uri)?.use { BitmapFactory.decodeStream(it, null, BitmapFactory.Options().apply { inSampleSize = sample }) }?.asImageBitmap()
    }.getOrNull()
}

/**
 * Google's document scanner for one side of the NID card: finds the edges,
 * straightens, crops and cleans it, and gives back one JPEG. Falls back to
 * the phone camera when Google Play services cannot run the scanner.
 */
@Composable
internal fun rememberCardScanner(onPicture: (Uri) -> Unit): () -> Unit {
    val context = LocalContext.current
    val camera = rememberCameraShot(onPicture)
    val launcher = rememberLauncherForActivityResult(ActivityResultContracts.StartIntentSenderForResult()) { result ->
        if (result.resultCode == Activity.RESULT_OK) {
            GmsDocumentScanningResult.fromActivityResultIntent(result.data)?.pages?.firstOrNull()?.imageUri?.let(onPicture)
        }
    }
    return remember(context) {
        {
            val activity = context.findActivity()
            if (activity == null) {
                camera()
            } else {
                val options = GmsDocumentScannerOptions.Builder()
                    .setScannerMode(GmsDocumentScannerOptions.SCANNER_MODE_FULL)
                    .setResultFormats(GmsDocumentScannerOptions.RESULT_FORMAT_JPEG)
                    .setGalleryImportAllowed(true)
                    .setPageLimit(1)
                    .build()
                GmsDocumentScanning.getClient(options).getStartScanIntent(activity)
                    .addOnSuccessListener { launcher.launch(IntentSenderRequest.Builder(it).build()) }
                    .addOnFailureListener { camera() }
            }
        }
    }
}

/** The phone camera, saving into the app's private cache (shared through the app's own FileProvider). */
@Composable
private fun rememberCameraShot(onPicture: (Uri) -> Unit): () -> Unit {
    val context = LocalContext.current
    // Saved, not only remembered: the camera app often makes Android rebuild this screen
    // (turning the phone, little memory), and a forgotten address dropped the photo.
    var pending by rememberSaveable { mutableStateOf<Uri?>(null) }
    val camera = rememberLauncherForActivityResult(ActivityResultContracts.TakePicture()) { ok ->
        val uri = pending
        if (ok && uri != null) onPicture(uri)
        pending = null
    }
    return {
        val dir = File(context.cacheDir, "photos").apply { mkdirs() }
        val file = File(dir, "kyc-${System.currentTimeMillis()}.jpg")
        val uri = FileProvider.getUriForFile(context, context.packageName + ".files", file)
        pending = uri
        camera.launch(uri)
    }
}

private tailrec fun Context.findActivity(): Activity? = when (this) {
    is Activity -> this
    is ContextWrapper -> baseContext.findActivity()
    else -> null
}

// ---------------------------------------------------------------- I6 Agreements

@Composable
fun MyAgreementsScreen(
    session: Session,
    load: suspend () -> AgreementList,
    onAccept: suspend (AgreementRow) -> String?,
    onSignedOut: () -> Unit,
    onBack: () -> Unit,
) {
    var reload by remember { mutableStateOf(0) }
    val actions = rememberActions()
    val run = runner(actions) { reload++ }
    var confirm by remember { mutableStateOf<AgreementRow?>(null) }

    PageFrame(stringResource(R.string.agreements_title), session, onBack) {
        Column(Modifier.fillMaxSize()) {
            Loadable(load, onSignedOut, reloadKey = reload) { d ->
                val many = (d.waiting + d.accepted).map { it.companyId }.distinct().size > 1
                LazyColumn(Modifier.fillMaxSize().padding(horizontal = 16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                    item {
                        BentoSummary(
                            value = d.waiting.size.toString(),
                            label = stringResource(R.string.agreements_waiting),
                            icon = CeoIcons.Description,
                            modifier = Modifier.padding(top = 4.dp),
                            stats = listOf(
                                BentoStat(d.accepted.size.toString(), stringResource(R.string.agreements_accepted), CeoIcons.TaskAlt, Pastel.Lime),
                            ),
                        )
                    }
                    if (d.waiting.isEmpty()) item { NoteBento(stringResource(R.string.agreements_none_waiting)) }
                    items(d.waiting, key = { "w-${it.companyId}-${it.id}" }) { a ->
                        BentoCard(Modifier.fillMaxWidth()) {
                            Row(verticalAlignment = Alignment.CenterVertically) {
                                PastelBadge(CeoIcons.Description, Pastel.Peach, 42.dp)
                                Spacer(Modifier.width(12.dp))
                                Column(Modifier.weight(1f)) {
                                    Title(a.title)
                                    Muted(listOfNotNull(stringResource(R.string.agreements_version, a.version), a.company.takeIf { many }).joinToString(" · "))
                                }
                            }
                            Spacer(Modifier.height(10.dp))
                            Text(a.body, style = MaterialTheme.typography.bodyMedium, color = Ims.Ink)
                            Spacer(Modifier.height(12.dp))
                            LimeActionButton(
                                stringResource(R.string.agreements_agree),
                                onClick = { confirm = a },
                                modifier = Modifier.fillMaxWidth(),
                                enabled = !actions.busy,
                            )
                        }
                    }
                    if (d.accepted.isNotEmpty()) item { SoftSection(stringResource(R.string.agreements_accepted)) }
                    items(d.accepted, key = { "a-${it.companyId}-${it.id}" }) { a -> AcceptedCard(a, many) }
                    item { Spacer(Modifier.height(pageBottom())) }
                }
            }
        }
    }
    confirm?.let { a ->
        ConfirmDialog(
            title = stringResource(R.string.agreements_agree),
            text = stringResource(R.string.agreements_confirm, a.title),
            confirmText = stringResource(R.string.agreements_agree),
            busy = actions.busy,
            onDismiss = { confirm = null },
            onConfirm = { confirm = null; run { onAccept(a) } },
        )
    }
    ActionErrorDialog(actions)
}

@Composable
private fun AcceptedCard(a: AgreementRow, many: Boolean) {
    var open by rememberSaveable(a.companyId, a.id) { mutableStateOf(false) }
    BentoCard(Modifier.fillMaxWidth()) {
        Row(verticalAlignment = Alignment.CenterVertically) {
            PastelBadge(CeoIcons.TaskAlt, Pastel.Lime, 42.dp)
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Title(a.title)
                Muted(
                    listOfNotNull(
                        stringResource(R.string.agreements_version, a.version),
                        stringResource(R.string.agreements_accepted_on, day(a.acceptedAt)),
                        a.company.takeIf { many },
                    ).joinToString(" · "),
                )
            }
            TextButton(onClick = { open = !open }) {
                Text(stringResource(if (open) R.string.agreements_hide else R.string.agreements_read), color = Ims.Ink, style = MaterialTheme.typography.labelLarge)
            }
        }
        if (open) {
            Spacer(Modifier.height(8.dp))
            Text(a.body, style = MaterialTheme.typography.bodyMedium, color = Ims.Ink)
        }
    }
}
