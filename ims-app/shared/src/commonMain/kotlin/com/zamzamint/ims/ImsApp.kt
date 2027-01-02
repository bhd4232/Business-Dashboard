package com.zamzamint.ims

import com.zamzamint.ims.platform.*

import androidx.compose.animation.fadeOut
import androidx.compose.animation.fadeIn
import androidx.compose.animation.slideOutHorizontally
import androidx.compose.animation.slideInHorizontally
import androidx.compose.animation.ExitTransition
import androidx.compose.animation.EnterTransition
import androidx.compose.animation.AnimatedContentTransitionScope
import androidx.compose.foundation.layout.consumeWindowInsets
import androidx.compose.foundation.layout.padding
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.rounded.Work
import androidx.compose.material.icons.outlined.Description
import androidx.compose.material.icons.outlined.GridView
import androidx.compose.material.icons.outlined.Home
import androidx.compose.material.icons.outlined.Notifications
import androidx.compose.material.icons.outlined.TaskAlt
import androidx.compose.material.icons.outlined.ShoppingCart
import androidx.compose.material.icons.outlined.LocalShipping
import androidx.compose.material.icons.outlined.Inventory2
import androidx.compose.material.icons.outlined.Warehouse
import androidx.compose.material.icons.automirrored.outlined.Assignment
import androidx.compose.material.icons.outlined.BarChart
import androidx.compose.material.icons.outlined.Mail
import androidx.compose.material.icons.outlined.Storefront
import androidx.compose.material.icons.outlined.Language
import com.zamzamint.ims.ui.home.canSeeOrders
import com.zamzamint.ims.ui.home.canSeeSalesReport
import com.zamzamint.ims.ui.components.ImsAlertDialog as AlertDialog
import androidx.compose.material3.CircularProgressIndicator
import com.zamzamint.ims.ui.components.ImsTextButton as TextButton
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.SideEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.vector.ImageVector
import com.zamzamint.ims.platform.stringResource
import androidx.compose.ui.unit.dp
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.Box
import androidx.navigation.NavBackStackEntry
import androidx.navigation.NavHostController
import androidx.navigation.NavType
import androidx.navigation.compose.NavHost
import com.zamzamint.ims.ui.composable
import androidx.navigation.compose.currentBackStackEntryAsState
import androidx.navigation.compose.rememberNavController
import androidx.navigation.navArgument
import com.zamzamint.ims.data.AppCache
import com.zamzamint.ims.data.OrderFilter
import com.zamzamint.ims.data.AppLanguage
import com.zamzamint.ims.data.AppRole
import com.zamzamint.ims.data.AppUser
import com.zamzamint.ims.data.NotificationRow
import com.zamzamint.ims.data.OfficeMode
import com.zamzamint.ims.data.Repository
import com.zamzamint.ims.data.SampleData
import com.zamzamint.ims.data.SampleSide
import com.zamzamint.ims.data.Session
import com.zamzamint.ims.ui.auth.CodeSignInScreen
import com.zamzamint.ims.ui.auth.ForgotPasswordScreen
import com.zamzamint.ims.ui.auth.LoginScreen
import com.zamzamint.ims.ui.components.GlassBarHeight
import com.zamzamint.ims.ui.components.GlassBottomBar
import com.zamzamint.ims.ui.components.LocalCeoLook
import com.zamzamint.ims.ui.components.LocalStaffLook
import com.zamzamint.ims.ui.components.CeoLine
import com.zamzamint.ims.ui.components.CeoNavBar
import com.zamzamint.ims.ui.components.GlassTab
import com.zamzamint.ims.ui.components.ImsBackground
import com.zamzamint.ims.ui.components.LocalBarSpace
import com.zamzamint.ims.ui.home.CeoArea
import com.zamzamint.ims.ui.home.CeoHomeScreen
import com.zamzamint.ims.ui.home.ComingSoonScreen
import com.zamzamint.ims.ui.home.InvestmentArea
import com.zamzamint.ims.ui.home.InvestmentCenterScreen
import com.zamzamint.ims.ui.home.LocalCacheScope
import com.zamzamint.ims.ui.home.StaffArea
import com.zamzamint.ims.ui.home.StaffHomeScreen
import com.zamzamint.ims.ui.pages.AccountPageScreen
import com.zamzamint.ims.ui.pages.AccountsActions
import com.zamzamint.ims.ui.pages.CostScanActions
import com.zamzamint.ims.ui.pages.MoneyInActions
import com.zamzamint.ims.ui.pages.AccountsCenterScreen

import com.zamzamint.ims.ui.pages.CeoQuotationFormScreen
import com.zamzamint.ims.ui.pages.CeoQuotationScreen
import com.zamzamint.ims.ui.pages.CeoQuotationsScreen
import com.zamzamint.ims.ui.pages.DocumentScannerScreen
import com.zamzamint.ims.ui.pages.DocumentsScreen
import com.zamzamint.ims.ui.pages.PlaceInvestorScreen
import com.zamzamint.ims.ui.pages.WebCommentsScreen
import com.zamzamint.ims.ui.pages.WebContentEditScreen
import com.zamzamint.ims.ui.pages.WebContentListScreen
import com.zamzamint.ims.ui.pages.WebProductScreen
import com.zamzamint.ims.ui.pages.WebContentTypesScreen
import com.zamzamint.ims.ui.pages.WebFormsScreen
import com.zamzamint.ims.ui.pages.WebLeadScreen
import com.zamzamint.ims.ui.pages.WebLeadsScreen
import com.zamzamint.ims.ui.pages.WebSettingsScreen
import com.zamzamint.ims.ui.pages.WebSheetScreen
import com.zamzamint.ims.ui.pages.WebSheetsScreen
import com.zamzamint.ims.ui.pages.WebStockScreen
import com.zamzamint.ims.ui.pages.WebTool
import com.zamzamint.ims.ui.pages.WebMoreToolsScreen
import com.zamzamint.ims.ui.pages.WarehouseCenterScreen
import com.zamzamint.ims.ui.pages.WarehouseSellingScreen
import com.zamzamint.ims.ui.pages.SellingActions
import com.zamzamint.ims.ui.pages.WarehouseSellingDuesScreen
import com.zamzamint.ims.ui.pages.WarehouseSellingProductScreen
import com.zamzamint.ims.ui.pages.WarehouseSellingProductsScreen
import com.zamzamint.ims.ui.pages.WarehousePurchasingScreen
import com.zamzamint.ims.ui.pages.WarehouseCreatePurchaseScreen
import com.zamzamint.ims.ui.pages.WarehouseImportDetailScreen
import com.zamzamint.ims.ui.pages.WarehouseImportsScreen
import com.zamzamint.ims.ui.pages.WarehouseLandedCostScreen
import com.zamzamint.ims.ui.pages.WarehouseLcDetailScreen
import com.zamzamint.ims.ui.pages.WarehouseLcListScreen
import com.zamzamint.ims.ui.pages.WarehouseShipmentsScreen
import com.zamzamint.ims.ui.pages.WarehouseSuppliersScreen
import com.zamzamint.ims.ui.staff.StaffLookProvider
import com.zamzamint.ims.ui.staff.QuickSaleScreen
import com.zamzamint.ims.ui.staff.StaffApprovalsScreen
import com.zamzamint.ims.ui.staff.StaffMoreScreen
import com.zamzamint.ims.ui.staff.StaffNotificationsScreen
import com.zamzamint.ims.ui.staff.StaffProfileScreen
import com.zamzamint.ims.ui.staff.StaffInventoryScreen
import com.zamzamint.ims.ui.staff.StaffPurchasesScreen
import com.zamzamint.ims.ui.staff.StaffSuppliersScreen
import com.zamzamint.ims.ui.staff.StaffProductsScreen
import com.zamzamint.ims.ui.staff.StaffCourierScreen
import com.zamzamint.ims.ui.staff.StaffEmailSmsScreen
import com.zamzamint.ims.ui.staff.StaffResellersScreen
import com.zamzamint.ims.ui.staff.StaffOrdersScreen
import com.zamzamint.ims.ui.staff.StaffPillNav
import com.zamzamint.ims.ui.manager.ManagerChallanScreen
import com.zamzamint.ims.ui.manager.ManagerCompany
import com.zamzamint.ims.ui.manager.ManagerDest
import com.zamzamint.ims.ui.manager.ManagerDuesScreen
import com.zamzamint.ims.ui.manager.ManagerIcons
import com.zamzamint.ims.ui.manager.ManagerIntent
import com.zamzamint.ims.ui.manager.ManagerNewChallanScreen
import com.zamzamint.ims.ui.manager.ManagerPages
import com.zamzamint.ims.ui.manager.ManagerSalesScreen
import com.zamzamint.ims.ui.manager.ManagerStockScreen
import com.zamzamint.ims.ui.manager.ManagerHomeScreen
import com.zamzamint.ims.ui.manager.ManagerMenuScreen
import com.zamzamint.ims.ui.manager.ManagerSoonScreen
import com.zamzamint.ims.ui.manager.ManagerGoodsInScreen
import com.zamzamint.ims.ui.manager.ManagerImportScreen
import com.zamzamint.ims.ui.manager.ManagerImportsScreen
import com.zamzamint.ims.ui.manager.ManagerLandedCostScreen
import com.zamzamint.ims.ui.manager.ManagerLcFilesScreen
import com.zamzamint.ims.ui.manager.ManagerLcFormScreen
import com.zamzamint.ims.ui.manager.ManagerLcScreen
import com.zamzamint.ims.ui.manager.ManagerSerialsScreen
import com.zamzamint.ims.ui.manager.ManagerAccountsScreen
import com.zamzamint.ims.ui.manager.ManagerBalanceSheetScreen
import com.zamzamint.ims.ui.manager.ManagerBusinessProfileScreen
import com.zamzamint.ims.ui.manager.ManagerOldDataScreen
import com.zamzamint.ims.ui.manager.ManagerCashBookScreen
import com.zamzamint.ims.ui.manager.ManagerReportScreen
import com.zamzamint.ims.ui.manager.ManagerReportsScreen
import com.zamzamint.ims.ui.staff.StaffReportsScreen
import com.zamzamint.ims.ui.pages.WebsiteScreen
import com.zamzamint.ims.ui.pages.InvestorsHubScreen
import com.zamzamint.ims.ui.pages.AddInvestorScreen
import com.zamzamint.ims.ui.pages.AddProjectScreen
import com.zamzamint.ims.ui.pages.EditNomineesScreen
import com.zamzamint.ims.ui.pages.InvestorFullScreen
import com.zamzamint.ims.ui.pages.ProjectFullScreen
import com.zamzamint.ims.ui.pages.ProfitHubScreen
import com.zamzamint.ims.ui.pages.GroupsScreen
import com.zamzamint.ims.ui.pages.GroupDetailScreen
import com.zamzamint.ims.ui.pages.DraftsScreen
import com.zamzamint.ims.ui.pages.KycDetailScreen
import com.zamzamint.ims.ui.pages.KycListScreen
import com.zamzamint.ims.ui.pages.ProposalsScreen
import com.zamzamint.ims.ui.pages.SettlementsScreen
import com.zamzamint.ims.ui.pages.FinishedProjectsScreen
import com.zamzamint.ims.ui.pages.ProfitReportScreen
import com.zamzamint.ims.ui.pages.SettlementDetailScreen
import com.zamzamint.ims.ui.pages.SettleConfirmScreen
import com.zamzamint.ims.ui.pages.AccountFormScreen
import com.zamzamint.ims.ui.pages.ConfirmMode
import com.zamzamint.ims.ui.pages.CapitalReturnsScreen
import com.zamzamint.ims.ui.pages.BatchesScreen
import com.zamzamint.ims.ui.pages.CompaniesScreen
import com.zamzamint.ims.ui.pages.CourierScreen
import com.zamzamint.ims.ui.pages.CreateOrderScreen
import com.zamzamint.ims.ui.pages.CreateProductScreen
import com.zamzamint.ims.ui.pages.CustomerDetailScreen
import com.zamzamint.ims.ui.pages.CustomersScreen
import com.zamzamint.ims.ui.pages.EmailSmsScreen
import com.zamzamint.ims.ui.pages.EmailThreadScreen
import com.zamzamint.ims.ui.pages.EmailInboxScreen
import com.zamzamint.ims.ui.pages.EmailConversationScreen
import com.zamzamint.ims.ui.pages.FeedScreen
import com.zamzamint.ims.ui.pages.FeedPostScreen
import com.zamzamint.ims.ui.pages.InventoryScreen
import com.zamzamint.ims.ui.pages.InvitesScreen
import com.zamzamint.ims.ui.pages.OrderDetailScreen
import com.zamzamint.ims.ui.pages.OrdersScreen
import com.zamzamint.ims.ui.pages.ProductDetailScreen
import com.zamzamint.ims.ui.pages.ProductsScreen
import com.zamzamint.ims.ui.pages.PurchaseDetailScreen
import com.zamzamint.ims.ui.pages.PurchasesScreen
import com.zamzamint.ims.ui.pages.ReportsScreen
import com.zamzamint.ims.ui.pages.ResellersScreen
import com.zamzamint.ims.ui.pages.SuppliersScreen
import com.zamzamint.ims.ui.pages.UpdatesScreen
import com.zamzamint.ims.ui.pages.BatchDetailScreen
import com.zamzamint.ims.ui.pages.RequestsScreen
import com.zamzamint.ims.ui.pages.SupportListScreen
import com.zamzamint.ims.ui.pages.SupportThreadScreen
import com.zamzamint.ims.ui.pages.InvestorDetailScreen
import com.zamzamint.ims.ui.pages.MyBusinessesScreen
import com.zamzamint.ims.ui.pages.MyFeedScreen
import com.zamzamint.ims.ui.pages.MySupportScreen
import com.zamzamint.ims.ui.pages.NewQuestionScreen
import com.zamzamint.ims.ui.pages.MyAccountScreen
import com.zamzamint.ims.ui.pages.MyAgreementsScreen
import com.zamzamint.ims.ui.pages.MyKycScreen
import com.zamzamint.ims.ui.pages.AddPaymentAccountScreen
import com.zamzamint.ims.ui.pages.MyRequestsScreen
import com.zamzamint.ims.ui.pages.NewRequestScreen
import com.zamzamint.ims.ui.pages.InvestorsScreen
import com.zamzamint.ims.ui.pages.MoneyScreen
import com.zamzamint.ims.ui.pages.MoreScreen
import com.zamzamint.ims.ui.pages.NotificationsScreen
import com.zamzamint.ims.ui.pages.BusinessHealthScreen
import com.zamzamint.ims.ui.pages.OfficeWorkScreen
import com.zamzamint.ims.ui.pages.ProfileScreen
import com.zamzamint.ims.ui.pages.ProjectDetailScreen
import com.zamzamint.ims.ui.pages.ProjectsScreen
import com.zamzamint.ims.ui.theme.Ims
import com.zamzamint.ims.ui.theme.ImsTheme
import com.zamzamint.ims.ui.theme.Motion
import androidx.compose.material.icons.automirrored.rounded.ReceiptLong
import androidx.compose.material.icons.rounded.GridView
import com.zamzamint.ims.ui.investor.FinBottomBar
import com.zamzamint.ims.ui.investor.FinTab
import com.zamzamint.ims.ui.investor.FinIcons
import com.zamzamint.ims.ui.investor.InvestorDashboard
import com.zamzamint.ims.ui.investor.InvestorAnalytics
import com.zamzamint.ims.ui.investor.InvestorAnalyticsScreen
import com.zamzamint.ims.ui.investor.InvestorDashboardScreen
import com.zamzamint.ims.ui.investor.InvestorDest
import com.zamzamint.ims.ui.investor.InvestorDocumentsScreen
import com.zamzamint.ims.ui.investor.InvestorMoreScreen
import com.zamzamint.ims.ui.investor.InvestorNotificationsScreen
import com.zamzamint.ims.ui.investor.InvestorPayoutsScreen
import com.zamzamint.ims.ui.investor.InvestorProfileScreen
import com.zamzamint.ims.ui.investor.InvestorProjectDetailScreen
import com.zamzamint.ims.ui.investor.InvestorProjectsScreen
import com.zamzamint.ims.ui.investor.InvestorSafety
import com.zamzamint.ims.ui.investor.InvestorStatementScreen
import com.zamzamint.ims.ui.investor.LocalFinLook
import com.zamzamint.ims.ui.theme.Fin
import com.zamzamint.ims.ui.theme.FinTheme
import kotlinx.coroutines.async
import kotlinx.coroutines.coroutineScope
import com.zamzamint.ims.ui.pages.DocumentsScreen
import com.zamzamint.ims.ui.pages.PlaceInvestorScreen
import kotlinx.coroutines.launch
import androidx.savedstate.read
import com.zamzamint.ims.Res as R
import com.zamzamint.ims.ui.staff.StaffQuotationFormScreen
import com.zamzamint.ims.ui.staff.StaffQuotationScreen
import com.zamzamint.ims.ui.staff.StaffQuotationsScreen

