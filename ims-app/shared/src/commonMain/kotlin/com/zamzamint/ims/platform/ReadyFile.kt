package com.zamzamint.ims.platform

import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue

/**
 * A file that is ready but could not be shared or opened on its own (web only, WEB-IPHONE-PLAN.md):
 * Safari on an iPhone lets a page share or open a file only right after a tap, and a file made after a
 * download comes too late. The app then shows "<file> is ready" with one button (ReadyFileHost); that
 * tap shares or opens it. [action] must run at once inside the tap (no waiting before it).
 * Android never sets it.
 */
object ReadyFile {
    enum class Kind { Share, Open }
    class Item(val fileName: String, val kind: Kind, val action: () -> Unit, val id: Long)

    private var counter = 0L
    var current by mutableStateOf<Item?>(null)
        private set

    fun offer(fileName: String, kind: Kind, action: () -> Unit) {
        current = Item(fileName, kind, action, ++counter)
    }

    fun dismiss() { current = null }
}
