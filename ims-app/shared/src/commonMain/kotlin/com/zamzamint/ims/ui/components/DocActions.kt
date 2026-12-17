package com.zamzamint.ims.ui.components

import com.zamzamint.ims.platform.*

import com.zamzamint.ims.data.DocFile
import com.zamzamint.ims.platform.ShareTarget
import com.zamzamint.ims.platform.openFile
import com.zamzamint.ims.platform.shareFileTo

/*
 * A paper the server made (PDF, Excel, Word …), opened or shared the same way on the phone and in
 * the web app (WEB-IPHONE-PLAN.md §2). [noApp] is shown when nothing on the device can take it.
 */

/** Opens [doc] with something that can show it (PDF viewer, Word, Safari's viewer on iPhone). */
suspend fun openDoc(doc: DocFile, noApp: String) {
    if (!openFile(doc.bytes, doc.name, doc.mime)) AppToast.info(noApp)
}

/** Hands [doc] to the share sheet (WhatsApp, mail …); [title] heads the chooser. */
suspend fun shareDoc(doc: DocFile, title: String?, noApp: String, target: ShareTarget = ShareTarget.Any, subject: String? = null, text: String? = null) {
    if (!shareFileTo(target, doc.bytes, doc.name, doc.mime, subject, text, title)) AppToast.info(noApp)
}