private object Routes {
    const val Splash = "splash"
    const val Login = "login"
    const val CodeSignIn = "sign-in-code"
    const val Forgot = "forgot-password"
    const val Ceo = "ceo"
    const val Staff = "staff"
    // Document Scanner (owner 2026-12-13): CEO home "More work" and the Staff home.
    const val Scanner = "scanner"
    // CEO Quotations (owner 2026-12-26): the card under the CEO home's four tiles.
    const val CeoQuotations = "ceo/quotations"
    const val CeoQuotationOne = "ceo/quotations/{company}/{id}"
    const val CeoQuotationNew = "ceo/quotation-new/{company}"
    // Quotations (Noor Solar, owner 2026-12-26, NOOR-SOLAR-PORTAL-PLAN.md): a page of the Staff portal.
    const val Quotations = "quotations"
    const val QuotationNew = "quotations/new"
    const val Quotation = "quotations/{company}/{id}"
    const val QuotationEdit = "quotations/{company}/{id}/edit"
    // Manager portal (owner 2026-12-11, MANAGER-PORTAL-PLAN.md): the web Trade Portal for a Trade-only role.
    const val Manager = "manager"
    const val ManagerMenu = "manager/menu"
    const val ManagerSoon = "manager/soon/{dest}"
    const val ManagerSales = "manager/sales"
    const val ManagerStock = "manager/stock"
    const val ManagerDues = "manager/dues"
    const val ManagerNewChallan = "manager/challan/new"
    const val ManagerChallan = "manager/challan/{company}/{id}"
    // Manager portal M3: Imports (+ Goods in), LC files (+ Landed cost), Serial numbers.
    const val ManagerImports = "manager/imports"
    const val ManagerGoodsIn = "manager/imports/new"
    const val ManagerImport = "manager/import/{company}/{id}"
    const val ManagerLcFiles = "manager/lc"
    const val ManagerLcNew = "manager/lc/new?purchase={purchase}"
    const val ManagerLc = "manager/lc/{company}/{id}"
    const val ManagerLcEdit = "manager/lc/{company}/{id}/edit"
    const val ManagerLanded = "manager/lc/{company}/{id}/landed"
    const val ManagerSerials = "manager/serials"
    // Manager portal M4: Cash and bank accounts, Cash book, Balance sheet, Reports.
    const val ManagerAccounts = "manager/accounts"
    const val ManagerCashBook = "manager/cash-book"
    const val ManagerBalanceSheet = "manager/balance-sheet"
    const val ManagerReports = "manager/reports"
    const val ManagerReport = "manager/report/{key}"
    // Manager portal M5: Setup — Bring in old data, Business profile.
    const val ManagerOldData = "manager/old-data"
    const val ManagerBusinessProfile = "manager/business-profile"
    const val Investor = "investor"
    const val InvestorAnalytics = "investor-analytics"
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
    const val Kyc = "kyc"
    const val KycOne = "kyc/{company}/{id}"
    const val Requests = "requests"
    const val Drafts = "drafts"
    const val Proposals = "proposals"
    const val Support = "support"
    const val SupportOne = "support/{company}/{id}"
    const val Settlements = "settlements"
    const val SettlementOne = "settlements/{company}/{id}"
    // Settling a finished project from the phone (owner 2026-12-11).
    const val Settle = "settle"
    const val SettleReport = "settle/{company}/{id}"
    const val SettleConfirm = "settle/{company}/{id}/confirm"
    const val SettleAccount = "settle/{company}/{id}/account"
    const val SettleDraftConfirm = "settlements/{company}/{id}/confirm/{project}"
    const val Capital = "capital-returns"
    const val Batches = "payout-batches"
    const val BatchOne = "payout-batches/{company}/{id}"
    const val Updates = "project-updates"
    const val Feed = "feed"
    /** One post of the Feed with its comments (owner 2026-12-17). */
    const val FeedPost = "feed/{company}/{id}"
    const val Invites = "invites"
    const val AllCompanies = "all-companies"
    const val Health = "business-health"
    const val Orders = "orders"
    const val OrderCreate = "orders/new"
    const val OrderOne = "orders/{company}/{id}"
    const val QuickSale = "quick/sale"
    const val Customers = "customers"
    const val CustomerOne = "customers/{company}/{id}"
    const val Inventory = "inventory"
    const val Purchases = "purchases"
    const val PurchaseOne = "purchases/{company}/{id}"
    const val Suppliers = "suppliers"
    const val Products = "products"
    const val ProductCreate = "products/new"
    const val ProductOne = "products/{company}/{id}"
    const val Reports = "reports"
    const val Website = "website"
    // Website-admin move step 4: the website staff's work and the website content.
    const val WebLeads = "web/leads"
    const val WebMoreTools = "web/more-tools"
    const val WebLeadOne = "web/leads/{company}/{id}"
    const val WebForms = "web/forms"
    const val WebStock = "web/stock"
    const val WebComments = "web/comments"
    const val WebContent = "web/content"
    const val WebProduct = "web/products/{company}/{id}"
    const val WebContentList = "web/content/{type}"
    const val WebContentOne = "web/content/{type}/{company}/{id}"
    const val WebSettings = "web/settings"
    const val WebSheets = "web/sheets"
    const val WebSheetOne = "web/sheets/{company}/{id}"
    const val AddInvestor = "investors/add"
    const val InvestorNominees = "investors/{company}/{id}/nominees"
    const val InvestorPlace = "investors/{company}/{id}/place"
    const val AddProject = "projects/add"
    const val ProfitHub = "profit-distribution"
    const val Groups = "groups"
    const val GroupOne = "groups/{company}/{id}"
    const val OfficeDocuments = "office-documents"
    const val Courier = "courier"
    const val EmailSms = "email-sms"
    const val Inbox = "inbox"
    const val InboxOne = "inbox/{company}/{id}"
    const val EmailThreadOne = "email-sms/{company}/{id}"
    const val Resellers = "resellers"
    const val MyProjects = "my-projects"
    const val MyProjectOne = "my-projects/{company}/{id}/{currency}"
    const val Payouts = "payouts"
    const val Statement = "statement"
    const val MyBusinesses = "my-businesses"
    const val MyRequests = "my-requests"
    const val NewRequest = "my-requests/new"
    const val MySupport = "my-support"
    const val MySupportNew = "my-support/new"
    const val MySupportThread = "my-support/{company}/{id}"
    fun mySupportThread(company: Long, id: Long) = "my-support/$company/$id"
    const val MyAccount = "my-account"
    const val MyKyc = "my-kyc"
    const val MyAgreements = "my-agreements"
    const val AddPayment = "my-account/payment/new"
    const val MyFeed = "my-feed"
    const val Documents = "documents"
    // CEO Accounts Center (owner 2026-12-26)
    const val Accounts = "accounts-center"
    const val AccountsOne = "accounts-center/{company}/{id}"
    // Accounts → Import money (phase 2, 2026-12-27)
    const val AccountsImports = "accounts-imports"
    // Accounts → waiting vouchers (phase 3, 2026-12-27)
    const val AccountsVouchers = "accounts-vouchers/{company}"
    const val AccountsImport = "accounts-imports/{company}/{id}"
    // Accounts → Purchase summary (owner 2027-01-02)
    const val PurchaseSummary = "purchase-summary?company={company}"
    // Warehouse (W1–W6)
    const val Warehouse = "warehouse"
    const val WarehousePurchasing = "warehouse/purchasing?company={company}"
    const val WarehouseImports = "warehouse/imports?company={company}"
    const val WarehouseImportNew = "warehouse/imports/new?company={company}"
    const val WarehouseImportOne = "warehouse/imports/{company}/{id}"
    const val WarehouseLcFiles = "warehouse/lc-files?company={company}"
    const val WarehouseLcOne = "warehouse/lc-files/{company}/{id}"
    const val WarehouseLandedCost = "warehouse/lc-files/{company}/{id}/landed-cost"
    const val WarehouseShipments = "warehouse/shipments?company={company}"
    const val WarehouseSuppliers = "warehouse/suppliers?company={company}"
    const val WarehouseSupplier = "warehouse/supplier/{company}/{id}"
    const val WarehouseStock = "warehouse/stock?company={company}"
    fun warehouseStock(companyId: Long? = null) = "warehouse/stock?company=${companyId ?: 0L}"
    fun warehousePurchasing(companyId: Long? = null) = "warehouse/purchasing?company=${companyId ?: 0L}"
    // Warehouse → Selling (W7, owner 2026-12-24): one company's sales, and the orders and customers behind them.
    const val WarehouseSelling = "warehouse/selling?company={company}"
    const val WarehouseSellingOrders = "warehouse/selling/orders?company={company}&status={status}&source={source}&site={site}&period={period}&counted={counted}"
    const val WarehouseSellingCustomers = "warehouse/selling/customers?company={company}"
    fun warehouseSelling(companyId: Long? = null) = "warehouse/selling?company=${companyId ?: 0L}"
    fun warehouseSellingOrders(f: com.zamzamint.ims.data.OrderFilter, status: String) =
        "warehouse/selling/orders?company=${f.companyId ?: 0L}&status=${uriEncode(status)}" +
            (f.source?.let { "&source=" + uriEncode(it) } ?: "") +
            (f.site?.let { "&site=$it" } ?: "") +
            (f.period?.let { "&period=" + uriEncode(it) } ?: "") +
            "&counted=${f.counted}"
    fun warehouseSellingCustomers(companyId: Long) = "warehouse/selling/customers?company=$companyId"
    const val WarehouseSellingProducts = "warehouse/selling/products?company={company}&period={period}"
    const val WarehouseSellingProduct = "warehouse/selling/product?company={company}&id={id}&period={period}"
    const val WarehouseSellingDues = "warehouse/selling/dues?company={company}"
    fun warehouseSellingProducts(companyId: Long, period: String) = "warehouse/selling/products?company=$companyId&period=${uriEncode(period)}"
    fun warehouseSellingProduct(companyId: Long, productId: Long, period: String) = "warehouse/selling/product?company=$companyId&id=$productId&period=${uriEncode(period)}"
    fun warehouseSellingDues(companyId: Long) = "warehouse/selling/dues?company=$companyId"
    fun warehouseImports(companyId: Long? = null) = "warehouse/imports?company=${companyId ?: 0L}"
    fun warehouseImportNew(companyId: Long? = null) = "warehouse/imports/new?company=${companyId ?: 0L}"
    fun warehouseLcFiles(companyId: Long? = null) = "warehouse/lc-files?company=${companyId ?: 0L}"
    fun warehouseShipments(companyId: Long? = null) = "warehouse/shipments?company=${companyId ?: 0L}"
    fun warehouseSuppliers(companyId: Long? = null) = "warehouse/suppliers?company=${companyId ?: 0L}"
    fun purchaseSummary(companyId: Long? = null) = "purchase-summary?company=${companyId ?: 0L}"
    fun soon(title: String) = "soon/" + uriEncode(title)
}

/**
 * The page a tapped push asks for (its "route" data). An app that was closed gets it in the
 * launch intent (Android puts a push's data there); an open app gets it from ImsPushService.
 */
object PushRoute {
    const val EXTRA = "route"
    var pending by mutableStateOf<String?>(null)
}

/** A whole-number argument of a page (0 when the page was opened without it, as Android's Bundle gives). */
internal fun androidx.navigation.NavBackStackEntry.argLong(key: String): Long? =
    arguments?.read { if (contains(key)) getLong(key) else 0L }

/** A text argument of a page, or null. */
private fun androidx.navigation.NavBackStackEntry.argString(key: String): String? =
    arguments?.read { if (contains(key) && !isNull(key)) getString(key) else null }

/** Pages that need no signed-in person. */
private val publicRoutes = setOf(Routes.Splash, Routes.Login, Routes.CodeSignIn, Routes.Forgot)

/** One button of the bottom bar (ARCHITECTURE.md §3.4): at most four, big icon + word. */
private data class Tab(val route: String, val label: org.jetbrains.compose.resources.StringResource, val icon: ImageVector)

/** The signed-in session for this app process only (never written to disk): survives the activity being rebuilt. */
private object LiveSession {
    var session: Session? = null
    var repo: Repository? = null
    var officeMode: OfficeMode = OfficeMode.Owner
}

// Executive Command Center: the CEO line icons for its round-button bar (CeoNavBar, owner 2026-12-14).
private val ownerTabs = listOf(
    Tab(Routes.Ceo, R.string.nav_home, CeoLine.NavHome),
    Tab(Routes.OfficeWork, R.string.nav_approvals, CeoLine.NavApprovals),
    Tab(Routes.Notifications, R.string.nav_notifications, CeoLine.NavNotifications),
    Tab(Routes.More, R.string.nav_more, CeoLine.NavMore),
)

// Staff side: line icons for the pill navbar (owner 2026-12-08, staff-design/STAFF-DESIGN-PLAN.md).
private val staffImsTabs = listOf(
    Tab(Routes.Staff, R.string.nav_home, Icons.Outlined.Home),
    Tab(Routes.OfficeWork, R.string.nav_approvals, Icons.Outlined.TaskAlt),
    Tab(Routes.Notifications, R.string.nav_notifications, Icons.Outlined.Notifications),
    Tab(Routes.More, R.string.nav_more, Icons.Outlined.GridView),
)

// Manager portal bar (plan §3): Home · Sales · Stock · Dues · Menu, as the web's phone tab bar
// (TradeNavigation::layout()). Only pages built in this app show (ManagerPages.built), each only
// with its trade.* permission (the web page's canAccess()).
private fun managerTabs(user: AppUser): List<Tab> = listOfNotNull(
    Tab(Routes.Manager, R.string.nav_home, Icons.Outlined.Home),
    Tab(Routes.ManagerSales, R.string.mgr_nav_sales, ManagerIcons.Sales).takeIf { ManagerPages.canOpen(user, ManagerDest.Sales) },
    Tab(Routes.ManagerStock, R.string.mgr_nav_stock, ManagerIcons.Stock).takeIf { ManagerPages.canOpen(user, ManagerDest.Stock) },
    Tab(Routes.ManagerDues, R.string.mgr_nav_dues, ManagerIcons.Dues).takeIf { ManagerPages.canOpen(user, ManagerDest.Dues) },
    Tab(Routes.ManagerMenu, R.string.mgr_nav_menu, Icons.Outlined.GridView),
)

private val staffErpTabs = listOf(
    Tab(Routes.Staff, R.string.nav_home, Icons.Outlined.Home),
    Tab(Routes.Notifications, R.string.nav_notifications, Icons.Outlined.Notifications),
    Tab(Routes.More, R.string.nav_more, Icons.Outlined.GridView),
)

// Investor bottom bar (owner, 2026-12-10, investor-glass-reference.png): five equal tabs, the
// active one filled black (FinBottomBar). Feed came into the bar (owner 2026-12-15) in the middle;
// Activity (the full statement) moved to Home's menu and the transactions sheet, with a back button.
private val investorBar = listOf(
    FinTab(Routes.Investor, R.string.nav_home, FinIcons.Home, FinIcons.HomeFill),
    FinTab(Routes.InvestorAnalytics, R.string.inv_analytics, FinIcons.Chart, FinIcons.ChartFill),
    FinTab(Routes.MyFeed, R.string.feed_title, FinIcons.Feed, FinIcons.FeedFill),
    FinTab(Routes.MyProjects, R.string.projects_title, FinIcons.Cards, FinIcons.CardsFill),
    // "More", not "Settings": Documents, KYC, Agreements and Support live there (INV-008).
    FinTab(Routes.More, R.string.nav_more, FinIcons.Setting, FinIcons.SettingFill),
)
private val investorTabs = investorBar.map { Tab(it.route, it.label, it.icon) }

