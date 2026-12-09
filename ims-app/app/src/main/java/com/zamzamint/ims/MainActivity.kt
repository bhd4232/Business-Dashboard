package com.zamzamint.ims

import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.compose.foundation.layout.consumeWindowInsets
import androidx.compose.foundation.layout.padding
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.rounded.ReceiptLong
import androidx.compose.material.icons.rounded.GridView
import androidx.compose.material.icons.rounded.Checklist
import androidx.compose.material.icons.rounded.Home
import androidx.compose.material.icons.rounded.Menu
import androidx.compose.material.icons.rounded.Notifications
import androidx.compose.material.icons.rounded.Work
import androidx.compose.material3.Badge
import androidx.compose.material3.BadgedBox
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.NavigationBar
import androidx.compose.material3.NavigationBarItem
import androidx.compose.material3.NavigationBarItemDefaults
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.unit.dp
import androidx.navigation.NavBackStackEntry
import androidx.navigation.NavHostController
import androidx.navigation.NavType
import androidx.navigation.compose.NavHost
import androidx.navigation.compose.composable
import androidx.navigation.compose.currentBackStackEntryAsState
import androidx.navigation.compose.rememberNavController
import androidx.navigation.navArgument
import com.zamzamint.ims.data.AppRole
import com.zamzamint.ims.data.Repository
import com.zamzamint.ims.data.SampleData
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.ui.auth.CodeSignInScreen
import com.zamzamint.ims.ui.auth.ForgotPasswordScreen
import com.zamzamint.ims.ui.auth.LoginScreen
import com.zamzamint.ims.ui.auth.RegisterScreen
import com.zamzamint.ims.ui.components.ImsBackground
import com.zamzamint.ims.ui.home.CeoArea
import com.zamzamint.ims.ui.home.CeoHomeScreen
import com.zamzamint.ims.ui.home.ComingSoonScreen
import com.zamzamint.ims.ui.home.InvestmentArea
import com.zamzamint.ims.ui.home.InvestmentCenterScreen
import com.zamzamint.ims.ui.pages.InvestorDetailScreen
import com.zamzamint.ims.ui.pages.InvestorsScreen
import com.zamzamint.ims.ui.pages.MoneyScreen
import com.zamzamint.ims.ui.pages.MoreScreen
import com.zamzamint.ims.ui.pages.NotificationsScreen
import com.zamzamint.ims.ui.pages.OfficeWorkScreen
import com.zamzamint.ims.ui.pages.ProfileScreen
import com.zamzamint.ims.ui.pages.ProjectDetailScreen
import com.zamzamint.ims.ui.pages.ProjectsScreen
import com.zamzamint.ims.ui.investor.FinBottomBar
import com.zamzamint.ims.ui.investor.FinTab
import com.zamzamint.ims.ui.investor.InvestorDashboard
import com.zamzamint.ims.ui.investor.InvestorDashboardScreen
import com.zamzamint.ims.ui.investor.InvestorDest
import com.zamzamint.ims.ui.investor.InvestorDocumentsScreen
import com.zamzamint.ims.ui.investor.InvestorMoreScreen
import com.zamzamint.ims.ui.investor.InvestorNotificationsScreen
import com.zamzamint.ims.ui.investor.InvestorPayoutsScreen
import com.zamzamint.ims.ui.investor.InvestorProfileScreen
import com.zamzamint.ims.ui.investor.InvestorProjectDetailScreen
import com.zamzamint.ims.ui.investor.InvestorProjectsScreen
import com.zamzamint.ims.ui.investor.InvestorStatementScreen
import com.zamzamint.ims.ui.theme.Fin
import com.zamzamint.ims.ui.theme.FinTheme
import com.zamzamint.ims.ui.theme.Ims
import com.zamzamint.ims.ui.theme.ImsTheme
import kotlinx.coroutines.async
import kotlinx.coroutines.coroutineScope
import kotlinx.coroutines.launch

class MainActivity : ComponentActivity() {
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        setContent { ImsTheme { ImsApp() } }
    }
}

