package com.zamzamint.ims.ui

import androidx.compose.animation.AnimatedContentScope
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.runtime.getValue
import androidx.compose.runtime.movableContentOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberUpdatedState
import androidx.navigation.NamedNavArgument
import androidx.navigation.NavBackStackEntry
import androidx.navigation.NavGraphBuilder
import androidx.navigation.compose.composable as navComposable
import androidx.savedstate.read
import com.zamzamint.ims.ui.home.LocalCacheScope

/**
 * The app's `composable(route) { }` (used in ImsApp's NavHost in place of Navigation's own):
 * the same page, drawn so that a page opened again shows its last figures at once
 * (owner 2026-12-17: "every section loads before and after", the app must not wait).
 *
 * Why: `Loadable` keeps each page's last answer in [com.zamzamint.ims.data.AppCache], under
 * the page's place in the screen tree. Navigation puts every opening of a page under a new
 * random id, so that place changed every time: a page opened a second time never found its
 * answer and showed the spinner until the server replied again. Here each page is drawn as
 * movable content, whose place in the tree starts from the page itself (the Compose runtime
 * roots the key of movable content at the content), and its cache scope is its own route and
 * arguments, not the page on top. A page opened again now shows at once and refreshes quietly.
 */
fun NavGraphBuilder.composable(
    route: String,
    arguments: List<NamedNavArgument> = emptyList(),
    content: @Composable AnimatedContentScope.(NavBackStackEntry) -> Unit,
) {
    navComposable(route, arguments) { entry ->
        val animated = this
        val prefix = LocalCacheScope.current
        val scope = remember(entry, prefix) {
            val args = entry.arguments?.read { toMap() }?.entries?.sortedBy { it.key }?.joinToString("&") { (k, v) -> "$k=$v" }.orEmpty()
            "$prefix:${entry.destination.route.orEmpty()}:$args"
        }
        val latest by rememberUpdatedState(content)
        val page = remember { movableContentOf { e: NavBackStackEntry -> latest(animated, e) } }
        CompositionLocalProvider(LocalCacheScope provides scope) { page(entry) }
    }
}