@Composable
fun ImsApp() {
    // One Repository for the whole process, like the session (CEO-034): a language change rebuilds
    // the activity, and a new Repository had no token while the kept session still said "signed in",
    // so the next page got a 401 and signed the person out (wiping the saved sign-in).
    val repo = remember { LiveSession.repo ?: Repository().also { LiveSession.repo = it } }
    val nav = rememberNavController()
    // Web only: the browser's back button / back swipe goes back a page, as Android's back does.
    com.zamzamint.ims.platform.BindBrowserBack(nav)
    // Kept in memory across a rebuild of the screen (language change), so a sample or signed-in
    // person stays on the page they were on instead of going back to sign-in (CEO-011).
    var session by remember { mutableStateOf(LiveSession.session) }
    // The person's own picture for the header avatar (C10); null = none, shows the initial.
    var myPhoto by remember { mutableStateOf<androidx.compose.ui.graphics.ImageBitmap?>(null) }
    LaunchedEffect(session?.user?.id) {
        val s = session
        myPhoto = if (s == null || s.sample) null else runCatching { repo.profilePhoto(s) }.getOrNull()
    }
    var officeMode by remember { mutableStateOf(LiveSession.officeMode) }
    // The website picked on the Website page (owner 2026-12-13): every website tool opened from there
    // shows only that website's company. 0 = every company (no picker, e.g. staff without the overview).
    var webCompany by androidx.compose.runtime.saveable.rememberSaveable { mutableStateOf(0L) }
    SideEffect {
        LiveSession.session = session
        LiveSession.officeMode = officeMode
    }
    // The Approvals badge: the office's waiting count from the last home / to-do load.
    var pending by remember { mutableIntStateOf(0) }
    // The investor bell / Notifications badge: unread count from the last home or notifications load.
    var unread by remember { mutableIntStateOf(0) }
    val scope = rememberCoroutineScope()

    // One login screen for everyone; Super Admin lands on 3D Command Center, other staff on Staff ERP, investors on Portal.
    fun open(s: Session) {
        if (session?.user?.id != s.user.id || session?.user?.role != s.user.role || session?.sample != s.sample) {
            AppCache.clear()
        }
        session = s
        pending = 0
        unread = 0
        // The Manager pages open on the new person's default Trade company.
        ManagerCompany.selected = null
        officeMode = if (s.user.isOwner) OfficeMode.Owner else OfficeMode.Staff
        val home = when {
            s.user.role == AppRole.Investor -> Routes.Investor
            // A Trade-only role: the Manager portal (never the executive / staff switch).
            s.user.isManager -> Routes.Manager
            officeMode == OfficeMode.Owner -> Routes.Ceo
            else -> Routes.Staff
        }
        nav.navigate(home) { popUpTo(0) { inclusive = true } }
        if (!s.sample) scope.launch { repo.registerPush() }
    }

    fun switchOfficeMode() {
        val s = session ?: return
        if (!s.user.canOpenExecutive) return
        officeMode = if (officeMode == OfficeMode.Owner) OfficeMode.Staff else OfficeMode.Owner
        val home = if (officeMode == OfficeMode.Owner) Routes.Ceo else Routes.Staff
        nav.navigate(home) { popUpTo(0) { inclusive = true } }
    }

    // Where a Manager-portal button leads: bar pages as tabs, the rest on top; a page of a
    // later phase opens the "being built" page (ManagerPages.built says what exists).
    fun openManager(dest: ManagerDest) {
        when (dest) {
            ManagerDest.Home -> nav.goTab(Routes.Manager, Routes.Manager)
            ManagerDest.Menu -> nav.goTab(Routes.ManagerMenu, Routes.Manager)
            ManagerDest.Profile -> nav.navigate(Routes.Profile)
            ManagerDest.Sales -> nav.goTab(Routes.ManagerSales, Routes.Manager)
            ManagerDest.Stock -> nav.goTab(Routes.ManagerStock, Routes.Manager)
            ManagerDest.Dues -> nav.goTab(Routes.ManagerDues, Routes.Manager)
            ManagerDest.NewChallan -> nav.navigate(Routes.ManagerNewChallan)
            // Home's "Receive money" opens the Dues page, as on the web (Home::quickActions()).
            ManagerDest.ReceiveMoney -> nav.goTab(Routes.ManagerDues, Routes.Manager)
            ManagerDest.NewItem -> {
                ManagerIntent.newItem = true
                nav.goTab(Routes.ManagerStock, Routes.Manager)
            }
            ManagerDest.Imports -> nav.navigate(Routes.ManagerImports)
            ManagerDest.GoodsIn -> nav.navigate(Routes.ManagerGoodsIn)
            ManagerDest.LcFiles -> nav.navigate(Routes.ManagerLcFiles)
            ManagerDest.Serials -> nav.navigate(Routes.ManagerSerials)
            ManagerDest.MoneyAccounts -> nav.navigate(Routes.ManagerAccounts)
            ManagerDest.CashBook -> nav.navigate(Routes.ManagerCashBook)
            ManagerDest.BalanceSheet -> nav.navigate(Routes.ManagerBalanceSheet)
            ManagerDest.Reports -> nav.navigate(Routes.ManagerReports)
            ManagerDest.OldData -> nav.navigate(Routes.ManagerOldData)
            ManagerDest.BusinessProfile -> nav.navigate(Routes.ManagerBusinessProfile)
            else -> nav.navigate("manager/soon/${dest.name}")
        }
    }

    fun signOut() {
        val s = session ?: return
        scope.launch {
            repo.signOut(s)
            session = null
            nav.navigate(Routes.Login) { popUpTo(0) { inclusive = true } }
        }
    }

    // CEO-034: on the office side Sign out asks first. It sits right above the floating bar,
    // and one stray tap there (the bar moves when the language changes) ended the session.
    var askingSignOut by remember { mutableStateOf(false) }
    fun askSignOut() { askingSignOut = true }

    // The server no longer accepts the token (password changed elsewhere, access removed): back to sign-in.
    fun signedOut() {
        scope.launch {
            repo.clear()
            session = null
            nav.navigate(Routes.Login) { popUpTo(0) { inclusive = true } }
        }
    }

    val back: () -> Unit = { nav.popBackStack() }

    // A tapped push opens its page once someone is signed in (office pages only; an investor's push opens their home).
    val pushRoute = PushRoute.pending
    LaunchedEffect(session, pushRoute) {
        val s = session ?: return@LaunchedEffect
        val route = pushRoute ?: return@LaunchedEffect
        PushRoute.pending = null
        if (s.user.role == AppRole.Investor) return@LaunchedEffect
        when (route) {
            "proposals" -> nav.navigate(Routes.Proposals)
            "settle" -> nav.navigate(Routes.Settle)
            "notifications" -> nav.navigate(Routes.Notifications)
        }
    }
    // The office bar's Notifications badge: the unread count, once per sign-in (CEO-030).
    LaunchedEffect(session?.user?.id, session?.sample) {
        val s = session ?: return@LaunchedEffect
        if (s.user.role != AppRole.Office) return@LaunchedEffect
        runCatching { repo.notifications(s) }.onSuccess { list -> unread = list.count { !it.read } }
    }
    // Optional "?status=running" on Groups and Projects (the Investment Center's Running tiles).
    val statusArg = listOf(navArgument("status") { type = NavType.StringType; nullable = true; defaultValue = null })
    val idArgs = listOf(navArgument("company") { type = NavType.LongType }, navArgument("id") { type = NavType.LongType })

    val entry by nav.currentBackStackEntryAsState()
    val route = entry?.destination?.route
    val tabs = when (val u = session?.user) {
        null -> emptyList()
        else -> when {
            u.role == AppRole.Investor -> investorTabs
            u.isManager -> managerTabs(u)
            officeMode == OfficeMode.Owner && u.canOpenExecutive -> ownerTabs
            u.hasImsAccess -> staffImsTabs
            else -> staffErpTabs
        }
    }
    val officeHomeRoute = if (officeMode == OfficeMode.Owner && session?.user?.canOpenExecutive == true) Routes.Ceo else Routes.Staff
    val showBar = tabs.any { it.route == route }

    // The screen was rebuilt (language changed, app restored by Android) on a signed-in page
    // but the in-memory session is gone: go through the splash, which restores a saved
    // sign-in from storage or shows the sign-in screen (a sample session is not saved).
    LaunchedEffect(route, session) {
        if (session == null && route != null && route !in publicRoutes) {
            nav.navigate(Routes.Splash) { popUpTo(0) { inclusive = true } }
        }
    }

    // The floating liquid-glass bar (DESIGN.md §9) sits over the page; scrolling pages end
    // with LocalBarSpace of room so their last card is never hidden under it.
    // Staff office mode: the shared pages draw the Staff look (owner 2026-12-09, ui/staff/StaffLook.kt).
    val staffLook = session?.user?.role == AppRole.Office && officeMode == OfficeMode.Staff
    // Investor side: its own "Clean Minimal Fintech" look (owner 2026-12-09, DESIGN.md "Investor side").
    // FinTheme + LocalFinLook make every page an investor reaches draw in it; the bar sits under the page.
    val investor = session?.user?.role == AppRole.Investor
    // Executive Command Center (owner 2026-12-14): its own line icons (CeoIcons) — the same rule as ownerTabs.
    val ceoLook = session?.user?.let { u -> u.role == AppRole.Office && !u.isManager && officeMode == OfficeMode.Owner && u.canOpenExecutive } == true

    // Investor Home: the summary, the newest statement lines and the unread count in one load.
    suspend fun investorDashboard(s: Session): InvestorDashboard = coroutineScope {
        val recent = async { runCatching { repo.statement(s).take(5) }.getOrDefault(emptyList()) }
        val notes = async { runCatching { repo.notifications(s) }.getOrDefault(emptyList()) }
        // The three account checks for Home's strip (INV-011); a page that cannot be read is left out.
        val kyc = async { runCatching { repo.myKyc(s).items }.getOrNull() }
        val agreements = async { runCatching { repo.myAgreements(s).waiting.size }.getOrNull() }
        val accounts = async { runCatching { repo.myAccount(s).paymentAccounts }.getOrNull() }
        val home = repo.investorHome(s)
        val kycItems = kyc.await()
        val safety = InvestorSafety(
            kyc = kycItems?.let { items -> if (items.isNotEmpty() && items.all { it.status == "verified" }) "verified" else items.firstOrNull { it.status != "verified" }?.status },
            agreementsWaiting = agreements.await() ?: 0,
            payoutAccountApproved = accounts.await()?.any { it.status == "approved" },
        )
        InvestorDashboard(home, recent.await(), notes.await().count { !it.read }, safety).also { unread = it.unread }
    }

    // Investor Analytics: the summary with the payout rows and statement lines the charts draw.
    suspend fun investorAnalytics(s: Session): InvestorAnalytics = coroutineScope {
        val payouts = async { runCatching { repo.payouts(s) }.getOrDefault(emptyList()) }
        val lines = async { runCatching { repo.statement(s) }.getOrDefault(emptyList()) }
        InvestorAnalytics(repo.investorHome(s), payouts.await(), lines.await())
    }

    // webCompany: the website picked on the Website page decides what the web/* lists hold (2026-12-13).
    // Each page adds its own route and arguments to this (ui/StableScreen.kt), not the page on top.
    val cacheScope = remember(session?.user?.id, session?.user?.role, session?.sample, AppLanguage.activeTag, webCompany) {
        "${session?.user?.role}:${session?.user?.id}:${session?.sample}:${AppLanguage.activeTag}:web=$webCompany"
    }

    // Desktop / tablet browser (owner 2026-12-27, DESKTOP-WEB-PLAN.md): the same address picks its layout from the
    // window. A wide window gets the side menu in place of the bottom bar; the phone app is never touched.
    com.zamzamint.ims.ui.desktop.ProvideWindowClass { windowClass ->
    val desktop = windowClass != com.zamzamint.ims.ui.desktop.WindowClass.Compact && session != null && route != null && route !in publicRoutes
    // goTab reads this: on a computer every jump to a tab opens the tab's own first page (see goSection).
    SideEffect { DesktopNav.on = windowClass != com.zamzamint.ims.ui.desktop.WindowClass.Compact }
    // The side menu keeps the last bar page lit while a page opened from it is on top.
    var sideActive by remember { mutableStateOf<String?>(null) }
    LaunchedEffect(route, tabs) { if (tabs.any { it.route == route } || route in desktopModuleRoutes) sideActive = route }
    FinTheme(enabled = investor) {
    androidx.compose.foundation.layout.Row(Modifier.fillMaxSize()) {
    if (desktop) CompositionLocalProvider(LocalFinLook provides investor, LocalStaffLook provides staffLook, LocalCeoLook provides ceoLook) {
        DesktopMenu(
            tabs = tabs,
            investor = investor,
            staffLook = staffLook,
            ceoLook = ceoLook,
            badges = mapOf(Routes.OfficeWork to pending, Routes.Notifications to unread),
            current = sideActive,
            expanded = windowClass == com.zamzamint.ims.ui.desktop.WindowClass.Expanded,
            user = session?.user,
            photo = myPhoto,
            // A side-menu item always opens that section's own first page (goSection), never the page the
            // phone's tab memory kept (goTab restores it: Home after Orders showed Orders again).
            onSelect = { r -> nav.goSection(r, tabs.first().route) },
            onProfile = { nav.navigate(Routes.Profile) { launchSingleTop = true } },
        )
    }
    androidx.compose.foundation.layout.BoxWithConstraints(Modifier.weight(1f).fillMaxHeight()) {
    val contentWidth = maxWidth
    CompositionLocalProvider(com.zamzamint.ims.ui.desktop.LocalContentWidth provides if (desktop) contentWidth else 0.dp) {
    Scaffold(
        containerColor = if (investor) Fin.Page else Ims.Background,
        bottomBar = {
            if (investor && showBar && !desktop) {
                FinBottomBar(investorBar, route, emptyMap()) { nav.goTab(it, Routes.Investor) }
            }
        },
    ) { inner ->
      CompositionLocalProvider(
          LocalBarSpace provides if (showBar && !investor && !desktop) GlassBarHeight else 0.dp,
          LocalFinLook provides investor,
          LocalCeoLook provides ceoLook,
          LocalCacheScope provides cacheScope,
      ) {
      Box(Modifier.fillMaxSize()) {
        StaffLookProvider(staffLook) {
        // Tab to tab is instant: the default cross-fade drew both pages on top of each other (INV-010).
        val barRoutes = tabs.map { it.route }.toSet()
        fun AnimatedContentTransitionScope<NavBackStackEntry>.betweenTabs() =
            initialState.destination.route in barRoutes && targetState.destination.route in barRoutes
        NavHost(
            nav, startDestination = Routes.Splash, modifier = Modifier.padding(inner).consumeWindowInsets(inner),
            // Page to page (owner 2026-12-17): the new page slides in a little from the right while it fades in,
            // the old one drifts left and fades; Back plays it the other way. Short, so it never feels slow.
            // Timings and easing come from the Motion tokens; with "reduce motion" on, pages simply switch.
            enterTransition = { if (betweenTabs()) EnterTransition.None else fadeIn(Motion.enter(260, delay = 40)) + slideInHorizontally(Motion.move(Motion.Page)) { it / 10 } },
            exitTransition = { if (betweenTabs()) ExitTransition.None else fadeOut(Motion.exit(180)) + slideOutHorizontally(Motion.move(Motion.Page)) { -it / 20 } },
            popEnterTransition = { if (betweenTabs()) EnterTransition.None else fadeIn(Motion.enter(260, delay = 40)) + slideInHorizontally(Motion.move(Motion.Page)) { -it / 20 } },
            popExitTransition = { if (betweenTabs()) ExitTransition.None else fadeOut(Motion.exit(180)) + slideOutHorizontally(Motion.move(Motion.Page)) { it / 10 } },
        ) {
            composable(Routes.Splash) {
                LaunchedEffect(Unit) {
                    val s = repo.restore()
                    if (s != null) {
                        open(s)
                    } else {
                        nav.navigate(Routes.Login) { popUpTo(0) { inclusive = true } }
                    }
                }
                ImsBackground { com.zamzamint.ims.ui.components.ImsLoader(Modifier.align(Alignment.Center)) }
            }
            composable(Routes.Login) {
                LoginScreen(
                    onLogin = repo::login,
                    onSignedIn = ::open,
                    onForgot = { nav.navigate(Routes.Forgot) },
                    onCodeSignIn = { nav.navigate(Routes.CodeSignIn) },
                    loadOptions = repo::codeOptions,
                    onSample = { side ->
                        val user = when (side) {
                            SampleSide.Ceo -> SampleData.ceoUser
                            SampleSide.Staff -> SampleData.staffUser
                            SampleSide.Investor -> SampleData.investorUser
                            SampleSide.Manager -> SampleData.managerUser
                        }
                        open(Session("", user, sample = true))
                    },
                )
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
                )
                CeoHomeScreen(s, load = { repo.ceoHome(s).also { pending = it.officePending } }, onSignedOut = ::signedOut, photo = myPhoto, saved = { repo.savedCeoHome(s) }) { area ->
                    when (area) {
                        CeoArea.Settings -> nav.goTab(Routes.More, Routes.Ceo)
                        CeoArea.Profile -> nav.navigate(Routes.Profile)
                        CeoArea.Investment -> nav.navigate(Routes.Investment)
                        CeoArea.Dashboard -> nav.navigate(Routes.Health)
                        CeoArea.Warehouse -> nav.navigate(Routes.Warehouse)
                        CeoArea.Website -> nav.navigate(Routes.Website)
                        CeoArea.Inbox -> nav.navigate(Routes.Inbox)
                        CeoArea.Drafts -> nav.navigate(Routes.Drafts)
                        CeoArea.Proposals -> nav.navigate(Routes.Proposals)
                        CeoArea.Settlements -> nav.navigate(Routes.Settlements)
                        CeoArea.Capital -> nav.navigate(Routes.Capital)
                        CeoArea.Batches -> nav.navigate(Routes.Batches)
                        CeoArea.Support -> nav.navigate(Routes.Support)
                        CeoArea.Updates -> nav.navigate(Routes.Updates)
                        CeoArea.Feed -> nav.navigate(Routes.Feed)
                        CeoArea.Invites -> nav.navigate(Routes.Invites)
                        CeoArea.Companies -> nav.navigate(Routes.AllCompanies)
                        CeoArea.AddInvestor -> nav.navigate(Routes.AddInvestor)
                        CeoArea.Scanner -> nav.navigate(Routes.Scanner)
                        CeoArea.Accounts -> nav.navigate(Routes.Accounts)

                        CeoArea.Quotations -> nav.navigate(Routes.CeoQuotations)
                        CeoArea.PurchaseSummary -> nav.navigate(Routes.purchaseSummary())
                        CeoArea.Office -> nav.goTab(Routes.OfficeWork, Routes.Ceo)
                        else -> nav.navigate(Routes.soon(titles.getValue(area)))
                    }
                }
            }
            // CEO Quotations (CEO-QUOTATIONS-PLAN.md): read only; "New quotation" opens the staff quotation form.
            composable(Routes.CeoQuotations) {
                val s = session ?: return@composable
                CeoQuotationsScreen(
                    s,
                    load = { cId, period, status, q -> repo.ceoQuotations(s, cId, period, status, q) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                    onOpen = { cId, id -> nav.navigate("ceo/quotations/$cId/$id") },
                    // The one quotation form (QuoteFormBody, QuotationService) in the CEO look (owner 2026-12-26).
                    onNewQuotation = { cId -> nav.navigate("ceo/quotation-new/$cId") },
                )
            }
            composable(Routes.CeoQuotationNew, arguments = listOf(navArgument("company") { type = NavType.LongType })) { e ->
                val s = session ?: return@composable
                val company = e.argLong("company") ?: 0L
                CeoQuotationFormScreen(s, repo, company, onBack = back, onSignedOut = ::signedOut) { c, id ->
                    nav.navigate("ceo/quotations/$c/$id") { popUpTo(Routes.CeoQuotationNew) { inclusive = true } }
                }
            }
            composable(Routes.CeoQuotationOne, arguments = idArgs) { e ->
                val s = session ?: return@composable
                val (company, id) = e.ids()
                CeoQuotationScreen(
                    s,
                    load = { repo.ceoQuotation(s, company, id) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                    onOpenOrder = { cId, oId -> nav.navigate("orders/$cId/$oId") },
                )
            }
            // CEO-006/007/025: the all-business health page (hub and "Go to Dashboard").
            composable(Routes.Health) {
                val s = session ?: return@composable
                BusinessHealthScreen(s, load = { repo.ceoHome(s) }, onSignedOut = ::signedOut, onBack = back) { area ->
                    when (area) {
                        "imports", "stock" -> nav.navigate(Routes.Warehouse)
                        "capital" -> nav.navigate(Routes.Capital)
                        else -> nav.goTab(Routes.OfficeWork, Routes.Ceo)
                    }
                }
            }
            composable(Routes.Staff) {
                val s = session ?: return@composable
                val titles = mapOf(
                    StaffArea.Orders to stringResource(R.string.erp_orders_sales),
                    StaffArea.Courier to stringResource(R.string.erp_courier),
                    StaffArea.Products to stringResource(R.string.erp_products),
                    StaffArea.Inventory to stringResource(R.string.erp_inventory),
                    StaffArea.Purchasing to stringResource(R.string.erp_purchasing),
                    StaffArea.Reports to stringResource(R.string.erp_reports),
                    StaffArea.EmailSms to stringResource(R.string.erp_email_sms),
                    StaffArea.Resellers to stringResource(R.string.erp_resellers),
                )
                StaffHomeScreen(
                    s,
                    loadPending = {
                        if (s.user.hasImsAccess) repo.ceoHome(s).officePending.also { pending = it } else null
                    },
                    loadReport = { period -> repo.salesReport(s, period) },
                    loadOrderCounts = { repo.orders(s, null, "").counts },
                    onSignedOut = ::signedOut,
                ) { area ->
                    when (area) {
                        StaffArea.Settings -> nav.goTab(Routes.More, Routes.Staff)
                        StaffArea.Notifications -> nav.goTab(Routes.Notifications, Routes.Staff)
                        StaffArea.Profile -> nav.navigate(Routes.Profile)
                        StaffArea.ImsApprovals -> nav.goTab(Routes.OfficeWork, Routes.Staff)
                        StaffArea.ImsCenter -> nav.navigate(Routes.Investment)
                        StaffArea.ImsInvestors -> nav.navigate(Routes.Investors)
                        StaffArea.ImsProjects -> nav.navigate(Routes.Projects)
                        StaffArea.ImsCompanies -> nav.navigate(Routes.AllCompanies)
                        StaffArea.Orders -> nav.navigate(Routes.Orders)
                        StaffArea.Courier -> nav.navigate(Routes.Courier)
                        StaffArea.Products -> nav.navigate(Routes.Products)
                        StaffArea.Inventory -> nav.navigate(Routes.Inventory)
                        StaffArea.Purchasing -> nav.navigate(Routes.Purchases)
                        StaffArea.Reports -> nav.navigate(Routes.Reports)
                        StaffArea.EmailSms -> nav.navigate(Routes.EmailSms)
                        StaffArea.Resellers -> nav.navigate(Routes.Resellers)
                        StaffArea.Websites -> nav.navigate(Routes.Website)
                        StaffArea.Scanner -> nav.navigate(Routes.Scanner)
                        StaffArea.Quotations -> nav.navigate(Routes.Quotations)

                        StaffArea.QuickQuote -> nav.navigate(Routes.QuotationNew)
                        StaffArea.QuickSale -> nav.navigate(Routes.QuickSale)
                    }
                }
            }
            composable(Routes.Quotations) {
                val s = session ?: return@composable
                StaffQuotationsScreen(
                    s, repo, onBack = back, onSignedOut = ::signedOut,
                    onOpen = { company, id -> nav.navigate("quotations/$company/$id") },
                    onNew = { nav.navigate(Routes.QuotationNew) },
                )
            }
            composable(Routes.QuotationNew) {
                val s = session ?: return@composable
                StaffQuotationFormScreen(s, repo, companyId = null, editId = null, onBack = back, onSignedOut = ::signedOut) { company, id ->
                    // The saved quotation opens in place of the form.
                    nav.navigate("quotations/$company/$id") { popUpTo(Routes.QuotationNew) { inclusive = true } }
                }
            }
            composable(Routes.Quotation, arguments = idArgs) { e ->
                val s = session ?: return@composable
                val (company, id) = e.ids()
                StaffQuotationScreen(
                    s, repo, company, id, onBack = back, onSignedOut = ::signedOut,
                    onEdit = { c, i -> nav.navigate("quotations/$c/$i/edit") },
                    onOpenOrder = { c, orderId -> nav.navigate("orders/$c/$orderId") },
                )
            }
            composable(Routes.QuotationEdit, arguments = idArgs) { e ->
                val s = session ?: return@composable
                val (company, id) = e.ids()
                StaffQuotationFormScreen(s, repo, companyId = company, editId = id, onBack = back, onSignedOut = ::signedOut) { c, i ->
                    nav.navigate("quotations/$c/$i") { popUpTo(Routes.Quotations) }
                }
            }
            composable(Routes.Manager) {
                val s = session ?: return@composable
                ManagerHomeScreen(s, load = { companyId -> repo.tradeHome(s, companyId) }, onSignedOut = ::signedOut, onOpen = ::openManager)
            }
            composable(Routes.ManagerMenu) {
                val s = session ?: return@composable
                ManagerMenuScreen(s, onOpen = ::openManager, onSignOut = ::askSignOut)
            }
            composable(Routes.ManagerSales) {
                val s = session ?: return@composable
                ManagerSalesScreen(
                    s, repo, onSignedOut = ::signedOut,
                    onOpen = { company, id -> nav.navigate("manager/challan/$company/$id") },
                    onNew = { nav.navigate(Routes.ManagerNewChallan) },
                )
            }
            composable(Routes.ManagerNewChallan) {
                val s = session ?: return@composable
                ManagerNewChallanScreen(s, repo, onBack = back, onSignedOut = ::signedOut) { company, id ->
                    // The saved challan opens in place of the form (as the web's redirect to its page).
                    nav.navigate("manager/challan/$company/$id") { popUpTo(Routes.ManagerNewChallan) { inclusive = true } }
                }
            }
            composable(Routes.ManagerChallan, arguments = idArgs) { e ->
                val s = session ?: return@composable
                val (company, id) = e.ids()
                ManagerChallanScreen(s, repo, company, id, onBack = back, onSignedOut = ::signedOut)
            }
            composable(Routes.ManagerStock) {
                val s = session ?: return@composable
                ManagerStockScreen(s, repo, onSignedOut = ::signedOut)
            }
            composable(Routes.ManagerDues) {
                val s = session ?: return@composable
                ManagerDuesScreen(s, repo, onSignedOut = ::signedOut)
            }
            composable(Routes.ManagerImports) {
                val s = session ?: return@composable
                ManagerImportsScreen(
                    s, repo, onBack = back, onSignedOut = ::signedOut,
                    onOpen = { company, id -> nav.navigate("manager/import/$company/$id") },
                    onNew = { nav.navigate(Routes.ManagerGoodsIn) },
                )
            }
            composable(Routes.ManagerGoodsIn) {
                val s = session ?: return@composable
                ManagerGoodsInScreen(s, repo, onBack = back, onSignedOut = ::signedOut) { company, id ->
                    // The saved purchase opens in place of the form.
                    nav.navigate("manager/import/$company/$id") { popUpTo(Routes.ManagerGoodsIn) { inclusive = true } }
                }
            }
            composable(Routes.ManagerImport, arguments = idArgs) { e ->
                val s = session ?: return@composable
                val (company, id) = e.ids()
                ManagerImportScreen(
                    s, repo, company, id, onBack = back, onSignedOut = ::signedOut,
                    onOpenLc = { c, lc -> nav.navigate("manager/lc/$c/$lc") },
                    onNewLc = { purchase -> nav.navigate("manager/lc/new?purchase=$purchase") },
                )
            }
            composable(Routes.ManagerLcFiles) {
                val s = session ?: return@composable
                ManagerLcFilesScreen(
                    s, repo, onBack = back, onSignedOut = ::signedOut,
                    onOpen = { company, id -> nav.navigate("manager/lc/$company/$id") },
                    onNew = { nav.navigate("manager/lc/new?purchase=-1") },
                )
            }
            composable(Routes.ManagerLcNew, arguments = listOf(navArgument("purchase") { type = NavType.LongType; defaultValue = -1L })) { e ->
                val s = session ?: return@composable
                val purchase = e.argLong("purchase")?.takeIf { it > 0 }
                ManagerLcFormScreen(s, repo, companyId = null, lcId = null, startPurchase = purchase, onBack = back, onSignedOut = ::signedOut) { company, id ->
                    nav.navigate("manager/lc/$company/$id") { popUpTo(Routes.ManagerLcNew) { inclusive = true } }
                }
            }
            composable(Routes.ManagerLc, arguments = idArgs) { e ->
                val s = session ?: return@composable
                val (company, id) = e.ids()
                ManagerLcScreen(
                    s, repo, company, id, onBack = back, onSignedOut = ::signedOut,
                    onEdit = { nav.navigate("manager/lc/$company/$id/edit") },
                    onLandedCost = { nav.navigate("manager/lc/$company/$id/landed") },
                )
            }
            composable(Routes.ManagerLcEdit, arguments = idArgs) { e ->
                val s = session ?: return@composable
                val (company, id) = e.ids()
                ManagerLcFormScreen(s, repo, companyId = company, lcId = id, startPurchase = null, onBack = back, onSignedOut = ::signedOut) { c, lc ->
                    // Back to the LC page, which loads the saved file again.
                    nav.navigate("manager/lc/$c/$lc") { popUpTo(Routes.ManagerLc) { inclusive = true } }
                }
            }
            composable(Routes.ManagerLanded, arguments = idArgs) { e ->
                val s = session ?: return@composable
                val (company, id) = e.ids()
                ManagerLandedCostScreen(s, repo, company, id, onBack = back, onSignedOut = ::signedOut)
            }
            composable(Routes.ManagerSerials) {
                val s = session ?: return@composable
                ManagerSerialsScreen(s, repo, onBack = back, onSignedOut = ::signedOut)
            }
            composable(Routes.ManagerAccounts) {
                val s = session ?: return@composable
                ManagerAccountsScreen(s, repo, onBack = back, onSignedOut = ::signedOut, onOpen = ::openManager)
            }
            composable(Routes.ManagerCashBook) {
                val s = session ?: return@composable
                ManagerCashBookScreen(s, repo, onBack = back, onSignedOut = ::signedOut, onOpen = ::openManager)
            }
            composable(Routes.ManagerBalanceSheet) {
                val s = session ?: return@composable
                ManagerBalanceSheetScreen(s, repo, onBack = back, onSignedOut = ::signedOut)
            }
            composable(Routes.ManagerReports) {
                val s = session ?: return@composable
                ManagerReportsScreen(s, repo, onBack = back, onSignedOut = ::signedOut) { key -> nav.navigate("manager/report/$key") }
            }
            composable(Routes.ManagerReport, arguments = listOf(navArgument("key") { type = NavType.StringType })) { e ->
                val s = session ?: return@composable
                ManagerReportScreen(s, repo, e.argString("key").orEmpty(), onBack = back, onSignedOut = ::signedOut)
            }
            composable(Routes.ManagerOldData) {
                val s = session ?: return@composable
                ManagerOldDataScreen(s, repo, onBack = back, onSignedOut = ::signedOut)
            }
            composable(Routes.ManagerBusinessProfile) {
                val s = session ?: return@composable
                ManagerBusinessProfileScreen(s, repo, onBack = back, onSignedOut = ::signedOut)
            }
            composable(Routes.ManagerSoon) { e ->
                val s = session ?: return@composable
                val dest = ManagerDest.entries.firstOrNull { it.name == e.argString("dest") } ?: ManagerDest.Home
                ManagerSoonScreen(s, dest, onBack = back)
            }
            composable(Routes.Investment) {
                val s = session ?: return@composable
                InvestmentCenterScreen(
                    s, load = { repo.investmentCenter(s) }, onSignedOut = ::signedOut, onBack = back, photo = myPhoto,
                    loadGroups = { repo.groups(s) },
                    onOpenGroup = { g -> nav.navigate("groups/${g.companyId}/${g.id}") },
                    onOpenProject = { g, p -> nav.navigate("projects/${g.companyId}/${p.id}") },
                ) { area ->
                    when (area) {
                        InvestmentArea.Settings -> nav.goTab(Routes.More, officeHomeRoute)
                        InvestmentArea.Profile -> nav.navigate(Routes.Profile)
                        InvestmentArea.Groups -> nav.navigate(Routes.Groups)
                        InvestmentArea.RunningGroups -> nav.navigate("groups?status=running")
                        InvestmentArea.RunningProjects -> nav.navigate("projects?status=running")
                        InvestmentArea.Investors -> nav.navigate(Routes.Investors)
                        InvestmentArea.Projects -> nav.navigate(Routes.Projects)
                        InvestmentArea.Profit -> nav.navigate(Routes.ProfitHub)
                        InvestmentArea.Documents -> nav.navigate(Routes.OfficeDocuments)
                        InvestmentArea.Companies -> nav.navigate(Routes.AllCompanies)
                    }
                }
            }
            composable(Routes.Investor) {
                val s = session ?: return@composable
                InvestorDashboardScreen(s, load = { investorDashboard(s) }, unread = unread, onSignedOut = ::signedOut, onOpen = { nav.openInvestor(it) })
            }
            composable(Routes.InvestorAnalytics) {
                val s = session ?: return@composable
                InvestorAnalyticsScreen(s, load = { investorAnalytics(s) }, unread = unread, onSignedOut = ::signedOut, onOpen = { nav.openInvestor(it) })
            }
            composable(Routes.More) {
                val s = session ?: return@composable
                if (s.user.role == AppRole.Investor) {
                    InvestorMoreScreen(s, onOpen = { nav.openInvestor(it) }, onSignOut = ::signOut, unread = unread)
                    return@composable
                }
                if (officeMode == OfficeMode.Staff) {
                    StaffMoreScreen(s, officeMode, if (s.user.canOpenExecutive) ::switchOfficeMode else null, onProfile = { nav.navigate(Routes.Profile) }, onSignOut = ::askSignOut, onNotifications = { nav.goTab(Routes.Notifications, tabs.first().route) })
                    return@composable
                }
                MoreScreen(
                    s,
                    officeMode = officeMode,
                    onSwitchOfficeMode = if (s.user.canOpenExecutive) ::switchOfficeMode else null,
                    onProfile = { nav.navigate(Routes.Profile) },
                    onSignOut = ::askSignOut,
                    onBack = null,
                    onNotifications = { nav.goTab(Routes.Notifications, tabs.first().route) },
                    onCompanies = if (s.user.hasImsAccess) { { nav.navigate(Routes.AllCompanies) } } else null,
                    photo = myPhoto,
                    // The image-style More page (owner 2026-12-14): bento figures and the profile rows.
                    pending = pending,
                    unread = unread,
                    onApprovals = { nav.goTab(Routes.OfficeWork, tabs.first().route) },
                    loadProfile = { repo.profile(s) },
                )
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
                    return@composable
                }
                if (officeMode == OfficeMode.Staff) {
                    StaffProfileScreen(s, load = { repo.profile(s) }, changePassword = { c, n, cf -> repo.changePassword(s, c, n, cf) }, onPasswordChanged = { session = it }, onSignedOut = ::signedOut, onBack = back)
                    return@composable
                }
                ProfileScreen(
                    s,
                    load = { repo.profile(s) },
                    changePassword = { current, new, confirm -> repo.changePassword(s, current, new, confirm) },
                    saveUsername = { name, password -> repo.setUsername(s, name, password) },
                    loadPhoto = { repo.profilePhoto(s) },
                    setPhoto = { repo.setProfilePhoto(s, it); myPhoto = runCatching { repo.profilePhoto(s) }.getOrNull() },
                    removePhoto = { repo.removeProfilePhoto(s); myPhoto = null },
                    onPasswordChanged = { session = it },
                    onSignedOut = ::signedOut,
                    onBack = back,
                )
            }
            composable(Routes.OfficeWork) {
                val s = session ?: return@composable
                if (officeMode == OfficeMode.Staff) {
                    StaffApprovalsScreen(
                        s,
                        load = { repo.ceoHome(s).also { pending = it.officePending }.todo },
                        onSignedOut = ::signedOut,
                        onMoney = { nav.navigate(Routes.Money) },
                        onKyc = { nav.navigate(Routes.Kyc) },
                        onRequests = { nav.navigate(Routes.Requests) },
                        onDrafts = { nav.navigate(Routes.Drafts) },
                        onProposals = { nav.navigate(Routes.Proposals) },
                        onSupport = { nav.navigate(Routes.Support) },
                        onSettlements = { nav.navigate(Routes.Settlements) },
                        onCapital = { nav.navigate(Routes.Capital) },
                        onBatches = { nav.navigate(Routes.Batches) },
                        onUpdates = { nav.navigate(Routes.Updates) },
                        onFeed = { nav.navigate(Routes.Feed) },
                        onInvites = { nav.navigate(Routes.Invites) },
                        onCompanies = { nav.navigate(Routes.AllCompanies) },
                    )
                    return@composable
                }
                OfficeWorkScreen(
                    s,
                    load = { repo.ceoHome(s).also { pending = it.officePending } },
                    onSignedOut = ::signedOut,
                    onBack = null,
                    onMoney = { nav.navigate(Routes.Money) },
                    onKyc = { nav.navigate(Routes.Kyc) },
                    onRequests = { nav.navigate(Routes.Requests) },
                    onDrafts = { nav.navigate(Routes.Drafts) },
                    onProposals = { nav.navigate(Routes.Proposals) },
                    onSupport = { nav.navigate(Routes.Support) },
                    onSettlements = { nav.navigate(Routes.Settlements) },
                    onCapital = { nav.navigate(Routes.Capital) },
                    onBatches = { nav.navigate(Routes.Batches) },
                    onUpdates = { nav.navigate(Routes.Updates) },
                    onFeed = { nav.navigate(Routes.Feed) },
                    onInvites = { nav.navigate(Routes.Invites) },
                    onCompanies = { nav.navigate(Routes.AllCompanies) },
                )
            }
            composable(Routes.Settlements) {
                val s = session ?: return@composable
                SettlementsScreen(s, load = { repo.settlements(s) }, onSignedOut = ::signedOut, onBack = back, onSettle = { nav.navigate(Routes.Settle) }) { r -> nav.navigate("settlements/${r.companyId}/${r.id}") }
            }
            composable(Routes.Settle) {
                val s = session ?: return@composable
                FinishedProjectsScreen(
                    s,
                    load = { repo.finishedProjects(s) },
                    onShare = { r -> nav.navigate("settle/${r.companyId}/${r.id}/confirm") },
                    onAccount = { r -> nav.navigate("settle/${r.companyId}/${r.id}/account") },
                    // One call per company: the web settles one company's projects at a time.
                    settleMany = { rows, confirm ->
                        rows.groupBy { it.companyId }.map { (company, list) -> repo.settleMany(s, company, list.map { it.id }, confirm) }
                            .filterNotNull().joinToString("\n").ifBlank { null }
                    },
                    onOpenReport = { r -> nav.navigate("settle/${r.companyId}/${r.id}") },
                    onOpenSettlement = { company, id -> nav.navigate("settlements/$company/$id") },
                    onProposals = { nav.navigate(Routes.Proposals) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                )
            }
            composable(Routes.SettleReport, arguments = idArgs) { e ->
                val s = session ?: return@composable
                val (company, id) = e.ids()
                ProfitReportScreen(
                    s,
                    load = { repo.profitReport(s, company, id) },
                    preview = { input -> repo.previewProfitReport(s, company, id, input) },
                    save = { input -> repo.saveProfitReport(s, company, id, input) },
                    onShare = { nav.navigate("settle/$company/$id/confirm") },
                    onAccount = { nav.navigate("settle/$company/$id/account") },
                    onSignedOut = ::signedOut,
                    onBack = back,
                )
            }
            // The account form (owner 2026-12-15): gross, then net; saved as a draft, changed until someone is paid.
            composable(Routes.SettleAccount, arguments = idArgs) { e ->
                val s = session ?: return@composable
                val (company, id) = e.ids()
                AccountFormScreen(
                    s,
                    load = { repo.profitReport(s, company, id) },
                    preview = { input -> repo.previewProfitReportFull(s, company, id, input) },
                    submit = { input, day -> repo.saveAccount(s, company, id, input, day) },
                    onDone = { settlement ->
                        if (settlement == null) {
                            nav.popBackStack()
                        } else {
                            // Changing an account replaces its settlement: the old settlement page goes too.
                            val fromSettlement = nav.previousBackStackEntry?.destination?.route == Routes.SettlementOne
                            nav.navigate("settlements/$company/$settlement") {
                                popUpTo(if (fromSettlement) Routes.SettlementOne else Routes.SettleAccount) { inclusive = true }
                            }
                        }
                    },
                    onSignedOut = ::signedOut,
                    onBack = back,
                )
            }
            // The confirm pages (owner 2026-12-13): the report can still be corrected, the figures follow live.
            composable(Routes.SettleConfirm, arguments = idArgs) { e ->
                val s = session ?: return@composable
                val (company, id) = e.ids()
                SettleConfirmScreen(
                    s,
                    ConfirmMode.Share,
                    load = { repo.profitReport(s, company, id) },
                    preview = { input -> repo.previewProfitReportFull(s, company, id, input) },
                    submit = { input, day -> repo.shareProfitWithReport(s, company, id, input, day) },
                    onDone = { settlement ->
                        if (settlement != null) nav.navigate("settlements/$company/$settlement") { popUpTo(Routes.Settle) }
                        else nav.popBackStack()
                    },
                    onSignedOut = ::signedOut,
                    onBack = back,
                )
            }
            composable(
                Routes.SettleDraftConfirm,
                arguments = idArgs + navArgument("project") { type = NavType.LongType },
            ) { e ->
                val s = session ?: return@composable
                val (company, id) = e.ids()
                val project = e.argLong("project") ?: 0L
                SettleConfirmScreen(
                    s,
                    ConfirmMode.Draft,
                    load = { repo.profitReport(s, company, project) },
                    preview = { input -> repo.previewProfitReportFull(s, company, project, input) },
                    submit = { input, _ -> repo.confirmDraftWithReport(s, company, id, input) },
                    onDone = { settlement ->
                        // The draft is replaced by a new settlement: its old page goes too.
                        nav.navigate("settlements/$company/${settlement ?: id}") { popUpTo(Routes.SettlementOne) { inclusive = true } }
                    },
                    onSignedOut = ::signedOut,
                    onBack = back,
                )
            }
            composable(Routes.SettlementOne, arguments = idArgs) { e ->
                val s = session ?: return@composable
                val (company, id) = e.ids()
                SettlementDetailScreen(
                    s,
                    load = { repo.settlement(s, company, id) },
                    confirm = { repo.confirmSettlement(s, company, id) },
                    markPaid = { payout -> repo.payoutPaid(s, company, id, payout) },
                    keepProfit = { payout, amount -> repo.keepProfit(s, company, id, payout, amount) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                    onChangeAccount = { d -> nav.navigate("settle/$company/${d.projectId}/account") },
                )
            }
            composable(Routes.Capital) {
                val s = session ?: return@composable
                CapitalReturnsScreen(
                    s,
                    load = { repo.capitalReturns(s) },
                    pay = { due, form -> repo.payCapital(s, due.companyId, form) },
                    void = { row, reason -> repo.voidCapitalReturn(s, row.companyId, row.id, reason) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                )
            }
            composable(Routes.Batches) {
                val s = session ?: return@composable
                BatchesScreen(s, load = { repo.batches(s) }, onSignedOut = ::signedOut, onBack = back) { b -> nav.navigate("payout-batches/${b.companyId}/${b.id}") }
            }
            composable(Routes.BatchOne, arguments = idArgs) { e ->
                val s = session ?: return@composable
                val (company, id) = e.ids()
                BatchDetailScreen(
                    s,
                    load = { repo.batch(s, company, id) },
                    approve = { repo.approveBatch(s, company, id) },
                    complete = { reference, paidOn -> repo.completeBatch(s, company, id, reference, paidOn) },
                    cancel = { reason -> repo.cancelBatch(s, company, id, reason) },
                    itemFailed = { item, reason -> repo.batchItemFailed(s, company, id, item, reason) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                )
            }
            composable(Routes.Updates) {
                val s = session ?: return@composable
                UpdatesScreen(
                    s,
                    load = { repo.updates(s) },
                    write = { company, form -> repo.writeUpdate(s, company, form) },
                    show = { row -> repo.showUpdate(s, row) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                    loadOne = { row -> repo.update(s, row) },
                    loadPhoto = { url -> repo.updatePhoto(s, url) },
                    trash = { row, title -> repo.trashUpdate(s, row, title) },
                )
            }
            composable("${Routes.Updates}/write/{project}", arguments = listOf(navArgument("project") { type = NavType.LongType })) { e ->
                val s = session ?: return@composable
                UpdatesScreen(
                    s,
                    load = { repo.updates(s) },
                    write = { company, form -> repo.writeUpdate(s, company, form) },
                    show = { row -> repo.showUpdate(s, row) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                    loadOne = { row -> repo.update(s, row) },
                    loadPhoto = { url -> repo.updatePhoto(s, url) },
                    trash = { row, title -> repo.trashUpdate(s, row, title) },
                    writeFor = e.argLong("project"),
                )
            }
            composable(Routes.Scanner) {
                val s = session ?: return@composable
                DocumentScannerScreen(s, onBack = back)
            }
            composable(Routes.Feed) {
                val s = session ?: return@composable
                FeedScreen(
                    s, load = { repo.feed(s) }, write = { company, form -> repo.writePost(s, company, form) }, onSignedOut = ::signedOut, onBack = back,
                    onOpen = { p -> nav.navigate("feed/${p.companyId}/${p.id}") },
                )
            }
            composable(Routes.FeedPost, arguments = idArgs) { e ->
                val s = session ?: return@composable
                val (company, id) = e.ids()
                FeedPostScreen(
                    s,
                    load = { repo.feedPost(s, company, id) },
                    loadImage = { url -> repo.feedImage(s, url) },
                    hide = { post, comment -> repo.hideFeedComment(s, post.companyId, comment.id) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                )
            }
            composable(Routes.Invites) {
                val s = session ?: return@composable
                InvitesScreen(
                    s,
                    load = { repo.invites(s) },
                    invite = { company, contact, name, place -> repo.invite(s, company, contact, name, place) },
                    cancel = { row -> repo.cancelInvite(s, row) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                )
            }
            composable(Routes.AllCompanies) {
                val s = session ?: return@composable
                CompaniesScreen(s, load = { repo.companies(s) }, onSignedOut = ::signedOut, onBack = back)
            }
            composable(Routes.Orders) {
                val s = session ?: return@composable
                // Staff side gets the new Staff look; the CEO keeps the old page (owner 2026-12-08).
                if (officeMode == OfficeMode.Staff) {
                    StaffOrdersScreen(
                        s,
                        load = { status, q -> repo.orders(s, status, q) },
                        onSignedOut = ::signedOut,
                        onBack = back,
                        onCustomers = { nav.navigate(Routes.Customers) },
                        onNewOrder = { nav.navigate(Routes.OrderCreate) },
                        onOpenOrder = { r -> nav.navigate("orders/${r.companyId}/${r.id}") },
                        scanParcels = com.zamzamint.ims.ui.staff.ScanParcelsActions(
                            find = { cId, code -> repo.scanParcelFind(s, cId, code) },
                            move = { cId, body -> repo.scanParcelsMove(s, cId, body) },
                            findReturn = { cId, code -> repo.returnScanFind(s, cId, code) },
                            markReturned = { cId, id, reason -> repo.returnScanMark(s, cId, id, reason) },
                            countReturned = { cId, id, body -> repo.returnScanCount(s, cId, id, body) },
                            parcelReceived = { cId, id -> repo.returnScanParcel(s, cId, id) },
                        ),
                        // Wide desktop: the picked order opens beside the list (DESKTOP-WEB-PLAN.md).
                        orderPane = { r, close ->
                            OrderDetailScreen(
                                s,
                                load = { repo.order(s, r.companyId, r.id) },
                                onChangeStage = { stage, reason -> repo.transitionOrderStage(s, r.companyId, r.id, stage, reason) },
                                onAddPayment = { amount, method, note -> repo.recordOrderPayment(s, r.companyId, r.id, amount, method, note) },
                                onBookCourier = { providerId, note -> repo.bookCourier(s, r.companyId, r.id, providerId, note) },
                                onHandover = { ref -> repo.handoverOrder(s, r.companyId, r.id, ref) },
                                onDownloadPdf = { orderNum -> repo.downloadOrderPdf(s, r.companyId, r.id, orderNum) },
                                onSignedOut = ::signedOut,
                                onBack = close,
                            )
                        },
                    )
                    return@composable
                }
                OrdersScreen(
                    s,
                    load = { status, q -> repo.orders(s, status, q) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                    onCustomers = { nav.navigate(Routes.Customers) },
                    onNewOrder = { nav.navigate(Routes.OrderCreate) },
                    onOpenOrder = { r -> nav.navigate("orders/${r.companyId}/${r.id}") },
                )
            }
            composable(Routes.OrderCreate) {
                val s = session ?: return@composable
                CreateOrderScreen(
                    s,
                    loadOptions = { companyId, q -> repo.orderCreateOptions(s, companyId, q) },
                    onCreate = { companyId, body -> repo.createOrder(s, companyId, body) },
                    onCreated = { created ->
                        nav.navigate("orders/${created.companyId}/${created.id}") {
                            popUpTo(Routes.OrderCreate) { inclusive = true }
                        }
                    },
                    onSignedOut = ::signedOut,
                    onBack = back,
                )
            }
            // Quick sale from the Staff home "+" (owner 2026-12-27); its New quotation opens the one quotation form.
            composable(Routes.QuickSale) {
                val s = session ?: return@composable
                QuickSaleScreen(
                    s,
                    loadOptions = { companyId, q -> repo.quoteCreateOptions(s, companyId, q) },
                    onCreateSale = { companyId, body -> repo.createOrder(s, companyId, body) },
                    onSaleCreated = { o ->
                        nav.navigate("orders/${o.companyId}/${o.id}") { popUpTo(Routes.QuickSale) { inclusive = true } }
                    },
                    onSignedOut = ::signedOut,
                    onBack = back,
                )
            }
            composable(Routes.OrderOne, arguments = idArgs) { e ->
                val s = session ?: return@composable
                val (company, id) = e.ids()
                OrderDetailScreen(
                    s,
                    load = { repo.order(s, company, id) },
                    onChangeStage = { stage, reason -> repo.transitionOrderStage(s, company, id, stage, reason) },
                    onAddPayment = { amount, method, note -> repo.recordOrderPayment(s, company, id, amount, method, note) },
                    onBookCourier = { providerId, note -> repo.bookCourier(s, company, id, providerId, note) },
                    onHandover = { ref -> repo.handoverOrder(s, company, id, ref) },
                    onDownloadPdf = { orderNum -> repo.downloadOrderPdf(s, company, id, orderNum) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                )
            }
            composable(Routes.Customers) {
                val s = session ?: return@composable
                CustomersScreen(
                    s,
                    load = { q -> repo.customers(s, q) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                    onOpenCustomer = { c -> nav.navigate("customers/${c.companyId}/${c.id}") },
                )
            }
            composable(Routes.CustomerOne, arguments = idArgs) { e ->
                val s = session ?: return@composable
                val (company, id) = e.ids()
                CustomerDetailScreen(
                    s,
                    load = { repo.customer(s, company, id) },
                    onRecordPayment = { body -> repo.recordCustomerPayment(s, company, id, body) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                    onOpenOrder = { cId, oId -> nav.navigate("orders/$cId/$oId") },
                )
            }
            composable(Routes.Inventory) {
                val s = session ?: return@composable
                if (officeMode == OfficeMode.Staff) {
                    StaffInventoryScreen(
                        s,
                        load = { wh, low, q -> repo.inventoryStock(s, wh, low, q) },
                        onAdjust = { companyId, body -> repo.adjustStock(s, companyId, body) },
                        onTransfer = { companyId, body -> repo.transferStock(s, companyId, body) },
                        onSignedOut = ::signedOut,
                        onBack = back,
                        onPurchases = { nav.navigate(Routes.Purchases) },
                        onSuppliers = { nav.navigate(Routes.Suppliers) },
                    )
                    return@composable
                }
                InventoryScreen(
                    s,
                    load = { wh, low, q, cat -> repo.inventoryStock(s, wh, low, q, categoryId = cat) },
                    onAdjust = { companyId, body -> repo.adjustStock(s, companyId, body) },
                    onTransfer = { companyId, body -> repo.transferStock(s, companyId, body) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                    onPurchases = { nav.navigate(Routes.Purchases) },
                    onSuppliers = { nav.navigate(Routes.Suppliers) },
                    onOpenProduct = { row -> nav.navigate("products/${row.companyId}/${row.id}") },
                )
            }
            composable(Routes.Purchases) {
                val s = session ?: return@composable
                if (officeMode == OfficeMode.Staff) {
                    StaffPurchasesScreen(
                        s,
                        load = { inTransit, q -> repo.purchases(s, inTransit, q) },
                        onSignedOut = ::signedOut,
                        onBack = back,
                        onSuppliers = { nav.navigate(Routes.Suppliers) },
                        onOpenPurchase = { p -> nav.navigate("purchases/${p.companyId}/${p.id}") },
                    )
                    return@composable
                }
                PurchasesScreen(
                    s,
                    load = { inTransit, q -> repo.purchases(s, inTransit, q) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                    onSuppliers = { nav.navigate(Routes.Suppliers) },
                    onOpenPurchase = { p -> nav.navigate("purchases/${p.companyId}/${p.id}") },
                )
            }
            composable(Routes.PurchaseOne, arguments = idArgs) { e ->
                val s = session ?: return@composable
                val (company, id) = e.ids()
                PurchaseDetailScreen(
                    s,
                    load = { repo.purchase(s, company, id) },
                    onAdvance = { status, note, date, withoutCopy -> repo.advancePurchase(s, company, id, status, note, date, withoutCopy) },
                    onCorrectStep = { step, date, note -> repo.correctPurchaseStep(s, company, id, step, date, note) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                )
            }
            composable(Routes.Suppliers) {
                val s = session ?: return@composable
                if (officeMode == OfficeMode.Staff) {
                    StaffSuppliersScreen(s, load = { q -> repo.suppliers(s, q) }, onSignedOut = ::signedOut, onBack = back)
                    return@composable
                }
                SuppliersScreen(s, load = { q -> repo.suppliers(s, q) }, onSignedOut = ::signedOut, onBack = back)
            }
            composable(
                "${Routes.Products}?company={company}",
                arguments = listOf(navArgument("company") { type = NavType.LongType; defaultValue = 0L }),
            ) { e ->
                val s = session ?: return@composable
                // Opened from the Website page: only the picked website's products, with its categories.
                val pcompany = e.argLong("company") ?: 0L
                if (officeMode == OfficeMode.Staff) {
                    StaffProductsScreen(
                        s,
                        load = { q, status, low -> repo.products(s, q, status, low, pcompany) },
                        onSignedOut = ::signedOut,
                        onBack = back,
                        onNewProduct = { nav.navigate(productCreateRoute(pcompany)) },
                        onOpenProduct = { p -> nav.navigate("products/${p.companyId}/${p.id}") },
                    )
                    return@composable
                }
                ProductsScreen(
                    s,
                    load = { q, status, low, category -> repo.products(s, q, status, low, pcompany, category) },
                    loadCategories = { repo.productCategories(s).categories.filter { pcompany <= 0 || it.companyId == pcompany } },
                    onSignedOut = ::signedOut,
                    onBack = back,
                    onNewProduct = { nav.navigate(productCreateRoute(pcompany)) },
                    onOpenProduct = { p -> nav.navigate("products/${p.companyId}/${p.id}") },
                )
            }
            composable(
                "${Routes.ProductCreate}?company={company}",
                arguments = listOf(navArgument("company") { type = NavType.LongType; defaultValue = 0L }),
            ) { e ->
                val s = session ?: return@composable
                CreateProductScreen(
                    s,
                    // From the Website page's product list: the picked website's company, never asked again.
                    fixedCompany = (e.argLong("company") ?: 0L).takeIf { it > 0 },
                    loadOptions = { repo.productCategories(s) },
                    onCreate = { companyId, form -> repo.createProduct(s, companyId, form) },
                    onCreated = { created ->
                        nav.navigate("products/${created.companyId}/${created.id}") {
                            popUpTo("${Routes.ProductCreate}?company={company}") { inclusive = true }
                        }
                    },
                    onSignedOut = ::signedOut,
                    onBack = back,
                )
            }
            composable(Routes.ProductOne, arguments = idArgs) { e ->
                val s = session ?: return@composable
                val (company, id) = e.ids()
                ProductDetailScreen(
                    s,
                    load = { repo.product(s, company, id) },
                    onUpdate = { body -> repo.updateProduct(s, company, id, body) },
                    onUploadPhoto = { photo -> repo.uploadProductImage(s, company, id, photo) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                    onOpenWebsite = if (s.sample) null else ({ nav.navigate("web/products/$company/$id") }),
                    loadStockCard = { warehouse -> repo.stockCard(s, company, id, warehouse) },
                )
            }
            composable(Routes.WebProduct, arguments = idArgs) { e ->
                val s = session ?: return@composable
                val (company, id) = e.ids()
                WebProductScreen(
                    s,
                    load = { repo.webProduct(s, company, id) },
                    save = { body -> repo.webProductSave(s, company, id, body) },
                    gallery = { photo, remove -> repo.webProductGallery(s, company, id, photo, remove) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                )
            }
            composable(Routes.Website) {
                val s = session ?: return@composable
                WebsiteScreen(
                    s, load = { repo.website(s) }, onSignedOut = ::signedOut, onBack = back,
                    tools = WebTool.forUser(s.user), onOpenTool = { nav.navigate(it.routeFor(webCompany)) },
                    selected = webCompany, onSelect = { webCompany = it },
                    onMoreTools = { nav.navigate(Routes.WebMoreTools) },
                )
            }
            composable(Routes.WebMoreTools) {
                val s = session ?: return@composable
                WebMoreToolsScreen(s, WebTool.forUser(s.user), onOpen = { nav.navigate(it.routeFor(webCompany)) }, onBack = back)
            }
            composable(Routes.WebLeads) {
                val s = session ?: return@composable
                WebLeadsScreen(s, load = { filter, q -> repo.webLeads(s, filter, q, webCompany) }, onSignedOut = ::signedOut, onBack = back) { lead ->
                    nav.navigate("web/leads/${lead.companyId}/${lead.id}")
                }
            }
            composable(Routes.WebLeadOne, arguments = idArgs) { e ->
                val s = session ?: return@composable
                val (company, id) = e.ids()
                WebLeadScreen(
                    s,
                    load = { repo.webLead(s, company, id) },
                    logContact = { body -> repo.webLeadContact(s, company, id, body) },
                    setFollowUp = { date -> repo.webLeadFollowUp(s, company, id, date) },
                    setStatus = { status -> repo.webLeadStatus(s, company, id, status) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                )
            }
            composable(Routes.WebForms) {
                val s = session ?: return@composable
                WebFormsScreen(
                    s,
                    load = { status -> repo.webForms(s, status, webCompany) },
                    setStatus = { f, status, note -> repo.webFormStatus(s, f.companyId, f.id, status, note) },
                    convert = { f -> repo.webFormConvert(s, f.companyId, f.id) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                )
            }
            composable(Routes.WebStock) {
                val s = session ?: return@composable
                WebStockScreen(
                    s,
                    load = { repo.webStock(s, webCompany) },
                    findProducts = { q -> repo.products(s, q, null, false).items },
                    record = { company, body -> repo.webStockRecord(s, company, body) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                )
            }
            composable(Routes.WebComments) {
                val s = session ?: return@composable
                WebCommentsScreen(
                    s,
                    load = { status -> repo.webComments(s, status, webCompany) },
                    setStatus = { c, status -> repo.webCommentStatus(s, c.companyId, c.id, status) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                )
            }
            composable(Routes.WebContent) {
                val s = session ?: return@composable
                WebContentTypesScreen(s, load = { repo.webContentTypes(s) }, onSignedOut = ::signedOut, onBack = back) { t ->
                    nav.navigate("web/content/${t.type}")
                }
            }
            composable(Routes.WebContentList, arguments = listOf(navArgument("type") { type = NavType.StringType })) { e ->
                val s = session ?: return@composable
                val type = e.argString("type").orEmpty()
                WebContentListScreen(
                    s, type,
                    loadTypes = { repo.webContentTypes(s) },
                    load = { q -> repo.webContent(s, type, q, webCompany) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                    onOpen = { company, id -> nav.navigate("web/content/$type/$company/$id") },
                    // A new item goes to the website picked on the Website page (owner 2026-12-16: the form
                    // asked "which website?" a second time); 0 = no website picked there, the form asks.
                    onAdd = { nav.navigate("web/content/$type/$webCompany/0") },
                )
            }
            composable(Routes.WebContentOne, arguments = idArgs + navArgument("type") { type = NavType.StringType }) { e ->
                val s = session ?: return@composable
                val type = e.argString("type").orEmpty()
                val (company, id) = e.ids()
                // 0/0 = a new item.
                WebContentEditScreen(
                    s, type,
                    company = company.takeIf { it > 0 },
                    id = id.takeIf { it > 0 },
                    loadTypes = { repo.webContentTypes(s) },
                    loadItem = { repo.webContentItem(s, type, company, id) },
                    save = { cid, body -> repo.webContentSave(s, type, cid, id.takeIf { it > 0 }, body) },
                    picture = { cid, field, photo -> repo.webContentPicture(s, type, cid, id, field, photo) },
                    delete = { cid, typed -> repo.webContentDelete(s, type, cid, id, typed) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                    onSaved = { cid, newId ->
                        if (id <= 0 && newId > 0) nav.navigate("web/content/$type/$cid/$newId") { popUpTo(Routes.WebContentOne) { inclusive = true } }
                    },
                    inlinePicture = { cid, photo -> repo.webInlinePicture(s, type, cid, id, photo).url },
                )
            }
            composable(Routes.WebSettings) {
                val s = session ?: return@composable
                WebSettingsScreen(
                    s,
                    load = { company -> repo.webSettings(s, company) },
                    save = { company, body -> repo.webSettingsSave(s, company, body) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                    initialCompany = webCompany.takeIf { it > 0 },
                )
            }
            composable(Routes.WebSheets) {
                val s = session ?: return@composable
                WebSheetsScreen(
                    s,
                    load = { repo.webSheets(s, webCompany) },
                    create = { company, body -> repo.webSheetCreate(s, company, body) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                    initialCompany = webCompany.takeIf { it > 0 },
                ) { sheet -> nav.navigate("web/sheets/${sheet.companyId}/${sheet.id}") }
            }
            composable(Routes.WebSheetOne, arguments = idArgs) { e ->
                val s = session ?: return@composable
                val (company, id) = e.ids()
                WebSheetScreen(
                    s,
                    load = { repo.webSheet(s, company, id) },
                    save = { body -> repo.webSheetSave(s, company, id, body) },
                    delete = { typed -> repo.webSheetDelete(s, company, id, typed) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                )
            }
            composable(Routes.Reports) {
                val s = session ?: return@composable
                if (officeMode == OfficeMode.Staff) {
                    StaffReportsScreen(s, load = { period -> repo.salesReport(s, period) }, onSignedOut = ::signedOut, onBack = back)
                    return@composable
                }
                ReportsScreen(s, load = { period -> repo.salesReport(s, period) }, onSignedOut = ::signedOut, onBack = back)
            }
            composable(Routes.Courier) {
                val s = session ?: return@composable
                if (officeMode == OfficeMode.Staff) {
                    StaffCourierScreen(
                        s,
                        loadBookings = { st, q -> repo.courierBookings(s, st, q) },
                        onSync = { co, id -> repo.syncCourierBooking(s, co, id) },
                        onFraudCheck = { phone -> repo.fraudCheck(s, phone) },
                        loadReturns = { repo.courierReturns(s) },
                        onCompleteReturn = { co, id -> repo.completeCourierReturn(s, co, id) },
                        onSignedOut = ::signedOut,
                        onBack = back,
                    )
                    return@composable
                }
                CourierScreen(
                    s,
                    loadBookings = { st, q -> repo.courierBookings(s, st, q) },
                    onSync = { co, id -> repo.syncCourierBooking(s, co, id) },
                    onFraudCheck = { phone -> repo.fraudCheck(s, phone) },
                    loadReturns = { repo.courierReturns(s) },
                    onCompleteReturn = { co, id -> repo.completeCourierReturn(s, co, id) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                )
            }
            composable(Routes.EmailSms) {
                val s = session ?: return@composable
                if (officeMode == OfficeMode.Staff) {
                    StaffEmailSmsScreen(
                        s,
                        loadThreads = { folder, q -> repo.emailThreads(s, folder, q) },
                        onCompose = { co, box, to, sub, body -> repo.composeEmail(s, co, box, to, sub, body) },
                        loadSms = { repo.smsSummary(s) },
                        onSignedOut = ::signedOut,
                        onBack = back,
                        onOpenThread = { t -> nav.navigate("email-sms/${t.companyId}/${t.id}") },
                        onSetNotify = { co, box, on -> repo.setMailboxNotify(s, co, box, on) },
                        // Wide desktop: the picked e-mail opens beside the list (DESKTOP-WEB-PLAN.md).
                        threadPane = { t, close ->
                            EmailThreadScreen(
                                s,
                                load = { repo.emailThread(s, t.companyId, t.id) },
                                onReply = { body -> repo.replyEmail(s, t.companyId, t.id, body) },
                                onSignedOut = ::signedOut,
                                onBack = close,
                            )
                        },
                    )
                    return@composable
                }
                EmailSmsScreen(
                    s,
                    loadThreads = { folder, q -> repo.emailThreads(s, folder, q) },
                    onCompose = { co, box, to, sub, body -> repo.composeEmail(s, co, box, to, sub, body) },
                    loadSms = { repo.smsSummary(s) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                    onOpenThread = { t -> nav.navigate("email-sms/${t.companyId}/${t.id}") },
                )
            }
            // The executive's e-mail inbox (owner, 2026-12-08); a conversation opens on the same page as the staff one.
            composable(Routes.Inbox) {
                val s = session ?: return@composable
                EmailInboxScreen(
                    s,
                    loadThreads = { folder, q -> repo.emailThreads(s, folder, q) },
                    onCompose = { co, box, to, sub, html, files -> repo.composeEmailRich(s, co, box, to, sub, html, files) },
                    onSetNotify = { co, box, on -> repo.setMailboxNotify(s, co, box, on) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                    onOpenThread = { t -> nav.navigate("inbox/${t.companyId}/${t.id}") },
                    // Wide desktop: a reading pane beside the list, as in any desktop mail app.
                    threadPane = { t, close ->
                        EmailConversationScreen(
                            s,
                            load = { repo.emailThread(s, t.companyId, t.id) },
                            onReply = { html, files -> repo.replyEmailRich(s, t.companyId, t.id, html, files) },
                            onOpenAttachment = { co, f -> repo.downloadEmailAttachment(s, co, f) },
                            onSignedOut = ::signedOut,
                            onBack = close,
                            loadImports = { co -> repo.warehouseImports(s, "in_transit", "", co).items.filter { it.companyId == co } },
                            onSaveToImport = { co, pid, attId, kind -> repo.saveImportPaperFromEmail(s, co, pid, attId, kind) },
                        )
                    },
                )
            }
            composable(Routes.InboxOne, arguments = idArgs) { e ->
                val s = session ?: return@composable
                val (company, id) = e.ids()
                EmailConversationScreen(
                    s,
                    load = { repo.emailThread(s, company, id) },
                    onReply = { html, files -> repo.replyEmailRich(s, company, id, html, files) },
                    onOpenAttachment = { co, f -> repo.downloadEmailAttachment(s, co, f) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                    loadImports = { co -> repo.warehouseImports(s, "in_transit", "", co).items.filter { it.companyId == co } },
                    onSaveToImport = { co, pid, attId, kind -> repo.saveImportPaperFromEmail(s, co, pid, attId, kind) },
                )
            }
            composable(Routes.EmailThreadOne, arguments = idArgs) { e ->
                val s = session ?: return@composable
                val (company, id) = e.ids()
                EmailThreadScreen(
                    s,
                    load = { repo.emailThread(s, company, id) },
                    onReply = { body -> repo.replyEmail(s, company, id, body) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                )
            }
            composable(Routes.Resellers) {
                val s = session ?: return@composable
                if (officeMode == OfficeMode.Staff) {
                    StaffResellersScreen(
                        s,
                        loadResellers = { q -> repo.resellers(s, q) },
                        onApproveReseller = { co, id -> repo.approveReseller(s, co, id) },
                        onRejectReseller = { co, id, note -> repo.rejectReseller(s, co, id, note) },
                        loadPayouts = { repo.resellerPayouts(s) },
                        onApprovePayout = { co, id -> repo.approveResellerPayout(s, co, id) },
                        onRejectPayout = { co, id, note -> repo.rejectResellerPayout(s, co, id, note) },
                        onSignedOut = ::signedOut,
                        onBack = back,
                    )
                    return@composable
                }
                ResellersScreen(
                    s,
                    loadResellers = { q -> repo.resellers(s, q) },
                    onApproveReseller = { co, id -> repo.approveReseller(s, co, id) },
                    onRejectReseller = { co, id, note -> repo.rejectReseller(s, co, id, note) },
                    loadPayouts = { repo.resellerPayouts(s) },
                    onApprovePayout = { co, id -> repo.approveResellerPayout(s, co, id) },
                    onRejectPayout = { co, id, note -> repo.rejectResellerPayout(s, co, id, note) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                )
            }
            composable(Routes.Proposals) {
                val s = session ?: return@composable
                ProposalsScreen(
                    s,
                    load = { repo.proposals(s) },
                    accept = { row, outcome, reason -> repo.acceptProposal(s, row, outcome, reason) },
                    byHand = { row, amount -> repo.proposalByHand(s, row, amount) },
                    dismiss = { row, reason -> repo.dismissProposal(s, row, reason) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                    onSettle = { nav.navigate(Routes.Settle) },
                )
            }
            composable(Routes.Support) {
                val s = session ?: return@composable
                SupportListScreen(s, load = { repo.support(s) }, onSignedOut = ::signedOut, onBack = back) { r -> nav.navigate("support/${r.companyId}/${r.id}") }
            }
            composable(Routes.SupportOne, arguments = idArgs) { e ->
                val s = session ?: return@composable
                val (company, id) = e.ids()
                SupportThreadScreen(
                    s,
                    load = { repo.supportThread(s, company, id) },
                    reply = { body, close -> repo.replySupport(s, company, id, body, close) },
                    close = { repo.closeSupport(s, company, id) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                )
            }
            composable(Routes.Kyc) {
                val s = session ?: return@composable
                KycListScreen(s, load = { repo.kycList(s) }, onSignedOut = ::signedOut, onBack = back) { r -> nav.navigate("kyc/${r.companyId}/${r.id}") }
            }
            composable(Routes.KycOne, arguments = idArgs) { e ->
                val s = session ?: return@composable
                val (company, id) = e.ids()
                KycDetailScreen(
                    s,
                    load = { repo.kyc(s, company, id) },
                    picture = { document -> repo.kycPicture(s, company, document) },
                    approve = { repo.approveKyc(s, company, id) },
                    reject = { reason -> repo.rejectKyc(s, company, id, reason) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                )
            }
            composable(Routes.Requests) {
                val s = session ?: return@composable
                RequestsScreen(
                    s,
                    load = { repo.requests(s) },
                    approve = { row, note -> repo.approveRequest(s, row, note) },
                    reject = { row, note -> repo.rejectRequest(s, row, note) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                )
            }
            composable(Routes.Drafts) {
                val s = session ?: return@composable
                DraftsScreen(
                    s,
                    load = { repo.drafts(s) },
                    confirm = { row -> repo.confirmDraft(s, row) },
                    reject = { row, reason -> repo.rejectDraft(s, row, reason) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                )
            }
            composable(Routes.Investors) {
                val s = session ?: return@composable
                InvestorsHubScreen(
                    s,
                    load = { q -> repo.investors(s, q) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                    onOpen = { r -> nav.navigate("investors/${r.companyId}/${r.id}") },
                    onInvite = { nav.navigate(Routes.Invites) },
                    onAdd = { nav.navigate(Routes.AddInvestor) },
                    loadGroup = { company, group -> repo.group(s, company, group) },
                )
            }
            composable(Routes.AddInvestor) {
                val s = session ?: return@composable
                AddInvestorScreen(
                    s,
                    loadOptions = { repo.manageOptions(s) },
                    onSave = { form -> repo.addInvestor(s, form) },
                    onSaved = back,
                    onSignedOut = ::signedOut,
                    onBack = back,
                )
            }
            composable(Routes.InvestorOne, arguments = idArgs) { e ->
                val s = session ?: return@composable
                val (company, id) = e.ids()
                InvestorFullScreen(
                    s,
                    load = { repo.investor(s, company, id) },
                    download = { doc -> repo.downloadOfficeDocument(s, doc) },
                    onOpenKyc = { d -> nav.navigate("kyc/${d.companyId}/${d.id}") },
                    onEditNominees = { d -> nav.navigate("investors/${d.companyId}/${d.id}/nominees") },
                    onSignedOut = ::signedOut,
                    onBack = back,
                    onPlace = { d -> nav.navigate("investors/${d.companyId}/${d.id}/place") },
                )
            }
            composable(Routes.InvestorPlace, arguments = idArgs) { e ->
                val s = session ?: return@composable
                val (company, id) = e.ids()
                PlaceInvestorScreen(
                    s,
                    load = { repo.investor(s, company, id) to repo.manageOptions(s) },
                    onSave = { d, money -> repo.placeInvestor(s, d.companyId, d.id, money) },
                    onSaved = back,
                    onSignedOut = ::signedOut,
                    onBack = back,
                )
            }
            composable(Routes.InvestorNominees, arguments = idArgs) { e ->
                val s = session ?: return@composable
                val (company, id) = e.ids()
                EditNomineesScreen(
                    s,
                    load = { repo.investor(s, company, id) },
                    onSave = { d, rows -> repo.saveNominees(s, d.companyId, d.id, rows) },
                    onSaved = back,
                    onSignedOut = ::signedOut,
                    onBack = back,
                )
            }
            composable(Routes.AddProject) {
                val s = session ?: return@composable
                AddProjectScreen(
                    s,
                    loadOptions = { repo.manageOptions(s) },
                    onSave = { company, project -> repo.addProject(s, company, project) },
                    onSaved = back,
                    onSignedOut = ::signedOut,
                    onBack = back,
                )
            }
            composable(Routes.ProfitHub) {
                val s = session ?: return@composable
                ProfitHubScreen(
                    s,
                    onProposals = { nav.navigate(Routes.Proposals) },
                    onSettlements = { nav.navigate(Routes.Settlements) },
                    onBatches = { nav.navigate(Routes.Batches) },
                    onCapital = { nav.navigate(Routes.Capital) },
                    onMoney = { nav.navigate(Routes.Money) },
                    onBack = back,
                    loadGroups = { repo.groups(s) },
                    loadSettlements = { repo.settlements(s) },
                    onOpenSettlement = { r -> nav.navigate("settlements/${r.companyId}/${r.id}") },
                    onSignedOut = ::signedOut,
                    onSettle = { nav.navigate(Routes.Settle) },
                )
            }
            composable(Routes.OfficeDocuments) {
                val s = session ?: return@composable
                DocumentsScreen(s, load = { repo.officeDocuments(s) }, download = { doc -> repo.downloadOfficeDocument(s, doc) }, onSignedOut = ::signedOut, onBack = back, searchable = true)
            }
            // O22 Investor groups (owner, 2026-12-08).
            composable("${Routes.Groups}?status={status}", arguments = statusArg) { e ->
                val s = session ?: return@composable
                GroupsScreen(s, load = { repo.groups(s) }, onSignedOut = ::signedOut, onBack = back, initialStatus = e.argString("status")) { g -> nav.navigate("groups/${g.companyId}/${g.id}") }
            }
            composable(Routes.GroupOne, arguments = idArgs) { e ->
                val s = session ?: return@composable
                val (company, id) = e.ids()
                GroupDetailScreen(
                    s,
                    load = { repo.group(s, company, id) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                    onOpenProject = { c, p -> nav.navigate("projects/$c/$p") },
                    onOpenInvestor = { c, i -> nav.navigate("investors/$c/$i") },
                )
            }
            composable("${Routes.Projects}?status={status}", arguments = statusArg) { e ->
                val s = session ?: return@composable
                ProjectsScreen(s, load = { repo.projects(s) }, onSignedOut = ::signedOut, onBack = back, onAdd = { nav.navigate(Routes.AddProject) }, initialStatus = e.argString("status")) { p -> nav.navigate("projects/${p.companyId}/${p.id}") }
            }
            composable(Routes.ProjectOne, arguments = idArgs) { e ->
                val s = session ?: return@composable
                val (company, id) = e.ids()
                ProjectFullScreen(
                    s,
                    load = { repo.project(s, company, id) },
                    download = { doc -> repo.downloadOfficeDocument(s, doc) },
                    onOpenInvestor = { c, i -> nav.navigate("investors/$c/$i") },
                    onWriteUpdate = { project -> nav.navigate("${Routes.Updates}/write/$project") },
                    onSignedOut = ::signedOut,
                    onBack = back,
                    onOpenGroup = { c, g -> nav.navigate("groups/$c/$g") },
                    onTrash = { p, name -> repo.trashProject(s, p.companyId, p.id, name) },
                )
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
                    InvestorNotificationsScreen(s, load = { repo.notifications(s).also { list -> unread = list.count { !it.read } } }, onSignedOut = ::signedOut, onBack = back)
                    return@composable
                }
                // A notification's page (CEO-008); taps mark it read and keep the bar's badge right (CEO-030).
                val openNotification: (NotificationRow) -> Unit = { n ->
                    when (n.target) {
                        "approvals" -> nav.goTab(Routes.OfficeWork, tabs.first().route)
                        "proposals" -> nav.navigate(Routes.Proposals)
                        "warehouse" -> nav.navigate(Routes.Warehouse)
                        "courier" -> nav.navigate(Routes.Courier)
                    }
                }
                if (officeMode == OfficeMode.Staff) {
                    StaffNotificationsScreen(
                        s, load = { repo.notifications(s) }, onSignedOut = ::signedOut,
                        markRead = { id -> repo.readNotification(s, id) }, markAllRead = { repo.readAllNotifications(s) },
                        onUnreadChanged = { unread = it }, onOpen = openNotification,
                    )
                    return@composable
                }
                NotificationsScreen(
                    s, load = { repo.notifications(s) }, onSignedOut = ::signedOut, onBack = null,
                    markRead = { id -> repo.readNotification(s, id) }, markAllRead = { repo.readAllNotifications(s) },
                    onUnreadChanged = { unread = it }, onOpen = openNotification,
                )
            }
            composable(Routes.MyProjects) {
                val s = session ?: return@composable
                InvestorProjectsScreen(
                    s, load = { repo.myProjects(s) }, onSignedOut = ::signedOut, onDest = { nav.openInvestor(it) },
                    onAsk = { p -> nav.navigate("${Routes.MySupportNew}?project=${p.companyId}:${p.id}") },
                ) { p ->
                    nav.navigate("my-projects/${p.companyId}/${p.id}/${uriEncode(p.currency)}")
                }
            }
            composable(Routes.MyProjectOne, arguments = idArgs + navArgument("currency") { type = NavType.StringType }) { e ->
                val s = session ?: return@composable
                val (company, id) = e.ids()
                val currency = e.argString("currency") ?: "BDT"
                InvestorProjectDetailScreen(s, currency, load = { repo.myProject(s, company, id) }, onSignedOut = ::signedOut, onBack = back)
            }
            composable(Routes.Payouts) {
                val s = session ?: return@composable
                InvestorPayoutsScreen(s, load = { repo.payouts(s) }, onSignedOut = ::signedOut, onBack = back)
            }
            composable(Routes.MySupport) {
                val s = session ?: return@composable
                MySupportScreen(
                    s,
                    load = { repo.mySupport(s) },
                    onOpen = { t -> nav.navigate(Routes.mySupportThread(t.companyId, t.id)) },
                    onNew = { nav.navigate(Routes.MySupportNew) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                )
            }
            composable("${Routes.MySupportNew}?project={project}", arguments = listOf(navArgument("project") { type = NavType.StringType; nullable = true; defaultValue = null })) { e ->
                val s = session ?: return@composable
                NewQuestionScreen(
                    s,
                    preset = e.argString("project"),
                    load = { repo.mySupport(s) },
                    onSend = { body -> repo.askSupport(s, body) },
                    onSent = { nav.popBackStack() },
                    onSignedOut = ::signedOut,
                    onBack = back,
                )
            }
            composable(Routes.MySupportThread) { entry ->
                val s = session ?: return@composable
                val company = entry.argString("company")?.toLongOrNull() ?: return@composable
                val id = entry.argString("id")?.toLongOrNull() ?: return@composable
                SupportThreadScreen(
                    s,
                    load = { repo.mySupportThread(s, company, id) },
                    reply = { text, _ -> repo.replyMySupport(s, company, id, text) },
                    close = { null },
                    onSignedOut = ::signedOut,
                    onBack = back,
                    investorSide = true,
                )
            }
            composable(Routes.MyAccount) {
                val s = session ?: return@composable
                MyAccountScreen(s, load = { repo.myAccount(s) }, onAddPayment = { nav.navigate(Routes.AddPayment) }, onKyc = { nav.navigate(Routes.MyKyc) }, onAgreements = { nav.navigate(Routes.MyAgreements) }, onSignedOut = ::signedOut, onBack = back)
            }
            composable(Routes.MyKyc) {
                val s = session ?: return@composable
                MyKycScreen(s, load = { repo.myKyc(s) }, onSend = { form -> repo.sendKyc(s, form) }, onSignedOut = ::signedOut, onBack = back)
            }
            composable(Routes.MyAgreements) {
                val s = session ?: return@composable
                MyAgreementsScreen(s, load = { repo.myAgreements(s) }, onAccept = { a -> repo.acceptAgreement(s, a.companyId, a.id) }, onSignedOut = ::signedOut, onBack = back)
            }
            composable(Routes.AddPayment) {
                val s = session ?: return@composable
                AddPaymentAccountScreen(
                    s,
                    load = { repo.myAccount(s) },
                    onSend = { body -> repo.addPaymentAccount(s, body) },
                    onSent = { nav.popBackStack() },
                    onSignedOut = ::signedOut,
                    onBack = back,
                )
            }
            composable(Routes.MyFeed) {
                val s = session ?: return@composable
                MyFeedScreen(
                    s,
                    load = { repo.investorFeed(s) },
                    loadImage = { url -> repo.feedImage(s, url) },
                    onLike = { post -> repo.toggleFeedLike(s, post.companyId, post.id) },
                    onComment = { post, body -> repo.addFeedComment(s, post.companyId, post.id, body) },
                    onDeleteComment = { company, comment -> repo.deleteFeedComment(s, company, comment) },
                    onSignedOut = ::signedOut,
                    // A tab of the investor bar (owner 2026-12-15): no back arrow.
                    onBack = null,
                )
            }
            composable(Routes.MyBusinesses) {
                val s = session ?: return@composable
                MyBusinessesScreen(s, load = { repo.myBusinesses(s) }, onSignedOut = ::signedOut, onBack = back)
            }
            composable(Routes.MyRequests) {
                val s = session ?: return@composable
                MyRequestsScreen(
                    s,
                    load = { repo.myRequests(s) },
                    onCancel = { company, id -> repo.cancelRequest(s, company, id) },
                    onNew = { nav.navigate(Routes.NewRequest) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                )
            }
            composable(Routes.NewRequest) {
                val s = session ?: return@composable
                NewRequestScreen(
                    s,
                    loadOptions = { repo.requestOptions(s) },
                    onSend = { body -> repo.sendRequest(s, body) },
                    onSent = { nav.popBackStack() },
                    onSignedOut = ::signedOut,
                    onBack = back,
                )
            }
            composable(Routes.Statement) {
                val s = session ?: return@composable
                // Activity, opened from Home's menu or the transactions sheet (owner 2026-12-15: no longer a tab).
                InvestorStatementScreen(s, load = { repo.statement(s) }, onSignedOut = ::signedOut, onBack = back, unread = unread, onOpen = { nav.openInvestor(it) }, loadSummary = { repo.investorHome(s) })
            }
            composable(Routes.Documents) {
                val s = session ?: return@composable
                InvestorDocumentsScreen(s, load = { repo.documents(s) }, download = { d -> repo.downloadDocument(s, d) }, onSignedOut = ::signedOut, onBack = back)
            }
            // Warehouse (W1–W6)
            val whCompanyArg = listOf(navArgument("company") { type = NavType.LongType; defaultValue = 0L })
            fun NavBackStackEntry.whCompanyId(): Long? = argLong("company")?.takeIf { it > 0L }
            // Where the Selling pages go (owner 2026-12-24).
            fun sellingActions(s: Session) = SellingActions(
                openOrders = { f, status -> nav.navigate(Routes.warehouseSellingOrders(f, status)) },
                openCustomers = { company -> nav.navigate(Routes.warehouseSellingCustomers(company)) },
                openCustomer = { company, id -> nav.navigate("customers/$company/$id") },
                newOrder = { nav.navigate(Routes.OrderCreate) },
                openProducts = { company, period -> nav.navigate(Routes.warehouseSellingProducts(company, period)) },
                openProduct = { company, id, period -> nav.navigate(Routes.warehouseSellingProduct(company, id, period)) },
                openDues = { company -> nav.navigate(Routes.warehouseSellingDues(company)) },
                openOrder = { company, id -> nav.navigate("orders/$company/$id") },
                downloadReport = { company, type, period, format -> repo.downloadSellingReport(s, company, type, period, format) },
            )

            // CEO Accounts Center (owner 2026-12-26): no bank integration, the account is picked from a list.
            composable(Routes.Accounts) {
                val s = session ?: return@composable
                AccountsCenterScreen(
                    s,
                    load = { cId, period -> repo.accountsCenter(s, cId, period) },
                    actions = AccountsActions(
                        loadOptions = { cId -> repo.accountsOptions(s, cId) },
                        move = { cId, body -> repo.accountsMove(s, cId, body) },
                        paySupplier = { cId, body -> repo.accountsPaySupplier(s, cId, body) },
                        cost = { cId, body -> repo.accountsCost(s, cId, body) },
                        costScan = CostScanActions(
                            read = { cId, photo -> repo.costScanRead(s, cId, photo) },
                            check = { cId, id -> repo.costScan(s, cId, id) },
                            save = { cId, id, body -> repo.costScanSave(s, cId, id, body) },
                        ),
                        downloadReport = { cId, type, period, format -> repo.accountsReport(s, cId, type, period, format) },
                        openAccount = { cId, id -> nav.navigate("accounts-center/$cId/$id") },
                        // The voucher page opens for any voucher.* permission (the web Voucher page's rule).
                        openVouchers = if (s.user.isOwner || s.user.permissions.any { it == "*" || it.startsWith("voucher.") }) { { cId -> nav.navigate("accounts-vouchers/$cId") } } else null,
                        // Import money needs the purchasing view as well (OfficeAccountsImportsController).
                        openImports = if (s.user.hasPermission("purchasing.view")) { { nav.navigate(Routes.AccountsImports) } } else null,
                        // "Money came in": shown only when the server says voucher.create (can.money_in).
                        // Purchase summary: purchasing view (as Import money); the page checks the cost-price rule.
                        moneyIn = MoneyInActions(
                            customers = { cId, q -> repo.moneyInCustomers(s, cId, q) },
                            invoices = { cId, customer -> repo.moneyInInvoices(s, cId, customer) },
                            save = { cId, body -> repo.moneyIn(s, cId, body) },
                        ),
                    ),
                    onSignedOut = ::signedOut,
                    onBack = back,
                )
            }
            composable(Routes.AccountsOne, arguments = idArgs) { e ->
                val s = session ?: return@composable
                val (company, id) = e.ids()
                AccountPageScreen(s, load = { period -> repo.accountPage(s, company, id, period) }, onSignedOut = ::signedOut, onBack = back)
            }
            composable(Routes.AccountsVouchers, arguments = listOf(navArgument("company") { type = NavType.LongType })) { e ->
                val s = session ?: return@composable
                com.zamzamint.ims.ui.pages.AccountsVouchersScreen(s, repo, e.ids().first, onSignedOut = ::signedOut, onBack = back)
            }
            composable(Routes.AccountsImports) {
                val s = session ?: return@composable
                com.zamzamint.ims.ui.pages.AccountsImportsScreen(
                    s,
                    load = { cId, filter -> repo.accountsImports(s, cId, filter) },
                    onOpen = { cId, id -> nav.navigate("accounts-imports/$cId/$id") },
                    onSignedOut = ::signedOut,
                    onBack = back,
                )
            }
            composable(Routes.PurchaseSummary, arguments = whCompanyArg) { e ->
                val s = session ?: return@composable
                com.zamzamint.ims.ui.pages.PurchaseSummaryScreen(s, load = { cId, month -> repo.purchaseSummary(s, cId, month) }, onSignedOut = ::signedOut, onBack = back, initialCompanyId = e.whCompanyId())
            }
            composable(Routes.AccountsImport, arguments = idArgs) { e ->
                val s = session ?: return@composable
                val (company, id) = e.ids()
                com.zamzamint.ims.ui.pages.AccountsImportScreen(s, load = { repo.accountsImport(s, company, id) }, onSignedOut = ::signedOut, onBack = back)
            }
            composable(Routes.Warehouse) {
                val s = session ?: return@composable
                // Owner 2026-12-11: two doors, Stock and Purchasing.
                WarehouseCenterScreen(
                    s,
                    load = { cId -> repo.warehouseHome(s, cId) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                    onOpenStock = { cId -> nav.navigate(Routes.warehouseStock(cId)) },
                    onOpenPurchasing = { cId -> nav.navigate(Routes.warehousePurchasing(cId)) },
                    onOpenSelling = { cId -> nav.navigate(Routes.warehouseSelling(cId)) },
                )
            }
            // Selling of the one company chosen on the Warehouse Center (owner 2026-12-24).
            composable(Routes.WarehouseSelling, arguments = whCompanyArg) { e ->
                val s = session ?: return@composable
                val cId = e.whCompanyId() ?: return@composable
                WarehouseSellingScreen(
                    s,
                    companyId = cId,
                    load = { company, period -> repo.warehouseSelling(s, company, period) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                    actions = sellingActions(s),
                )
            }
            composable(
                Routes.WarehouseSellingProducts,
                arguments = whCompanyArg + navArgument("period") { type = NavType.StringType; nullable = true; defaultValue = null },
            ) { e ->
                val s = session ?: return@composable
                val cId = e.whCompanyId() ?: return@composable
                WarehouseSellingProductsScreen(
                    s, cId, e.argString("period") ?: "today",
                    load = { company, period, q, sort -> repo.warehouseSellingProducts(s, company, period, q, sort) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                    onOpenProduct = { company, id, period -> nav.navigate(Routes.warehouseSellingProduct(company, id, period)) },
                )
            }
            composable(
                Routes.WarehouseSellingProduct,
                arguments = whCompanyArg + listOf(
                    navArgument("id") { type = NavType.LongType; defaultValue = 0L },
                    navArgument("period") { type = NavType.StringType; nullable = true; defaultValue = null },
                ),
            ) { e ->
                val s = session ?: return@composable
                val cId = e.whCompanyId() ?: return@composable
                val pId = e.argLong("id")?.takeIf { it > 0L } ?: return@composable
                WarehouseSellingProductScreen(
                    s, cId, pId, e.argString("period") ?: "today",
                    load = { company, id, period -> repo.warehouseSellingProduct(s, company, id, period) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                    onOpenOrder = { company, id -> nav.navigate("orders/$company/$id") },
                )
            }
            composable(Routes.WarehouseSellingDues, arguments = whCompanyArg) { e ->
                val s = session ?: return@composable
                val cId = e.whCompanyId() ?: return@composable
                WarehouseSellingDuesScreen(
                    s, cId,
                    load = { company -> repo.warehouseSellingDues(s, company) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                    onOpenCustomer = { company, id -> nav.navigate("customers/$company/$id") },
                )
            }
            composable(
                Routes.WarehouseSellingOrders,
                arguments = whCompanyArg + listOf(
                    navArgument("status") { type = NavType.StringType; nullable = true; defaultValue = null },
                    navArgument("source") { type = NavType.StringType; nullable = true; defaultValue = null },
                    // -1 = any site; 0 = orders with no website.
                    navArgument("site") { type = NavType.LongType; defaultValue = -1L },
                    navArgument("period") { type = NavType.StringType; nullable = true; defaultValue = null },
                    navArgument("counted") { type = NavType.BoolType; defaultValue = false },
                ),
            ) { e ->
                val s = session ?: return@composable
                val start = OrderFilter(
                    companyId = e.whCompanyId(),
                    source = e.argString("source"),
                    site = e.arguments?.read { if (contains("site")) getLong("site") else -1L }?.takeIf { it >= 0L },
                    period = e.argString("period"),
                    counted = e.arguments?.read { if (contains("counted")) getBoolean("counted") else false } == true,
                )
                // The ✕ on the filter pill keeps the company and shows all its orders.
                var filter by remember { mutableStateOf(start) }
                val narrowed = filter.source != null || filter.period != null || filter.counted
                OrdersScreen(
                    s,
                    load = { status, q -> repo.orders(s, status, q, filter) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                    onCustomers = { filter.companyId?.let { nav.navigate(Routes.warehouseSellingCustomers(it)) } ?: nav.navigate(Routes.Customers) },
                    onNewOrder = { nav.navigate(Routes.OrderCreate) },
                    onOpenOrder = { r -> nav.navigate("orders/${r.companyId}/${r.id}") },
                    initialStatus = e.argString("status") ?: "all",
                    onClearFilter = if (narrowed) { { filter = OrderFilter(companyId = filter.companyId) } } else null,
                )
            }
            composable(Routes.WarehouseSellingCustomers, arguments = whCompanyArg) { e ->
                val s = session ?: return@composable
                val cId = e.whCompanyId()
                CustomersScreen(
                    s,
                    load = { q -> repo.customers(s, q, cId) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                    onOpenCustomer = { c -> nav.navigate("customers/${c.companyId}/${c.id}") },
                )
            }
            // Stock of the one company chosen on the Warehouse Center (owner 2026-12-13).
            composable(Routes.WarehouseStock, arguments = whCompanyArg) { e ->
                val s = session ?: return@composable
                val cId = e.whCompanyId()
                InventoryScreen(
                    s,
                    load = { wh, low, q, cat -> repo.inventoryStock(s, wh, low, q, cId, cat) },
                    onAdjust = { companyId, body -> repo.adjustStock(s, companyId, body) },
                    onTransfer = { companyId, body -> repo.transferStock(s, companyId, body) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                    onPurchases = { nav.navigate(Routes.Purchases) },
                    onSuppliers = { nav.navigate(Routes.Suppliers) },
                    fromWarehouse = true,
                    onOpenProduct = { row -> nav.navigate("products/${row.companyId}/${row.id}") },
                )
            }
            composable(Routes.WarehousePurchasing, arguments = whCompanyArg) { e ->
                val s = session ?: return@composable
                WarehousePurchasingScreen(
                    s,
                    load = { cId -> repo.warehouseHome(s, cId) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                    onCreatePurchase = { cId -> nav.navigate(Routes.warehouseImportNew(cId)) },
                    onOpenImports = { cId -> nav.navigate(Routes.warehouseImports(cId)) },
                    onOpenImport = { c, id -> nav.navigate("warehouse/imports/$c/$id") },
                    onOpenLcFiles = { cId -> nav.navigate(Routes.warehouseLcFiles(cId)) },
                    onOpenShipments = { cId -> nav.navigate(Routes.warehouseShipments(cId)) },
                    onOpenSuppliers = { cId -> nav.navigate(Routes.warehouseSuppliers(cId)) },
                    initialCompanyId = e.whCompanyId(),
                    // "ক্রয় সামারি" (owner 2027-01-02): buying prices, so with the cost-price permission.
                    onOpenPurchaseSummary = if (s.user.hasPermission("purchasing.view") && s.user.hasPermission("inventory.view_cost_price")) {
                        { cId -> nav.navigate(Routes.purchaseSummary(cId)) }
                    } else null,
                )
            }
            composable(Routes.WarehouseImports, arguments = whCompanyArg) { e ->
                val s = session ?: return@composable
                WarehouseImportsScreen(
                    s,
                    initialCompanyId = e.whCompanyId(),
                    load = { f, q, cId -> repo.warehouseImports(s, f, q, cId) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                    onCreatePurchase = { cId -> nav.navigate(Routes.warehouseImportNew(cId)) },
                    onOpenImport = { r -> nav.navigate("warehouse/imports/${r.companyId}/${r.id}") },
                )
            }
            composable(Routes.WarehouseImportNew, arguments = whCompanyArg) { e ->
                val s = session ?: return@composable
                WarehouseCreatePurchaseScreen(
                    s,
                    initialCompanyId = e.whCompanyId(),
                    loadOptions = { cId -> repo.warehouseImportCreateOptions(s, cId) },
                    onCreate = { cId, req -> repo.createWarehouseImport(s, cId, req) },
                    onCreateSupplier = { cId, req -> repo.createQuickSupplier(s, cId, req) },
                    onCreateProduct = { cId, req -> repo.createQuickProduct(s, cId, req) },
                    onCreated = { c, id ->
                        nav.popBackStack()
                        nav.navigate("warehouse/imports/$c/$id")
                    },
                    onSignedOut = ::signedOut,
                    onBack = back,
                )
            }
            composable(Routes.WarehouseImportOne, arguments = idArgs) { e ->
                val s = session ?: return@composable
                val (company, id) = e.ids()
                WarehouseImportDetailScreen(
                    s,
                    load = { repo.warehouseImport(s, company, id) },
                    onAdvance = { st, note, date, withoutCopy -> repo.advanceWarehouseImport(s, company, id, st, note, date, withoutCopy) },
                    onCorrectStep = { step, date, note -> repo.correctWarehouseImportStep(s, company, id, step, date, note) },
                    onUpdateLogistics = { req -> repo.updateWarehouseImportLogistics(s, company, id, req) },
                    onCreateLcForPurchase = { req -> repo.createWarehouseLc(s, company, req) },
                    onDownloadDoc = { type -> repo.downloadImportDocument(s, company, id, type) },
                    onChangeMode = { m -> repo.changeImportTransportMode(s, company, id, m) },
                    onSetPayment = { r -> repo.setImportPaymentTerms(s, company, id, r) },
                    onUploadPaper = { kind, name, mime, bytes, label -> repo.uploadImportPaper(s, company, id, kind, name, mime, bytes, label) },
                    onDownloadPaper = { p -> repo.downloadImportPaper(s, company, id, p) },
                    onDownloadDocx = { type -> repo.downloadImportDocument(s, company, id, type, "docx") },
                    onSavePiDetails = { req -> repo.saveImportPiDetails(s, company, id, req) },
                    onMakeBankLetter = { req -> repo.downloadBankLetter(s, company, id, req) },
                    onOpenLc = { c, lcId -> nav.navigate("warehouse/lc-files/$c/$lcId") },
                    onOpenLandedCost = { c, lcId -> nav.navigate("warehouse/lc-files/$c/$lcId/landed-cost") },
                    onSignedOut = ::signedOut,
                    onBack = back,
                )
            }
            composable(Routes.WarehouseLcFiles, arguments = whCompanyArg) { e ->
                val s = session ?: return@composable
                WarehouseLcListScreen(
                    s,
                    initialCompanyId = e.whCompanyId(),
                    load = { st, q, cId -> repo.warehouseLcFiles(s, st, q, cId) },
                    loadCreateOptions = { cId -> repo.warehouseLcCreateOptions(s, cId) },
                    onCreateLc = { cId, req -> repo.createWarehouseLc(s, cId, req) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                    onOpenLc = { r -> nav.navigate("warehouse/lc-files/${r.companyId}/${r.id}") },
                    onOpenCreatedLc = { c, lcId -> nav.navigate("warehouse/lc-files/$c/$lcId") },
                )
            }
            composable(Routes.WarehouseLcOne, arguments = idArgs) { e ->
                val s = session ?: return@composable
                val (company, id) = e.ids()
                WarehouseLcDetailScreen(
                    s,
                    load = { repo.warehouseLc(s, company, id) },
                    onUpdateLc = { req -> repo.updateWarehouseLc(s, company, id, req) },
                    onNextStage = { repo.nextWarehouseLcStage(s, company, id) },
                    onUploadAttachment = { name, mime, bytes, label -> repo.uploadLcAttachment(s, company, id, name, mime, bytes, label) },
                    onDownloadAttachment = { att -> repo.downloadLcAttachment(s, company, id, att.id, att.filename) },
                    onDownloadPaper = { doc -> repo.downloadLcPaper(s, company, id, doc) },
                    onOpenLandedCost = { c, lcId -> nav.navigate("warehouse/lc-files/$c/$lcId/landed-cost") },
                    onSignedOut = ::signedOut,
                    onBack = back,
                )
            }
            composable(Routes.WarehouseLandedCost, arguments = idArgs) { e ->
                val s = session ?: return@composable
                val (company, id) = e.ids()
                WarehouseLandedCostScreen(
                    s,
                    load = { repo.warehouseLandedCost(s, company, id) },
                    onAddLine = { req -> repo.addLandedCostLine(s, company, id, req) },
                    onDeleteLine = { lineId -> repo.deleteLandedCostLine(s, company, id, lineId) },
                    onApplyToStock = { repo.applyLandedCost(s, company, id) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                )
            }
            composable(Routes.WarehouseShipments, arguments = whCompanyArg) { e ->
                val s = session ?: return@composable
                val cId = e.whCompanyId()
                WarehouseShipmentsScreen(
                    s,
                    load = { q -> repo.warehouseShipments(s, q, cId) },
                    onUpdateShipment = { c, id, st -> repo.updateShipmentStatus(s, c, id, st) },
                    onUpdateContainer = { c, id, st -> repo.updateContainerStatus(s, c, id, st) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                )
            }
            composable(Routes.WarehouseSuppliers, arguments = whCompanyArg) { e ->
                val s = session ?: return@composable
                val cId = e.whCompanyId()
                WarehouseSuppliersScreen(
                    s,
                    load = { q -> repo.warehouseSuppliers(s, q, cId) },
                    onSignedOut = ::signedOut,
                    onBack = back,
                    onOpenSupplier = { c, id -> nav.navigate("warehouse/supplier/$c/$id") },
                )
            }
            // One supplier's account, receipts (GRN) and payments (ERP audit A6 + A9).
            composable(Routes.WarehouseSupplier, arguments = idArgs) { e ->
                val s = session ?: return@composable
                val (company, id) = e.ids()
                com.zamzamint.ims.ui.pages.WarehouseSupplierAccountScreen(s, load = { repo.warehouseSupplierAccount(s, company, id) }, onSignedOut = ::signedOut, onBack = back)
            }
            composable(Routes.Soon) { entry ->
                ComingSoonScreen(entry.argString("title").orEmpty(), onBack = { nav.popBackStack() })
            }
        }
        }
        if (askingSignOut) {
            AlertDialog(
            tone = com.zamzamint.ims.ui.components.DialogTone.Danger,
                onDismissRequest = { askingSignOut = false },
                title = { Text(stringResource(R.string.sign_out_confirm_title)) },
                text = { Text(stringResource(R.string.sign_out_confirm_body)) },
                confirmButton = { TextButton(danger = true, onClick = { askingSignOut = false; signOut() }) { Text(stringResource(R.string.sign_out)) } },
                dismissButton = { TextButton(onClick = { askingSignOut = false }) { Text(stringResource(R.string.cancel)) } },
                containerColor = Ims.Surface,
            )
        }
        // "A new version is ready" (owner 2026-12-17): over every page, in this side's window look.
        com.zamzamint.ims.ui.components.AppUpdateHost()
        if (showBar && !investor && !desktop) {
            // Approvals shows the waiting count, Notifications the unread count (CEO-030).
            val glassTabs = tabs.map { GlassTab(it.route, stringResource(it.label), it.icon, when (it.route) { Routes.OfficeWork -> pending; Routes.Notifications -> unread; else -> 0 }) }
            if (staffLook) {
                StaffPillNav(glassTabs, route, { nav.goTab(it, tabs.first().route) }, Modifier.align(Alignment.BottomCenter))
            } else if (ceoLook) {
                // Executive Command Center (owner 2026-12-14): round buttons, the dark circle slides to the active tab.
                CeoNavBar(glassTabs, route, { nav.goTab(it, tabs.first().route) }, Modifier.align(Alignment.BottomCenter))
            } else {
                GlassBottomBar(glassTabs, route, { nav.goTab(it, tabs.first().route) }, Modifier.align(Alignment.BottomCenter))
            }
        }
      }
      }
    }
    }
    }
    }
    }
    }
}

/** Where an investor-side button leads: bottom-bar pages as tabs, the rest on top. */
private fun NavHostController.openInvestor(dest: InvestorDest) = when (dest) {
    InvestorDest.Home -> goTab(Routes.Investor, Routes.Investor)
    InvestorDest.Analytics -> goTab(Routes.InvestorAnalytics, Routes.Investor)
    InvestorDest.Projects -> goTab(Routes.MyProjects, Routes.Investor)
    InvestorDest.Statement -> navigate(Routes.Statement)
    InvestorDest.Notifications -> navigate(Routes.Notifications)
    InvestorDest.NewRequest -> navigate(Routes.NewRequest)
    InvestorDest.AskQuestion -> navigate(Routes.MySupportNew)
    InvestorDest.More -> goTab(Routes.More, Routes.Investor)
    InvestorDest.Payouts -> navigate(Routes.Payouts)
    InvestorDest.Documents -> navigate(Routes.Documents)
    InvestorDest.Profile -> navigate(Routes.Profile)
    InvestorDest.Feed -> goTab(Routes.MyFeed, Routes.Investor)
    InvestorDest.Requests -> navigate(Routes.MyRequests)
    InvestorDest.Agreements -> navigate(Routes.MyAgreements)
    InvestorDest.Kyc -> navigate(Routes.MyKyc)
    InvestorDest.Support -> navigate(Routes.MySupport)
    InvestorDest.Businesses -> navigate(Routes.MyBusinesses)
    InvestorDest.Account -> navigate(Routes.MyAccount)
}

/** The new-product form; [company] > 0 = opened from one website's product list, so it is that company's. */
private fun productCreateRoute(company: Long): String =
    if (company > 0) "${Routes.ProductCreate}?company=$company" else Routes.ProductCreate

/** Switches to a tab: one copy of each tab, Home at the bottom of the stack, preserving tab state. */
/**
 * The desktop side menu (owner 2026-12-27): every item opens the first page of its section. Home goes back
 * to the home page itself; any other item replaces what is above Home. Nothing is saved or restored,
 * unlike [goTab], whose tab memory (popUpTo(home) { saveState } + restoreState) made Home reopen a page
 * opened from the side menu, and a tab reopen its own inner page. The phone's bottom bar keeps [goTab].
 */
private fun NavHostController.goSection(route: String, home: String) {
    if (currentDestination?.route == route) return
    if (route == home) {
        if (!popBackStack(home, inclusive = false)) navigate(home) { launchSingleTop = true }
        return
    }
    navigate(route) {
        popUpTo(home)
        launchSingleTop = true
    }
}

/** Whether the desktop layout is showing (set by ImsApp); [goTab] then works as [goSection]. */
private object DesktopNav { var on = false }

private fun NavHostController.goTab(route: String, home: String) {
    // On a computer a jump to a tab (side menu, a card or link on a page) opens that tab's own first page;
    // only the phone's bottom bar keeps each tab's inner page (owner report 2026-12-27).
    if (DesktopNav.on) {
        goSection(route, home)
        return
    }
    if (currentDestination?.route == route) return
    navigate(route) {
        popUpTo(home) { saveState = true }
        launchSingleTop = true
        restoreState = true
    }
}

private fun NavBackStackEntry.ids(): Pair<Long, Long> =
    (argLong("company") ?: 0L) to (argLong("id") ?: 0L)

/**
 * The desktop side menu (DESKTOP-WEB-PLAN.md): the same pages as this side's bottom bar, drawn in this
 * side's look (CEO ink + lime, Staff lime, Investor glass black), with the person at the foot.
 */
@Composable
private fun DesktopMenu(
    tabs: List<Tab>,
    investor: Boolean,
    staffLook: Boolean,
    ceoLook: Boolean,
    badges: Map<String, Int>,
    current: String?,
    expanded: Boolean,
    user: AppUser?,
    photo: androidx.compose.ui.graphics.ImageBitmap?,
    onSelect: (String) -> Unit,
    onProfile: () -> Unit,
) {
    val look = when {
        investor -> com.zamzamint.ims.ui.desktop.SideLook(
            background = Fin.White, border = Fin.Line, text = Fin.Text, muted = Fin.Muted, hover = Fin.Field,
            activeBackground = Fin.Ink, activeText = Fin.White, activeIcon = Fin.White,
            badgeBackground = Fin.Transfer, badgeText = Fin.White, logoBackground = Fin.Ink,
            font = com.zamzamint.ims.ui.theme.Urbanist,
        )
        staffLook -> com.zamzamint.ims.ui.desktop.SideLook(
            background = androidx.compose.ui.graphics.Color.White, border = com.zamzamint.ims.ui.staff.Staff.Line,
            text = com.zamzamint.ims.ui.staff.Staff.Ink, muted = com.zamzamint.ims.ui.staff.Staff.Muted,
            hover = com.zamzamint.ims.ui.staff.Staff.PageSoft,
            activeBackground = com.zamzamint.ims.ui.staff.Staff.Lime, activeText = com.zamzamint.ims.ui.staff.Staff.Ink,
            activeIcon = com.zamzamint.ims.ui.staff.Staff.Ink,
            badgeBackground = com.zamzamint.ims.ui.staff.Staff.Ink, badgeText = com.zamzamint.ims.ui.staff.Staff.Lime,
            logoBackground = com.zamzamint.ims.ui.staff.Staff.Ink,
        )
        else -> com.zamzamint.ims.ui.desktop.SideLook(
            background = Ims.Surface, border = Ims.Outline, text = Ims.Ink, muted = Ims.TextMuted, hover = Ims.SurfaceDim,
            activeBackground = Ims.Ink, activeText = androidx.compose.ui.graphics.Color.White, activeIcon = Ims.Lime,
            badgeBackground = Ims.Lime, badgeText = Ims.Ink, logoBackground = Ims.Ink,
        )
    }
    val items = if (investor) {
        investorBar.map { t -> com.zamzamint.ims.ui.desktop.SideItem(t.route, stringResource(t.label), t.icon, t.activeIcon, badges[t.route] ?: 0) }
    } else {
        tabs.map { t -> com.zamzamint.ims.ui.desktop.SideItem(t.route, stringResource(t.label), t.icon, t.icon, badges[t.route] ?: 0) }
    }
    val sideTitle = when {
        investor -> stringResource(R.string.investor_title)
        ceoLook -> stringResource(R.string.ceo_title)
        else -> null
    }
    // The side's own modules under the bar pages (the same ones its home offers, with the same permission checks).
    val modules = user?.let { desktopModules(it, ceoLook, staffLook, investor) }.orEmpty()
        .map { m -> com.zamzamint.ims.ui.desktop.SideItem(m.route, stringResource(m.label), m.icon) }
    com.zamzamint.ims.ui.desktop.DesktopSideNav(
        sections = listOf(
            com.zamzamint.ims.ui.desktop.SideSection(sideTitle, items),
            com.zamzamint.ims.ui.desktop.SideSection(null, modules),
        ),
        current = current,
        onSelect = onSelect,
        look = look,
        expanded = expanded,
        footer = if (user == null) null else {
            {
                com.zamzamint.ims.ui.desktop.SideProfile(
                    name = user.name,
                    role = when {
                        investor -> stringResource(R.string.investor_title)
                        user.isManager -> stringResource(R.string.role_manager)
                        else -> com.zamzamint.ims.ui.home.erpRoleLabel(user.erpRole, user.isOwner)
                    },
                    look = look,
                    expanded = expanded,
                    avatar = { com.zamzamint.ims.ui.components.LimeAvatar(user.name, size = 38.dp, photo = photo) },
                    onClick = onProfile,
                )
            }
        },
    )
}

/** A module link in the desktop side menu, below the bar pages. */
private class DesktopModule(val route: String, val label: org.jetbrains.compose.resources.StringResource, val icon: ImageVector)

/** Every route a desktop module link can open, so the side menu can light the open one. */
private val desktopModuleRoutes = setOf(
    Routes.Investment, Routes.Warehouse, Routes.Accounts, Routes.Website, Routes.Investors, Routes.Feed,
    Routes.Quotations, Routes.Orders, Routes.Courier, Routes.Products, Routes.Inventory, Routes.Purchases, Routes.Reports, Routes.EmailSms, Routes.Resellers,
)

/**
 * The modules the desktop side menu lists for this person: the CEO's command areas (the home tiles), or
 * the Staff modules with the same permission checks as the Staff home's module grid. Investors and
 * Managers keep only their bar pages (their home / Menu page holds the rest).
 */
private fun desktopModules(user: AppUser, ceoLook: Boolean, staffLook: Boolean, investor: Boolean): List<DesktopModule> = when {
    investor || user.isManager -> emptyList()
    ceoLook -> listOfNotNull(
        DesktopModule(Routes.Investment, R.string.tile_investment, CeoLine.Savings),
        DesktopModule(Routes.Warehouse, R.string.tile_warehouse, CeoLine.Warehouse),
        // Accounts (owner 2026-12-26) for the people the server lets open it (OfficeAccountsController::canSee()).
        DesktopModule(Routes.Accounts, R.string.acc_title, CeoLine.AccountBalance)
            .takeIf { user.hasPermission("accounts.view") || user.hasPermission("finance.dashboard") },
        DesktopModule(Routes.Website, R.string.tile_website, CeoLine.Globe),
        DesktopModule(Routes.Investors, R.string.tile_investors, CeoLine.Groups),
        DesktopModule(Routes.Feed, R.string.feed_title, CeoLine.DynamicFeed),
    )
    staffLook -> listOfNotNull(
        // Quotations first, as on the Staff home (Noor Solar, owner 2026-12-26).
        DesktopModule(Routes.Quotations, R.string.quote_tile, Icons.Outlined.Description).takeIf { user.canOpenQuotations },
        DesktopModule(Routes.Orders, R.string.erp_orders_sales, Icons.Outlined.ShoppingCart).takeIf { user.canSeeOrders() },
        DesktopModule(Routes.Courier, R.string.erp_courier, Icons.Outlined.LocalShipping).takeIf { user.hasPermission("sales.view") },
        DesktopModule(Routes.Products, R.string.erp_products, Icons.Outlined.Inventory2).takeIf { user.hasPermission("inventory.view") },
        DesktopModule(Routes.Inventory, R.string.erp_inventory, Icons.Outlined.Warehouse).takeIf { user.hasPermission("inventory.view") },
        DesktopModule(Routes.Purchases, R.string.erp_purchasing, Icons.AutoMirrored.Outlined.Assignment).takeIf { user.hasPermission("purchasing.view") },
        DesktopModule(Routes.Reports, R.string.erp_reports, Icons.Outlined.BarChart).takeIf { user.canSeeSalesReport() },
        DesktopModule(Routes.EmailSms, R.string.erp_email_sms, Icons.Outlined.Mail).takeIf { user.hasPermission("crm.view") || user.hasPermission("marketing.view") },
        DesktopModule(Routes.Resellers, R.string.erp_resellers, Icons.Outlined.Storefront).takeIf { user.hasPermission("sales.view") },
        DesktopModule(Routes.Website, R.string.tile_website, Icons.Outlined.Language).takeIf { com.zamzamint.ims.ui.pages.WebTool.forUser(user).isNotEmpty() },
    )
    else -> emptyList()
}