private object Routes {
    const val Splash = "splash"
    const val Login = "login"
    const val Register = "register"
    const val CodeSignIn = "sign-in-code"
    const val Forgot = "forgot-password"
    const val Ceo = "ceo"
    const val Investor = "investor"
    const val Investment = "investment"
    const val More = "more"
    const val Profile = "profile"
    const val Soon = "soon/{title}"
    const val OfficeWork = "office-work"
    const val Investors = "investors"
    const val InvestorOne = "investors/{company}/{id}"
    const val Projects = "projects"
    const val ProjectOne = "projects/{company}/{id}"
    const val Money = "money"
    const val Notifications = "notifications"
    const val MyProjects = "my-projects"
    const val MyProjectOne = "my-projects/{company}/{id}/{currency}"
    const val Payouts = "payouts"
    const val Statement = "statement"
    const val Documents = "documents"
    fun soon(title: String) = "soon/" + android.net.Uri.encode(title)
}

/** Pages that need no signed-in person. */
private val publicRoutes = setOf(Routes.Splash, Routes.Login, Routes.Register, Routes.CodeSignIn, Routes.Forgot)

/** One button of the bottom bar (ARCHITECTURE.md §3.4): at most four, big icon + word. */
private data class Tab(val route: String, val label: Int, val icon: ImageVector)

private val officeTabs = listOf(
    Tab(Routes.Ceo, R.string.nav_home, Icons.Rounded.Home),
    Tab(Routes.OfficeWork, R.string.nav_approvals, Icons.Rounded.Checklist),
    Tab(Routes.Notifications, R.string.nav_notifications, Icons.Rounded.Notifications),
    Tab(Routes.More, R.string.nav_more, Icons.Rounded.Menu),
)

// Investor bottom bar (owner, 2026-12-09, reference image 2): two tabs, the round green
// Statement button in the middle, two tabs.
private val investorLeft = listOf(
    FinTab(Routes.Investor, R.string.nav_home, Icons.Rounded.Home),
    FinTab(Routes.MyProjects, R.string.projects_title, Icons.Rounded.Work),
)
private val investorCentre = FinTab(Routes.Statement, R.string.fin_transactions, Icons.AutoMirrored.Rounded.ReceiptLong)
private val investorRight = listOf(
    FinTab(Routes.Notifications, R.string.nav_notifications, Icons.Rounded.Notifications),
    FinTab(Routes.More, R.string.nav_more, Icons.Rounded.GridView),
)
private val investorTabRoutes = (investorLeft + investorCentre + investorRight).map { it.route }

