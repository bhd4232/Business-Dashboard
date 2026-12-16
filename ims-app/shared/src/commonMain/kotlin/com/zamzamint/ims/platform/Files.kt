package com.zamzamint.ims.platform

import androidx.compose.runtime.Composable
import androidx.compose.ui.graphics.ImageBitmap
import com.zamzamint.ims.data.Photo

/*
 * Files the person picks or photographs (WEB-IPHONE-PLAN.md §2).
 * Android: a content Uri from the gallery / file picker / camera (unchanged behaviour).
 * Web: the browser's File from <input type="file"> (iPhone: Photo Library, Take Photo, Files).
 */

/** A file chosen by the person. Read it only when it is needed (it can be large). */
expect class PlatformFile {
    /** The file's own name ("invoice.pdf"), or null when the platform does not say. */
    val name: String?
    /** "image/jpeg", "application/pdf" …, or null when unknown. */
    val mime: String?
    /** Size in bytes, or -1 when unknown. */
    val size: Long
}

/** The whole file, or null when it cannot be read or is bigger than [maxBytes]. */
expect suspend fun PlatformFile.readBytes(maxBytes: Long = Long.MAX_VALUE): ByteArray?

/**
 * A picture made upright (EXIF) and smaller (longest side <= [side] px), as JPEG 85% —
 * what the server gets for every photo the app sends. Null when it is not a readable picture.
 */
expect suspend fun PlatformFile.readPhoto(side: Int): Photo?

/** A small preview of a picture (longest side about [side] px), or null. */
expect suspend fun PlatformFile.thumbnail(side: Int): ImageBitmap?

/** Picture bytes (JPEG / PNG / WebP) → an image the screens can draw. */
expect fun ByteArray.toImageBitmap(): ImageBitmap?

/**
 * Remembers a "choose a file" action. [mimeTypes]: e.g. arrayOf("image/…") or
 * arrayOf("application/pdf", "image/…"). Calling the returned function opens the picker;
 * [onPicked] gets the chosen files (empty when the person cancels).
 */
@Composable
expect fun rememberFilePicker(mimeTypes: Array<String>, multiple: Boolean = false, onPicked: (List<PlatformFile>) -> Unit): () -> Unit

/** Remembers a "take a photo" action (the camera); [onPicked] gets null when the person cancels. */
@Composable
expect fun rememberCamera(onPicked: (PlatformFile?) -> Unit): () -> Unit

/**
 * Remembers a "choose from the gallery" action for one kind of file (e.g. "image/…").
 * Android: the gallery's own picker (GetContent); web: the same browser picker as [rememberFilePicker].
 */
@Composable
expect fun rememberGalleryPicker(mime: String, multiple: Boolean = false, onPicked: (List<PlatformFile>) -> Unit): () -> Unit

/**
 * Remembers "save as": Android asks where to keep the file (Downloads, Drive …), as before;
 * the web downloads it (iPhone: Files → Downloads). [onDone] gets whether it was saved
 * (null when the person cancelled).
 */
@Composable
expect fun rememberSaveAs(mime: String, onDone: (Boolean?) -> Unit): (fileName: String, bytes: ByteArray) -> Unit

/** A scanned paper: one PDF and a small picture of each page. */
class ScannedDoc(val pdf: ByteArray, val pages: List<ImageBitmap>)

/**
 * Remembers "scan a paper". Android: Google's document scanner (edges found, pages straightened), as
 * before; web: the camera / photo library, the photos made into one PDF on the phone. [onScanned] gets
 * null when the person cancelled; [onUnavailable] runs when the scanner cannot start.
 */
@Composable
expect fun rememberDocumentScanner(onScanned: (ScannedDoc?) -> Unit, onUnavailable: () -> Unit): () -> Unit

/** Keeps a chosen file in a screen's saved state: rememberSaveable(stateSaver = PlatformFileSaver) { … }. */
expect val PlatformFileSaver: androidx.compose.runtime.saveable.Saver<PlatformFile?, Any>

/**
 * Remembers "scan one card" (NID side, trade licence …). Android: Google's document scanner (edges
 * found, straightened, cleaned), falling back to the camera; web: the camera.
 */
@Composable
expect fun rememberCardScanner(onPicture: (PlatformFile) -> Unit): () -> Unit

/**
 * A picture already on the phone (gallery, Files, Drive), for "Upload image" next to a scan (owner 2026-12-15).
 * Android: the phone's own picker, and the picture is copied into the app's private cache at once, so it is
 * still there when the form is sent even if the other app's permission has ended. Web: the browser's picker.
 */
@Composable
expect fun rememberImagePicker(onPicture: (PlatformFile) -> Unit): () -> Unit
