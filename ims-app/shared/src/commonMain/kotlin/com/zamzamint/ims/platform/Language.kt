package com.zamzamint.ims.platform

/** Where the app's language is kept on each platform (AppLanguage is the one the screens use). */
expect object PlatformLanguage {
    /** The language at start ("bn" / "en"). */
    fun initialTag(): String
    /** The language now ("bn" / "en"). */
    fun current(): String
    /** Saves [tag] and shows the app in it (Android may rebuild the screen). */
    fun apply(tag: String)
}