@Composable
fun ImsApp() {
    val context = LocalContext.current
    val repo = remember { Repository(context.applicationContext) }
    val nav = rememberNavController()
    var session by remember { mutableStateOf<Session?>(null) }
    // The Approvals badge: the office's waiting count from the last home / to-do load.
    var pending by remember { mutableIntStateOf(0) }
    // The investor bell / Notifications badge: unread count from the last home or notifications load.
    var unread by remember { mutableIntStateOf(0) }
    val scope = rememberCoroutineScope()

    // One login screen for everyone; the account's role decides which side opens.
    fun open(s: Session) {
        session = s
        pending = 0
        unread = 0
        val home = if (s.user.role == AppRole.Office) Routes.Ceo else Routes.Investor
        nav.navigate(home) { popUpTo(0) { inclusive = true } }
    }

    fun signOut() {
        val s = session ?: return
        scope.launch {
            repo.signOut(s)
            session = null
            nav.navigate(Routes.Login) { popUpTo(0) { inclusive = true } }
        }
    }

    // The server no longer accepts the token (password changed elsewhere, access removed): back to sign-in.
    fun signedOut() {
        scope.launch {
            repo.clear()
            session = null
            nav.navigate(Routes.Login) { popUpTo(0) { inclusive = true } }
        }
    }

    val back: () -> Unit = { nav.popBackStack() }
    val idArgs = listOf(navArgument("company") { type = NavType.LongType }, navArgument("id") { type = NavType.LongType })

    val entry by nav.currentBackStackEntryAsState()
    val route = entry?.destination?.route
    val investor = session?.user?.role == AppRole.Investor
    val tabRoutes = when (session?.user?.role) {
        AppRole.Office -> officeTabs.map { it.route }
        AppRole.Investor -> investorTabRoutes
        null -> emptyList()
    }
    val showBar = route in tabRoutes
    val homeRoute = if (investor) Routes.Investor else Routes.Ceo

    // Investor: the dashboard, the newest statement lines and the unread count in one load;
    // a list that fails leaves its part empty instead of failing the home screen.
    suspend fun investorDashboard(s: Session): InvestorDashboard = coroutineScope {
        val recent = async { runCatching { repo.statement(s).take(5) }.getOrDefault(emptyList()) }
        val notes = async { runCatching { repo.notifications(s) }.getOrDefault(emptyList()) }
        val home = repo.investorHome(s)
        InvestorDashboard(home, recent.await(), notes.await().count { !it.read }).also { unread = it.unread }
    }

    // The screen was rebuilt (language changed, app restored by Android) on a signed-in page
    // but the in-memory session is gone: go through the splash, which restores a saved
    // sign-in from storage or shows the sign-in screen (a sample session is not saved).
    LaunchedEffect(route, session) {
        if (session == null && route != null && route !in publicRoutes) {
            nav.navigate(Routes.Splash) { popUpTo(0) { inclusive = true } }
        }
    }

    FinTheme(enabled = investor) {
    Scaffold(
        containerColor = if (investor) Fin.Background else Ims.Background,
        bottomBar = {
            if (showBar) {
                if (investor) {
                    FinBottomBar(investorLeft, investorCentre, investorRight, route, mapOf(Routes.Notifications to unread)) { nav.goTab(it, homeRoute) }
                } else {
                    BottomBar(officeTabs, route, pending) { nav.goTab(it, homeRoute) }
                }
            }
        },
    ) { inner ->
        NavHost(nav, startDestination = Routes.Splash, modifier = Modifier.padding(inner).consumeWindowInsets(inner)) {
            composable(Routes.Splash) {
                LaunchedEffect(Unit) {
                    val s = repo.restore()
                    if (s != null) open(s) else nav.navigate(Routes.Login) { popUpTo(0) { inclusive = true } }
                }
                ImsBackground { CircularProgressIndicator(color = Ims.Ink, modifier = Modifier.align(Alignment.Center)) }
            }
            composable(Routes.Login) {
                LoginScreen(
                    onLogin = repo::login,
                    onSignedIn = ::open,
                    onRegister = { nav.navigate(Routes.Register) },
                    onForgot = { nav.navigate(Routes.Forgot) },
                    onCodeSignIn = { nav.navigate(Routes.CodeSignIn) },
                    loadOptions = repo::codeOptions,
                    onSample = { asCeo ->
                        open(Session("", if (asCeo) SampleData.ceoUser else SampleData.investorUser, sample = true))
                    },
                )
            }
            composable(Routes.Register) {
                RegisterScreen(onBackToLogin = { nav.popBackStack() })
            }
            composable(Routes.CodeSignIn) {
                CodeSignInScreen(sendCode = repo::sendSignInCode, signIn = repo::signInWithCode, onSignedIn = ::open, onBack = back)
            }
            composable(Routes.Forgot) {
                ForgotPasswordScreen(
                    loadOptions = repo::codeOptions,
                    sendCode = repo::sendResetCode,
                    reset = repo::resetPassword,
                    onSignedIn = ::open,
                    onBack = back,
                )
            }
            composable(Routes.Ceo) {
                val s = session ?: return@composable
                val titles = mapOf(
                    CeoArea.Warehouse to stringResource(R.string.tile_warehouse),
                    CeoArea.Website to stringResource(R.string.tile_website),
                )
                CeoHomeScreen(s, load = { repo.ceoHome(s).also { pending = it.officePending } }, onSignedOut = ::signedOut) { area ->
                    when (area) {
                        CeoArea.Settings -> nav.goTab(Routes.More, Routes.Ceo)
                        CeoArea.Profile -> nav.navigate(Routes.Profile)
                        CeoArea.Investment, CeoArea.Dashboard -> nav.navigate(Routes.Investment)
                        CeoArea.Office -> nav.goTab(Routes.OfficeWork, Routes.Ceo)
                        else -> nav.navigate(Routes.soon(titles.getValue(area)))
                    }
                }
            }
            composable(Routes.Investment) {
                val s = session ?: return@composable
                val titles = mapOf(
                    InvestmentArea.Profit to stringResource(R.string.tile_profit_distribution),
                    InvestmentArea.Documents to stringResource(R.string.tile_documents_agreements),
                )
                InvestmentCenterScreen(s, load = { repo.investmentCenter(s) }, onSignedOut = ::signedOut, onBack = back) { area ->
                    when (area) {
                        InvestmentArea.Settings -> nav.goTab(Routes.More, Routes.Ceo)
                        InvestmentArea.Profile -> nav.navigate(Routes.Profile)
                        InvestmentArea.Investors -> nav.navigate(Routes.Investors)
                        InvestmentArea.Projects -> nav.navigate(Routes.Projects)
                        else -> nav.navigate(Routes.soon(titles.getValue(area)))
                    }
                }
            }
            composable(Routes.Investor) {
                val s = session ?: return@composable
                InvestorDashboardScreen(s, load = { investorDashboard(s) }, unread = unread, onSignedOut = ::signedOut, onOpen = { nav.openInvestor(it) })
            }
            composable(Routes.More) {
                val s = session ?: return@composable
                if (s.user.role == AppRole.Investor) {
                    InvestorMoreScreen(s, onOpen = { nav.openInvestor(it) }, onSignOut = ::signOut)
                } else {
                    MoreScreen(s, onProfile = { nav.navigate(Routes.Profile) }, onSignOut = ::signOut, onBack = null)
                }
            }
            composable(Routes.Profile) {
                val s = session ?: return@composable
                if (s.user.role == AppRole.Investor) {
                    InvestorProfileScreen(
                        s,
                        load = { repo.profile(s) },
                        changePassword = { current, new, confirm -> repo.changePassword(s, current, new, confirm) },
                        onPasswordChanged = { session = it },
                        onSignedOut = ::signedOut,
                        onBack = back,
                    )
                } else {
                    ProfileScreen(
                        s,
                        load = { repo.profile(s) },
                        changePassword = { current, new, confirm -> repo.changePassword(s, current, new, confirm) },
                        onPasswordChanged = { session = it },
                        onSignedOut = ::signedOut,
                        onBack = back,
                    )
                }
            }
            composable(Routes.OfficeWork) {
                val s = session ?: return@composable
                OfficeWorkScreen(
                    s,
                    load = { repo.ceoHome(s).also { pending = it.officePending }.todo },
                    onSignedOut = ::signedOut,
                    onBack = null,
                    onMoney = { nav.navigate(Routes.Money) },
                )
            }
            composable(Routes.Investors) {
                val s = session ?: return@composable
                InvestorsScreen(s, load = { q -> repo.investors(s, q) }, onSignedOut = ::signedOut, onBack = back) { r -> nav.navigate("investors/${r.companyId}/${r.id}") }
            }
            composable(Routes.InvestorOne, arguments = idArgs) { e ->
                val s = session ?: return@composable
                val (company, id) = e.ids()
                InvestorDetailScreen(s, load = { repo.investor(s, company, id) }, onSignedOut = ::signedOut, onBack = back)
            }
            composable(Routes.Projects) {
                val s = session ?: return@composable
                ProjectsScreen(s, load = { repo.projects(s) }, onSignedOut = ::signedOut, onBack = back) { p -> nav.navigate("projects/${p.companyId}/${p.id}") }
            }
            composable(Routes.ProjectOne, arguments = idArgs) { e ->
                val s = session ?: return@composable
                val (company, id) = e.ids()
                ProjectDetailScreen(s, load = { repo.project(s, company, id) }, onSignedOut = ::signedOut, onBack = back)
            }
            composable(Routes.Money) {
                val s = session ?: return@composable
                MoneyScreen(
                    s,
                    load = { repo.money(s) },
                    confirm = { row -> repo.confirmMoney(s, row) },
                    remove = { row, reason -> repo.removeMoney(s, row, reason) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                )
            }
            composable(Routes.Notifications) {
                val s = session ?: return@composable
                if (s.user.role == AppRole.Investor) {
                    InvestorNotificationsScreen(s, load = { repo.notifications(s).also { list -> unread = list.count { !it.read } } }, onSignedOut = ::signedOut)
                } else {
                    NotificationsScreen(s, load = { repo.notifications(s) }, onSignedOut = ::signedOut, onBack = null)
                }
            }
            composable(Routes.MyProjects) {
                val s = session ?: return@composable
                InvestorProjectsScreen(s, load = { repo.myProjects(s) }, onSignedOut = ::signedOut) { p ->
                    nav.navigate("my-projects/${p.companyId}/${p.id}/${android.net.Uri.encode(p.currency)}")
                }
            }
            composable(Routes.MyProjectOne, arguments = idArgs + navArgument("currency") { type = NavType.StringType }) { e ->
                val s = session ?: return@composable
                val (company, id) = e.ids()
                val currency = e.arguments?.getString("currency") ?: "BDT"
                InvestorProjectDetailScreen(s, currency, load = { repo.myProject(s, company, id) }, onSignedOut = ::signedOut, onBack = back)
            }
            composable(Routes.Payouts) {
                val s = session ?: return@composable
                InvestorPayoutsScreen(s, load = { repo.payouts(s) }, onSignedOut = ::signedOut, onBack = back)
            }
            composable(Routes.Statement) {
                val s = session ?: return@composable
                // A bottom-bar tab (the round centre button): no back arrow.
                InvestorStatementScreen(s, load = { repo.statement(s) }, onSignedOut = ::signedOut, onBack = null)
            }
            composable(Routes.Documents) {
                val s = session ?: return@composable
                InvestorDocumentsScreen(s, load = { repo.documents(s) }, download = { d -> repo.downloadDocument(s, d) }, onSignedOut = ::signedOut, onBack = back)
            }
            composable(Routes.Soon) { entry ->
                ComingSoonScreen(entry.arguments?.getString("title").orEmpty(), onBack = { nav.popBackStack() })
            }
        }
    }
    }
}

/** Where an investor-side button leads: bottom-bar pages as tabs, the rest on top. */
private fun NavHostController.openInvestor(dest: InvestorDest) = when (dest) {
    InvestorDest.Projects -> goTab(Routes.MyProjects, Routes.Investor)
    InvestorDest.Statement -> goTab(Routes.Statement, Routes.Investor)
    InvestorDest.Notifications -> goTab(Routes.Notifications, Routes.Investor)
    InvestorDest.More -> goTab(Routes.More, Routes.Investor)
    InvestorDest.Payouts -> navigate(Routes.Payouts)
    InvestorDest.Documents -> navigate(Routes.Documents)
    InvestorDest.Profile -> navigate(Routes.Profile)
}

/** Switches to a tab: one copy of each tab, Home at the bottom of the stack, so Back from a tab goes Home. */
private fun NavHostController.goTab(route: String, home: String) {
    if (currentDestination?.route == route) return
    navigate(route) {
        popUpTo(home) { inclusive = route == home }
        launchSingleTop = true
    }
}

@Composable
private fun BottomBar(tabs: List<Tab>, current: String?, pending: Int, onSelect: (String) -> Unit) {
    NavigationBar(containerColor = Ims.Surface, tonalElevation = 0.dp) {
        tabs.forEach { tab ->
            val label = stringResource(tab.label)
            NavigationBarItem(
                selected = current == tab.route,
                onClick = { onSelect(tab.route) },
                icon = {
                    if (tab.route == Routes.OfficeWork && pending > 0) {
                        BadgedBox(badge = { Badge(containerColor = Ims.Ink, contentColor = Ims.Lime) { Text(if (pending > 99) "99+" else pending.toString()) } }) {
                            Icon(tab.icon, contentDescription = label)
                        }
                    } else {
                        Icon(tab.icon, contentDescription = label)
                    }
                },
                label = { Text(label, style = MaterialTheme.typography.labelMedium, maxLines = 1) },
                colors = NavigationBarItemDefaults.colors(
                    selectedIconColor = Ims.Ink,
                    selectedTextColor = Ims.Ink,
                    indicatorColor = Ims.Lime,
                    unselectedIconColor = Ims.TextMuted,
                    unselectedTextColor = Ims.TextMuted,
                ),
            )
        }
    }
}

private fun NavBackStackEntry.ids(): Pair<Long, Long> =
    (arguments?.getLong("company") ?: 0L) to (arguments?.getLong("id") ?: 0L)
