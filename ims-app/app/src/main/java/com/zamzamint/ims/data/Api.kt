package com.zamzamint.ims.data

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
import kotlinx.serialization.json.Json
import kotlinx.serialization.json.JsonObject
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.MultipartBody
import okhttp3.OkHttpClient
import okhttp3.RequestBody
import okhttp3.ResponseBody
import retrofit2.Response
import retrofit2.Retrofit
import retrofit2.converter.kotlinx.serialization.asConverterFactory
import retrofit2.http.Body
import retrofit2.http.DELETE
import retrofit2.http.GET
import retrofit2.http.HTTP
import retrofit2.http.Multipart
import retrofit2.http.PATCH
import retrofit2.http.POST
import retrofit2.http.Part
import retrofit2.http.PartMap
import retrofit2.http.Path
import retrofit2.http.Query
import retrofit2.http.Streaming
import retrofit2.http.Url
import java.util.concurrent.TimeUnit

/*
 * The app's contract with the ERP: routes/api.php, prefix api/v1/app
 * (docs/mobile-app/TRD.md §2). Every figure comes from the ERP's own services,
 * never computed here. Money travels as decimal strings so no rounding happens in the app.
 */

@Serializable
enum class AppRole {
    @SerialName("office") Office,     // Owner (3D Command Center) and office staff (ERP workspace)
    @SerialName("investor") Investor,
}

@Serializable
data class CompanyRef(val id: Long, val name: String)

@Serializable
data class AppUser(
    val id: Long,
    val name: String,
    val role: AppRole,
    @SerialName("is_owner") val isOwner: Boolean = false,
    @SerialName("erp_role") val erpRole: String? = null,
    @SerialName("has_ims_access") val hasImsAccess: Boolean = true,
    val permissions: List<String> = emptyList(),
    val companies: List<CompanyRef> = emptyList(),
    /** Which side opens: "manager" (Trade-only role), "owner" or "staff"; null from servers before 2026-12-11. */
    val portal: String? = null,
) {
    /** The Manager portal (MANAGER-PORTAL-PLAN.md): a Trade-only role; [companies] are its Trade Portal companies. */
    val isManager: Boolean get() = role == AppRole.Office && portal == "manager"

    /** Whether this account may open the 3D Executive Command Center and IMS office screens. */
    val canOpenExecutive: Boolean get() = role == AppRole.Office && !isManager && (isOwner || hasImsAccess)

    fun hasPermission(permission: String): Boolean =
        isOwner || permissions.contains("*") || permissions.contains(permission)
}

// ---------------------------------------------------------------- Manager portal (Trade Home)

/** What the person may open, the same "trade.*" checks as the web Trade pages. */
@Serializable
data class TradeCan(
    val sales: Boolean = false,
    val dues: Boolean = false,
    val stock: Boolean = false,
    val purchases: Boolean = false,
    val lc: Boolean = false,
    val cashbook: Boolean = false,
)

@Serializable
data class TradeSalesCard(val total: String = "0.00", val count: Int = 0)

@Serializable
data class TradeDueRow(val name: String, val due: String)

@Serializable
data class TradeDuesCard(val total: String = "0.00", val count: Int = 0, val customers: List<TradeDueRow> = emptyList())

@Serializable
data class TradeLowRow(val name: String, val stock: String, val reorder: String)

@Serializable
data class TradeLowStockCard(val count: Int = 0, val products: List<TradeLowRow> = emptyList())

@Serializable
data class TradeLcRow(val lc: String, val supplier: String? = null, val date: String? = null, val stage: String = "")

@Serializable
data class TradeLcCard(val count: Int = 0, val files: List<TradeLcRow> = emptyList())

@Serializable
data class TradeMoneyCard(val cash: String = "0.00", val bank: String = "0.00", val total: String = "0.00", val accounts: Int = 0)

/**
 * GET office/trade/home: the web Trade Home (TradePortalHome) for one company. A card that
 * could not be built is null; [money] only when [moneyShown] (trade.cashbook).
 */
@Serializable
data class TradeHome(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String,
    val currency: String = "BDT",
    val companies: List<CompanyRef> = emptyList(),
    val greeting: String = "",
    val name: String = "",
    val can: TradeCan = TradeCan(),
    val quick: List<String> = emptyList(),
    val sales: TradeSalesCard? = null,
    val dues: TradeDuesCard? = null,
    @SerialName("low_stock") val lowStock: TradeLowStockCard? = null,
    @SerialName("open_lcs") val openLcs: TradeLcCard? = null,
    @SerialName("money_shown") val moneyShown: Boolean = false,
    val money: TradeMoneyCard? = null,
)

@Serializable
data class LoginRequest(
    val login: String,
    val password: String,
    val code: String? = null,
    @SerialName("device_name") val deviceName: String,
)

/** C6 joining with an invite link: the app only knows the link's token. */
@Serializable
data class JoinTokenRequest(val token: String)

@Serializable
data class JoinVerifyRequest(val token: String, val code: String)

@Serializable
data class JoinInfo(
    val company: String,
    val name: String? = null,
    @SerialName("contact_type") val contactType: String = "phone",
    @SerialName("contact_masked") val contactMasked: String = "",
    val phone: String? = null,
    val email: String? = null,
)

@Serializable
data class JoinProof(val proof: String)

@Serializable
data class JoinNominee(val name: String, val relation: String? = null, @SerialName("share_percent") val sharePercent: Int = 100)

@Serializable
data class JoinCompleteRequest(
    val token: String,
    val proof: String,
    val name: String,
    val phone: String,
    val email: String? = null,
    @SerialName("date_of_birth") val dateOfBirth: String,
    @SerialName("nid_number") val nidNumber: String,
    @SerialName("guardian_name") val guardianName: String? = null,
    val address: String? = null,
    val password: String,
    @SerialName("password_confirmation") val passwordConfirmation: String,
    @SerialName("device_name") val deviceName: String,
    val nominees: List<JoinNominee> = emptyList(),
)

/** The token inside an invite link such as https://host/investor/join/<token>, or a bare token. */
object JoinLink {
    fun tokenOf(text: String): String? {
        val t = text.trim()
        val after = if ("/join/" in t) t.substringAfter("/join/") else t
        val token = after.substringBefore('?').substringBefore('#').substringBefore('/').trim()
        return token.takeIf { it.length >= 20 && token.all { c -> c.isLetterOrDigit() } }
    }
}

@Serializable
data class AuthResponse(
    val token: String,
    val user: AppUser,
    val message: String? = null,
    /** LoginGate's "known device" token; sent back as X-Device-Token on the next sign-in. */
    @SerialName("device_token") val deviceToken: String? = null,
)

/** Which ways of getting a one-time code the ERP can use right now (investors only). */
@Serializable
data class CodeOptions(val sms: Boolean = false, val email: Boolean = false)

@Serializable
data class CodeSent(val message: String = "", @SerialName("valid_minutes") val validMinutes: Int = 1)

@Serializable
data class SendSignInCodeRequest(val phone: String)

@Serializable
data class SignInWithCodeRequest(val phone: String, val code: String, @SerialName("device_name") val deviceName: String)

/** [by] is "sms" (contact = phone) or "email" (contact = e-mail address). */
@Serializable
data class SendResetCodeRequest(val by: String, val contact: String)

@Serializable
data class ResetPasswordRequest(
    val by: String,
    val contact: String,
    val code: String,
    val password: String,
    @SerialName("password_confirmation") val passwordConfirmation: String,
    @SerialName("device_name") val deviceName: String,
)

/** C10: what the ERP holds about the signed-in person (read-only; changes go through the office). */
@Serializable
data class ProfileInfo(
    val name: String,
    val role: AppRole,
    @SerialName("is_owner") val isOwner: Boolean = false,
    @SerialName("erp_role") val erpRole: String? = null,
    val phone: String? = null,
    val email: String? = null,
    val username: String? = null,
    @SerialName("has_photo") val hasPhoto: Boolean = false,
)

@Serializable
data class SetUsernameRequest(val username: String?, @SerialName("current_password") val currentPassword: String)

@Serializable
data class UsernameResponse(val username: String? = null)

@Serializable
data class ProfileResponse(val profile: ProfileInfo)

@Serializable
data class ChangePasswordRequest(
    @SerialName("current_password") val currentPassword: String,
    val password: String,
    @SerialName("password_confirmation") val passwordConfirmation: String,
)

/** A new password signs every phone out; the answer carries this phone's new token. */
@Serializable
data class TokenResponse(val token: String, val message: String? = null)

// ---------------------------------------------------------------- Manager portal M2: Sales, Dues, Stock

/** "Where the money went": a cash box or bank account (OrderPayment::accountOptions()). */
@Serializable
data class TradeAccount(val id: Long, val name: String)

/** One row of the web challan list (DeliveryChallanResource::table()); status "given" / "cancelled". */
@Serializable
data class TradeChallanRow(
    val id: Long,
    @SerialName("challan_number") val number: String,
    @SerialName("buyer_name") val buyerName: String,
    val date: String? = null,
    @SerialName("date_text") val dateText: String = "",
    val total: String = "0.00",
    val due: String = "0.00",
    val status: String = "given",
)

@Serializable
data class TradeChallanList(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val currency: String = "BDT",
    val companies: List<CompanyRef> = emptyList(),
    val rows: List<TradeChallanRow> = emptyList(),
    val page: Int = 1,
    @SerialName("has_more") val hasMore: Boolean = false,
)

@Serializable
data class TradeCustomerOption(val id: Long, val name: String, val phone: String? = null, val address: String? = null)

/** An item a challan line may take from stock, with how many are left. */
@Serializable
data class TradeProductOption(val id: Long, val name: String, val unit: String? = null, val stock: Int = 0, val label: String = "")

/** GET office/trade/challans/new: the new-challan form's defaults and lists. */
@Serializable
data class TradeChallanForm(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val currency: String = "BDT",
    val companies: List<CompanyRef> = emptyList(),
    @SerialName("challan_number") val challanNumber: String = "",
    @SerialName("challan_date") val challanDate: String = "",
    @SerialName("authorised_name") val authorisedName: String? = null,
    @SerialName("authorised_designation") val authorisedDesignation: String? = null,
    @SerialName("authorised_phone") val authorisedPhone: String? = null,
    val customers: List<TradeCustomerOption> = emptyList(),
    val products: List<TradeProductOption> = emptyList(),
    val accounts: List<TradeAccount> = emptyList(),
)

@Serializable
data class TradeChallanLineBody(
    @SerialName("product_id") val productId: Long? = null,
    val description: String? = null,
    val quantity: Int? = null,
    val unit: String? = null,
    @SerialName("unit_price") val unitPrice: String? = null,
    val remarks: String? = null,
)

/** The challan form as the web sends it to DeliveryChallanService::create(). */
@Serializable
data class TradeChallanBody(
    @SerialName("challan_number") val challanNumber: String? = null,
    @SerialName("challan_date") val challanDate: String? = null,
    @SerialName("customer_id") val customerId: Long? = null,
    @SerialName("buyer_name") val buyerName: String? = null,
    @SerialName("buyer_phone") val buyerPhone: String? = null,
    @SerialName("buyer_address") val buyerAddress: String? = null,
    val items: List<TradeChallanLineBody> = emptyList(),
    @SerialName("advance_amount") val advanceAmount: String? = null,
    @SerialName("advance_date") val advanceDate: String? = null,
    @SerialName("advance_note") val advanceNote: String? = null,
    @SerialName("cash_amount") val cashAmount: String? = null,
    @SerialName("cash_date") val cashDate: String? = null,
    @SerialName("payment_account_id") val paymentAccountId: Long? = null,
    @SerialName("cheque_number") val chequeNumber: String? = null,
    @SerialName("cheque_bank") val chequeBank: String? = null,
    @SerialName("due_terms") val dueTerms: String? = null,
    @SerialName("authorised_name") val authorisedName: String? = null,
    @SerialName("authorised_designation") val authorisedDesignation: String? = null,
    @SerialName("authorised_phone") val authorisedPhone: String? = null,
    val note: String? = null,
)

/** The form's "Total price" and "Due" lines, worked out by the server. */
@Serializable
data class TradeChallanPreview(val total: String = "0.00", val due: String = "0.00")

@Serializable
data class TradeChallanItem(
    val description: String = "",
    val remarks: String? = null,
    val quantity: Int = 0,
    val unit: String? = null,
    @SerialName("unit_price") val unitPrice: String? = null,
    @SerialName("line_total") val lineTotal: String? = null,
    /** Serial numbers, only under the first line of their item. */
    val serials: String? = null,
)

/** A payment on the challan; kind "advance" or "received". */
@Serializable
data class TradeChallanPayment(val kind: String = "received", val date: String? = null, @SerialName("date_text") val dateText: String = "", val note: String? = null, val amount: String = "0.00")

@Serializable
data class TradeChallanCan(val receive: Boolean = false, val serials: Boolean = false, val cancel: Boolean = false)

@Serializable
data class TradeSerialOption(val id: Long, val label: String, val chosen: Boolean = false)

/** One challan as the web's ViewDeliveryChallan shows it, with its buttons' conditions. */
@Serializable
data class TradeChallan(
    val id: Long,
    @SerialName("company_id") val companyId: Long,
    val currency: String = "BDT",
    @SerialName("challan_number") val number: String = "",
    val date: String? = null,
    @SerialName("date_text") val dateText: String = "",
    val status: String = "given",
    @SerialName("cancelled_text") val cancelledText: String? = null,
    @SerialName("buyer_name") val buyerName: String = "",
    @SerialName("buyer_phone") val buyerPhone: String? = null,
    @SerialName("buyer_address") val buyerAddress: String? = null,
    val items: List<TradeChallanItem> = emptyList(),
    val total: String = "0.00",
    val payments: List<TradeChallanPayment> = emptyList(),
    @SerialName("paid_so_far") val paidSoFar: String = "0.00",
    @SerialName("due_now") val dueNow: String = "0.00",
    @SerialName("cheque_number") val chequeNumber: String? = null,
    @SerialName("cheque_bank") val chequeBank: String? = null,
    @SerialName("due_terms") val dueTerms: String? = null,
    @SerialName("authorised_name") val authorisedName: String? = null,
    @SerialName("authorised_designation") val authorisedDesignation: String? = null,
    @SerialName("authorised_phone") val authorisedPhone: String? = null,
    val note: String? = null,
    val can: TradeChallanCan = TradeChallanCan(),
    @SerialName("cancel_warning") val cancelWarning: String? = null,
    @SerialName("serial_options") val serialOptions: List<TradeSerialOption> = emptyList(),
    val accounts: List<TradeAccount> = emptyList(),
)

@Serializable
data class TradeChallanResponse(val message: String? = null, val challan: TradeChallan)

/** "Receive money": on a challan, or on the Dues page with [against] (a challan id or "old"). */
@Serializable
data class TradeReceiveBody(
    val amount: String,
    val date: String,
    @SerialName("account_id") val accountId: Long?,
    val note: String? = null,
    val against: String? = null,
)

@Serializable
data class TradeSerialsBody(val serials: List<Long>)

@Serializable
data class TradeCancelBody(val reason: String)

/** One buyer who owes money (DueResource). */
@Serializable
data class TradeDueLine(val id: Long, val name: String, val phone: String? = null, val due: String = "0.00")

@Serializable
data class TradeDueList(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val currency: String = "BDT",
    val companies: List<CompanyRef> = emptyList(),
    val total: String = "0.00",
    val rows: List<TradeDueLine> = emptyList(),
    val page: Int = 1,
    @SerialName("has_more") val hasMore: Boolean = false,
    val accounts: List<TradeAccount> = emptyList(),
)

@Serializable
data class TradeAgainst(val key: String, val label: String)

/** What money from one buyer can be put against (DueResource::againstOptions()). */
@Serializable
data class TradeDueOptions(val id: Long, val name: String, val due: String = "0.00", val against: List<TradeAgainst> = emptyList(), val accounts: List<TradeAccount> = emptyList())

@Serializable
data class TradeDueReceived(val message: String? = null, val due: String = "0.00")

/** One stock item (StockItemResource). */
@Serializable
data class TradeStockRow(
    val id: Long,
    val name: String,
    val stock: Int = 0,
    val unit: String = "pcs",
    @SerialName("sale_price") val salePrice: String = "0.00",
    @SerialName("cost_price") val costPrice: String = "0.00",
    @SerialName("reorder_level") val reorderLevel: Int = 0,
    val description: String? = null,
    @SerialName("is_low") val isLow: Boolean = false,
    @SerialName("can_correct") val canCorrect: Boolean = true,
)

@Serializable
data class TradeStockList(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val currency: String = "BDT",
    val companies: List<CompanyRef> = emptyList(),
    @SerialName("low_count") val lowCount: Int = 0,
    val rows: List<TradeStockRow> = emptyList(),
    val page: Int = 1,
    @SerialName("has_more") val hasMore: Boolean = false,
)

/** New item / edit item (StockItemResource::form()); [openingStock] only for a new item. */
@Serializable
data class TradeItemBody(
    val name: String,
    val unit: String,
    @SerialName("sale_price") val salePrice: String?,
    @SerialName("cost_price") val costPrice: String? = null,
    @SerialName("reorder_level") val reorderLevel: Int? = null,
    val description: String? = null,
    @SerialName("opening_stock") val openingStock: Int? = null,
)

@Serializable
data class TradeCorrectBody(val stock: Int?, val reason: String)

@Serializable
data class TradeStockSaved(val message: String? = null, val item: TradeStockRow)

// ---- Manager portal M3: Imports (Goods in + journey), LC files, Landed cost, Serial numbers.
// The detail answers are the CEO Warehouse's payloads (WarehouseImportDetail, WarehouseLcDetail,
// WarehouseLandedCost) plus the web Trade page's extras; Repository reads both from one answer.

@Serializable
data class TradeImportCounts(val waiting: Int = 0, @SerialName("on_the_way") val onTheWay: Int = 0, @SerialName("at_port") val atPort: Int = 0, val arrived: Int = 0)

/** One purchase in GET office/trade/imports (the web Goods in list, with its place on the journey). */
@Serializable
data class TradeImportRow(
    @SerialName("company_id") val companyId: Long,
    val id: Long,
    @SerialName("purchase_number") val purchaseNumber: String = "",
    @SerialName("supplier_name") val supplierName: String = "",
    val status: String = "",
    @SerialName("status_label") val statusLabel: String = "",
    @SerialName("step_index") val stepIndex: Int = 0,
    @SerialName("total_steps") val totalSteps: Int = 8,
    @SerialName("progress_percent") val progressPercent: Int = 0,
    @SerialName("lc_number") val lcNumber: String? = null,
    @SerialName("total_amount") val totalAmount: String = "0.00",
    val goods: String = "",
    @SerialName("date_text") val dateText: String = "",
    val late: Boolean = false,
    @SerialName("days_late") val daysLate: Int = 0,
    @SerialName("port_overdue") val portOverdue: Boolean = false,
    @SerialName("days_at_port") val daysAtPort: Int = 0,
)

@Serializable
data class TradeImportList(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val currency: String = "BDT",
    val companies: List<CompanyRef> = emptyList(),
    val counts: TradeImportCounts = TradeImportCounts(),
    val rows: List<TradeImportRow> = emptyList(),
    val page: Int = 1,
    @SerialName("has_more") val hasMore: Boolean = false,
)

/** What the Trade journey answer adds to WarehouseImportDetail. */
@Serializable
data class TradeImportExtra(
    val message: String? = null,
    val goods: String = "",
    @SerialName("date_text") val dateText: String = "",
    @SerialName("can_arrive") val canArrive: Boolean = false,
    @SerialName("arrive_text") val arriveText: String = "",
    @SerialName("paper_kinds") val paperKinds: List<Choice> = emptyList(),
)

data class TradeImport(val detail: WarehouseImportDetail, val extra: TradeImportExtra)

@Serializable
data class TradeSupplierOption(val id: Long, val name: String)

/** GET office/trade/imports/new: the Goods in form's lists. */
@Serializable
data class TradeGoodsInForm(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val currency: String = "BDT",
    val companies: List<CompanyRef> = emptyList(),
    @SerialName("purchase_date") val purchaseDate: String = "",
    val suppliers: List<TradeSupplierOption> = emptyList(),
    val products: List<TradeProductOption> = emptyList(),
)

@Serializable
data class TradeGoodsInLine(@SerialName("product_id") val productId: Long, val quantity: Int, @SerialName("unit_cost") val unitCost: String)

@Serializable
data class TradeGoodsInBody(
    @SerialName("supplier_id") val supplierId: Long?,
    @SerialName("purchase_date") val purchaseDate: String,
    @SerialName("lc_number") val lcNumber: String? = null,
    val arrived: Boolean = false,
    val note: String? = null,
    val items: List<TradeGoodsInLine>,
)

@Serializable
data class TradeNameBody(val name: String)

@Serializable
data class TradeSupplierAdded(val message: String? = null, val supplier: TradeSupplierOption)

@Serializable
data class TradeLcCounts(val open: Int = 0, val cleared: Int = 0, val discrepancy: Int = 0)

@Serializable
data class TradeLcList(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val currency: String = "BDT",
    val companies: List<CompanyRef> = emptyList(),
    val counts: TradeLcCounts = TradeLcCounts(),
    val stages: List<Choice> = emptyList(),
    val rows: List<WarehouseLcRow> = emptyList(),
    val page: Int = 1,
    @SerialName("has_more") val hasMore: Boolean = false,
)

/** A Business profile bank account: "Fill the account from your Business profile". */
@Serializable
data class TradeBankAccount(val label: String = "", @SerialName("account_name") val accountName: String? = null, @SerialName("account_number") val accountNumber: String? = null)

/** A purchase without an LC file, with its supplier's saved details (they fill the form). */
@Serializable
data class TradeLcPurchase(val id: Long, val label: String = "", val supplier: Map<String, String?> = emptyMap())

/** GET office/trade/lc-files/new: the web LC form's lists and its empty values. */
@Serializable
data class TradeLcForm(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val currency: String = "BDT",
    val companies: List<CompanyRef> = emptyList(),
    val purchases: List<TradeLcPurchase> = emptyList(),
    val form: JsonObject = JsonObject(emptyMap()),
    @SerialName("stage_options") val stageOptions: List<Choice> = emptyList(),
    @SerialName("doc_status_options") val docStatusOptions: List<Choice> = emptyList(),
    @SerialName("bank_accounts") val bankAccounts: List<TradeBankAccount> = emptyList(),
)

@Serializable
data class TradeFact(val label: String = "", val value: String = "")

@Serializable
data class TradeSerialRow(
    val id: Long,
    @SerialName("serial_number") val serialNumber: String = "",
    val product: String = "",
    @SerialName("lc_number") val lcNumber: String? = null,
    val sold: Boolean = false,
    val where: String = "",
)

@Serializable
data class TradeSerialItem(@SerialName("product_id") val productId: Long, val label: String = "")

@Serializable
data class TradePurchasePaper(
    val id: Long,
    val label: String? = null,
    val filename: String = "",
    @SerialName("kind_label") val kindLabel: String = "",
    @SerialName("uploaded_by") val uploadedBy: String? = null,
    @SerialName("created_at") val createdAt: String? = null,
)

/** What the Trade LC answer adds to WarehouseLcDetail (ViewLcFile's extras and the edit form). */
@Serializable
data class TradeLcExtra(
    val message: String? = null,
    val title: String = "",
    val facts: List<TradeFact> = emptyList(),
    val serials: List<TradeSerialRow> = emptyList(),
    @SerialName("serial_items") val serialItems: List<TradeSerialItem> = emptyList(),
    @SerialName("purchase_papers") val purchasePapers: List<TradePurchasePaper> = emptyList(),
    val form: JsonObject = JsonObject(emptyMap()),
    @SerialName("bank_accounts") val bankAccounts: List<TradeBankAccount> = emptyList(),
)

data class TradeLc(val detail: WarehouseLcDetail, val extra: TradeLcExtra)

@Serializable
data class TradeSerialsAddBody(@SerialName("product_id") val productId: Long, val serials: String)

@Serializable
data class TradeLandedExtra(val title: String = "", @SerialName("apply_text") val applyText: String = "")

data class TradeLandedCost(val sheet: WarehouseLandedCost, val extra: TradeLandedExtra)

@Serializable
data class TradeRateBody(@SerialName("exchange_rate") val exchangeRate: String?)

@Serializable
data class TradeSerialList(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val currency: String = "BDT",
    val companies: List<CompanyRef> = emptyList(),
    val rows: List<TradeSerialRow> = emptyList(),
    val page: Int = 1,
    @SerialName("has_more") val hasMore: Boolean = false,
)

// ---- Manager portal M4: Cash and bank accounts, Cash book, Balance sheet, Reports.

/** A kind of account (Account::MANUAL_TYPES) in the portal's words. */
@Serializable
data class TradeKind(val key: String, val label: String)

/** One cash box / bank account (MoneyAccountResource::table()), with the money in it now. */
@Serializable
data class TradeMoneyAccount(
    val id: Long,
    val name: String,
    val type: String = "cash",
    @SerialName("type_label") val typeLabel: String = "",
    @SerialName("opening_balance") val openingBalance: String = "0.00",
    val balance: String = "0.00",
    @SerialName("is_active") val isActive: Boolean = true,
    @SerialName("can_edit") val canEdit: Boolean = true,
)

@Serializable
data class TradeMoneyAccountList(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val currency: String = "BDT",
    val companies: List<CompanyRef> = emptyList(),
    val types: List<TradeKind> = emptyList(),
    val rows: List<TradeMoneyAccount> = emptyList(),
    @SerialName("can_cash_book") val canCashBook: Boolean = false,
)

/** New account / edit account (MoneyAccountResource::form()); [type] only for a new one. */
@Serializable
data class TradeMoneyAccountBody(
    val name: String,
    val type: String?,
    @SerialName("opening_balance") val openingBalance: String,
    @SerialName("is_active") val isActive: Boolean,
)

@Serializable
data class TradeMoneyAccountSaved(val message: String? = null, val account: TradeMoneyAccount)

/** A line of the day's book: what it was, for whom / from which account, in or out. */
@Serializable
data class TradeBookLine(val kind: String = "other", val label: String = "", val detail: String = "", val direction: String = "in", val amount: String = "0.00")

@Serializable
data class TradeBookAccount(val name: String, val type: String = "cash", val balance: String = "0.00")

@Serializable
data class TradeBookDay(
    val opening: String = "0.00",
    val lines: List<TradeBookLine> = emptyList(),
    @SerialName("in") val moneyIn: String = "0.00",
    @SerialName("out") val moneyOut: String = "0.00",
    val closing: String = "0.00",
    val accounts: List<TradeBookAccount> = emptyList(),
)

@Serializable
data class TradeBookKind(val key: String, val label: String, @SerialName("in") val moneyIn: String = "0.00", @SerialName("out") val moneyOut: String = "0.00")

@Serializable
data class TradeBookCost(val name: String, val amount: String = "0.00")

@Serializable
data class TradeBookDayRow(val date: String, @SerialName("date_text") val dateText: String = "", @SerialName("in") val moneyIn: String = "0.00", @SerialName("out") val moneyOut: String = "0.00")

@Serializable
data class TradeBookMonth(
    val opening: String = "0.00",
    @SerialName("in") val moneyIn: String = "0.00",
    @SerialName("out") val moneyOut: String = "0.00",
    val closing: String = "0.00",
    val kinds: List<TradeBookKind> = emptyList(),
    val costs: List<TradeBookCost> = emptyList(),
    val days: List<TradeBookDayRow> = emptyList(),
)

@Serializable
data class TradeSupplierPick(val id: Long, val label: String)

@Serializable
data class TradeCostKind(val id: Long, val name: String)

/** GET office/trade/cash-book: the web cash book (a day or a month) and its windows' lists. */
@Serializable
data class TradeCashBook(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val currency: String = "BDT",
    val companies: List<CompanyRef> = emptyList(),
    @SerialName("has_accounts") val hasAccounts: Boolean = false,
    val mode: String = "day",
    val date: String = "",
    @SerialName("date_text") val dateText: String = "",
    @SerialName("at_today") val atToday: Boolean = true,
    val prev: String? = null,
    val next: String? = null,
    @SerialName("can_receive_money") val canReceiveMoney: Boolean = false,
    @SerialName("can_accounts") val canAccounts: Boolean = false,
    val day: TradeBookDay? = null,
    val month: TradeBookMonth? = null,
    val accounts: List<TradeAccount> = emptyList(),
    val suppliers: List<TradeSupplierPick> = emptyList(),
    val categories: List<TradeCostKind> = emptyList(),
)

@Serializable
data class TradeMoveMoneyBody(
    @SerialName("from_account_id") val fromAccountId: Long?,
    @SerialName("to_account_id") val toAccountId: Long?,
    val amount: String,
    val date: String,
    val note: String?,
)

@Serializable
data class TradePaySupplierBody(
    @SerialName("supplier_id") val supplierId: Long?,
    val amount: String,
    val date: String,
    @SerialName("account_id") val accountId: Long?,
    val note: String?,
)

@Serializable
data class TradeCostBody(
    @SerialName("expense_category_id") val categoryId: Long?,
    @SerialName("new_category") val newCategory: String?,
    val amount: String,
    val date: String,
    @SerialName("account_id") val accountId: Long?,
    val note: String?,
)

/** A write that answers with the web's notice only ("Money moved", "Cost recorded"…). */
@Serializable
data class TradeDone(val message: String? = null)

/** GET office/trade/balance-sheet: today's has / owes / left, as the web page. */
@Serializable
data class TradeBalanceSheet(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val currency: String = "BDT",
    val companies: List<CompanyRef> = emptyList(),
    @SerialName("date_text") val dateText: String = "",
    val cash: String = "0.00",
    val bank: String = "0.00",
    val stock: String = "0.00",
    val receivable: String = "0.00",
    val assets: String = "0.00",
    val payable: String = "0.00",
    val net: String = "0.00",
    val note: String = "",
)

// ---- Manager portal M5: Bring in old data, Business profile (the web Trade Setup pages).

/** One card of "Bring in old data": buyers with old dues, or items with stock (the web's words). */
@Serializable
data class TradeImportKind(
    val key: String,
    val title: String,
    val note: String = "",
    val button: String = "",
    val columns: List<String> = emptyList(),
)

/** GET office/trade/import: the two cards and the file rules (types, the web's size limit). */
@Serializable
data class TradeImportPage(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val companies: List<CompanyRef> = emptyList(),
    val extensions: List<String> = emptyList(),
    @SerialName("max_kb") val maxKb: Int = 12288,
    val kinds: List<TradeImportKind> = emptyList(),
)

/** A file brought in: the web's "Done: 3 new, 1 updated." */
@Serializable
data class TradeImportDone(val message: String? = null, val created: Int = 0, val updated: Int = 0)

/** One bank account of the business profile (the web page's repeater). */
@Serializable
data class TradeProfileBank(
    @SerialName("bank_name") val bankName: String = "",
    val branch: String = "",
    @SerialName("account_name") val accountName: String = "",
    @SerialName("account_number") val accountNumber: String = "",
    @SerialName("routing_number") val routingNumber: String = "",
    @SerialName("swift_code") val swiftCode: String = "",
)

/** The business profile's fields, as the web page has them (the letterhead is its own upload). */
@Serializable
data class TradeProfileFields(
    @SerialName("registered_address") val registeredAddress: String = "",
    @SerialName("factory_address") val factoryAddress: String = "",
    val phone: String = "",
    val email: String = "",
    @SerialName("tin_number") val tinNumber: String = "",
    @SerialName("irc_number") val ircNumber: String = "",
    @SerialName("bin_number") val binNumber: String = "",
    @SerialName("challan_bin_number") val challanBinNumber: String = "",
    @SerialName("signatory_name") val signatoryName: String = "",
    @SerialName("signatory_title") val signatoryTitle: String = "",
    @SerialName("challan_terms") val challanTerms: String = "",
    @SerialName("bank_accounts") val bankAccounts: List<TradeProfileBank> = emptyList(),
)

/** GET office/trade/profile (and every profile write's answer). */
@Serializable
data class TradeProfile(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val companies: List<CompanyRef> = emptyList(),
    val profile: TradeProfileFields = TradeProfileFields(),
    @SerialName("has_letterhead") val hasLetterhead: Boolean = false,
    @SerialName("can_upload_letterhead") val canUploadLetterhead: Boolean = true,
    @SerialName("letterhead_max_kb") val letterheadMaxKb: Int = 12288,
    val message: String? = null,
)

/** POST office/trade/profile/{company}: every field sent, so a cleared field is cleared (no defaults to skip). */
@Serializable
data class TradeProfileBankBody(
    @SerialName("bank_name") val bankName: String,
    val branch: String,
    @SerialName("account_name") val accountName: String,
    @SerialName("account_number") val accountNumber: String,
    @SerialName("routing_number") val routingNumber: String,
    @SerialName("swift_code") val swiftCode: String,
)

@Serializable
data class TradeProfileBody(
    @SerialName("registered_address") val registeredAddress: String,
    @SerialName("factory_address") val factoryAddress: String,
    val phone: String,
    val email: String,
    @SerialName("tin_number") val tinNumber: String,
    @SerialName("irc_number") val ircNumber: String,
    @SerialName("bin_number") val binNumber: String,
    @SerialName("challan_bin_number") val challanBinNumber: String,
    @SerialName("signatory_name") val signatoryName: String,
    @SerialName("signatory_title") val signatoryTitle: String,
    @SerialName("challan_terms") val challanTerms: String,
    @SerialName("bank_accounts") val bankAccounts: List<TradeProfileBankBody>,
)

/** One of the 9 reports (TradeReportService::REPORTS); kind = day, month, range or none. */
@Serializable
data class TradeReportRef(val key: String, val title: String, val kind: String = "none")

@Serializable
data class TradeReportList(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val currency: String = "BDT",
    val companies: List<CompanyRef> = emptyList(),
    val reports: List<TradeReportRef> = emptyList(),
)

@Serializable
data class TradeReportColumn(val key: String, val label: String, val type: String = "text", val numeric: Boolean = false)

/** GET office/trade/reports/{report}: one report, every cell already written as the web writes it. */
@Serializable
data class TradeReport(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val currency: String = "BDT",
    val companies: List<CompanyRef> = emptyList(),
    val key: String,
    val title: String = "",
    val kind: String = "none",
    val from: String = "",
    val to: String = "",
    val period: String = "",
    val columns: List<TradeReportColumn> = emptyList(),
    val rows: List<List<String>> = emptyList(),
    val totals: List<String>? = null,
    val notes: List<String> = emptyList(),
)

@Serializable
data class ApiErrorBody(val error: String? = null, val message: String? = null, @SerialName("retry_after") val retryAfter: Int? = null)

@Serializable
data class TodoItem(
    val key: String,
    val label: String,
    val count: Int,
    val tone: String = "info",
    @SerialName("oldest_at") val oldestAt: String? = null,
    // Set on the per-company lines (todo_by_company); null on the summed "All" lines.
    @SerialName("company_id") val companyId: Long? = null,
    @SerialName("company_name") val companyName: String? = null,
)

/** One company's waiting lines, for the Approvals company tabs (owner 2026-12-10). Only companies with something waiting. */
@Serializable
data class TodoCompany(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String,
    val items: List<TodoItem> = emptyList(),
)

/** One alert of the business-health card (CEO-007/025): key = port_overdue, imports_late, out_of_stock, low_stock, approvals_overdue, capital_due. */
@Serializable
data class HealthAlert(val key: String, val tone: String = "amber", val count: Int = 0, val days: Int? = null)

@Serializable
data class BusinessHealth(
    val status: String = "green",
    val areas: Map<String, String> = emptyMap(),
    val alerts: List<HealthAlert> = emptyList(),
    @SerialName("port_free_days") val portFreeDays: Int = 4,
    @SerialName("approval_sla_days") val approvalSlaDays: Int = 2,
)

@Serializable
data class SalesToday(val currency: String = "BDT", val amount: String = "0.00", val orders: Int = 0)

@Serializable
data class MoneyAmount(val currency: String = "BDT", val amount: String = "0.00")

@Serializable
data class CeoHome(
    val currency: String = "BDT",
    @SerialName("investment_pool") val investmentPool: String,
    @SerialName("office_pending") val officePending: Int,
    val todo: List<TodoItem> = emptyList(),
    @SerialName("todo_by_company") val todoByCompany: List<TodoCompany> = emptyList(),
    // null until phase 3 (Warehouse / Website): the tile shows "soon".
    @SerialName("warehouse_in_stock") val warehouseInStock: Boolean? = null,
    @SerialName("warehouse_in_transit") val warehouseInTransit: Boolean? = null,
    @SerialName("website_online") val websiteOnline: Boolean? = null,
    val health: BusinessHealth? = null,
    @SerialName("sales_today") val salesToday: List<SalesToday> = emptyList(),
    val companies: Int = 1,
    // C11 company picker: every company this person may open, and the one the figures are narrowed to (null = all).
    @SerialName("company_options") val companyOptions: List<CompanyOption> = emptyList(),
    @SerialName("selected_company") val selectedCompany: Long? = null,
)

@Serializable
data class CompanyOption(val id: Long, val name: String)

@Serializable
data class CurrencyTotals(
    val currency: String,
    val invested: String,
    @SerialName("capital_at_work") val capitalAtWork: String,
    @SerialName("received_this_month") val receivedThisMonth: String,
    @SerialName("profit_paid_this_month") val profitPaidThisMonth: String,
    @SerialName("payouts_due") val payoutsDue: String,
    @SerialName("payouts_due_count") val payoutsDueCount: Int,
)

@Serializable
data class CompanyFigures(
    val id: Long,
    val name: String,
    val currency: String,
    @SerialName("capital_at_work") val capitalAtWork: String,
    @SerialName("new_investors") val newInvestors: Int,
    val waiting: Int,
)

@Serializable
data class InvestmentCenter(
    val totals: List<CurrencyTotals>,
    val companies: List<CompanyFigures>,
    @SerialName("company_options") val companyOptions: List<CompanyOption> = emptyList(),
    @SerialName("selected_company") val selectedCompany: Long? = null,
    @SerialName("running_groups") val runningGroups: Int = 0,
    @SerialName("running_projects") val runningProjects: Int = 0,
)

@Serializable
data class InvestorHome(
    val name: String = "",
    val currency: String = "BDT",
    @SerialName("capital_at_work") val capitalAtWork: String,
    @SerialName("total_invested") val totalInvested: String,
    @SerialName("profit_received") val profitReceived: String,
    @SerialName("profit_pending") val profitPending: String,
    @SerialName("paid_out") val paidOut: String,
    val active: Boolean,
    @SerialName("active_projects") val activeProjects: Int,
    val projects: Int = 0,
    /** The soonest end date among the person's open and running projects: profit is worked out after it (INV-005). */
    @SerialName("next_settlement") val nextSettlement: NextSettlement? = null,
)

@Serializable
data class NextSettlement(val project: String, @SerialName("end_date") val endDate: String)

@Serializable
data class ItemList<T>(val items: List<T> = emptyList())

@Serializable
data class PushTokenRequest(val token: String)

@Serializable
data class OkMessage(val ok: Boolean = true, val message: String? = null)

@Serializable
data class RemoveRequest(val reason: String)

// ---- Office (O3–O8) --------------------------------------------------------

@Serializable
data class InvestorRow(
    @SerialName("company_id") val companyId: Long,
    val company: String = "",
    val currency: String = "BDT",
    val id: Long,
    val name: String,
    val phone: String? = null,
    @SerialName("kyc_status") val kycStatus: String = "",
    val status: String? = null,
    @SerialName("lifetime_invested") val lifetimeInvested: String = "0",
    val groups: List<GroupTag> = emptyList(),
)

/** A group an investor is in now (O22), for the group chips on the Investors page. */
@Serializable
data class GroupTag(val id: Long, val code: String = "")

@Serializable
data class InvestorInvestment(val id: Long, val project: String? = null, val amount: String, val status: String, @SerialName("invested_at") val investedAt: String? = null)

@Serializable
data class InvestorDetail(
    @SerialName("company_id") val companyId: Long,
    val company: String = "",
    val currency: String = "BDT",
    val id: Long,
    val name: String,
    val phone: String? = null,
    val email: String? = null,
    @SerialName("kyc_status") val kycStatus: String = "",
    val status: String? = null,
    @SerialName("lifetime_invested") val lifetimeInvested: String = "0",
    @SerialName("profit_received") val profitReceived: String = "0",
    val investments: List<InvestorInvestment> = emptyList(),
    @SerialName("investor_type") val investorType: String = "individual",
    @SerialName("guardian_name") val guardianName: String? = null,
    @SerialName("date_of_birth") val dateOfBirth: String? = null,
    val address: String? = null,
    /** Masked: only the last 4 characters. */
    @SerialName("investor_id") val investorId: String? = null,
    @SerialName("kyc_submitted_at") val kycSubmittedAt: String? = null,
    @SerialName("kyc_can_open") val kycCanOpen: Boolean = false,
    val nominees: List<NomineeLine> = emptyList(),
    @SerialName("bank_accounts") val bankAccounts: Int = 0,
    @SerialName("payout_accounts") val payoutAccounts: List<PayoutAccount> = emptyList(),
    @SerialName("can_manage") val canManage: Boolean = false,
    val documents: List<DocumentRow> = emptyList(),
    @SerialName("trade_licence_number") val tradeLicenceNumber: String? = null,
    @SerialName("tin_number") val tinNumber: String? = null,
    @SerialName("representative_name") val representativeName: String? = null,
    @SerialName("representative_designation") val representativeDesignation: String? = null,
    @SerialName("representative_phone") val representativePhone: String? = null,
) {
    val isCompany: Boolean get() = investorType == "company"
}

@Serializable
data class NomineeLine(
    val name: String,
    val relation: String? = null,
    @SerialName("share_percent") val sharePercent: Double? = null,
    /** Phone, NID and address come only to people who may edit the nominees (as on the web). */
    val phone: String? = null,
    val nid: String? = null,
    val address: String? = null,
)

/** One nominee as the office types it; the whole list is saved at once (the web's "Edit nominees"). */
@Serializable
data class NomineeInput(
    val name: String,
    val relation: String? = null,
    val phone: String? = null,
    val nid: String? = null,
    val address: String? = null,
    @SerialName("share_percent") val sharePercent: Double = 100.0,
)

@Serializable
data class NomineesRequest(val nominees: List<NomineeInput>)

/** What the office's "Add investor" form sends: a person (NID, nominees) or a company (licence, TIN, representative). */
data class NewInvestor(
    val companyId: Long,
    val name: String,
    val guardianName: String,
    val dateOfBirth: String,
    val phone: String,
    val email: String,
    val nidNumber: String,
    val address: String,
    val nidPictures: List<Photo>,
    val isCompany: Boolean = false,
    val tradeLicenceNumber: String = "",
    val tinNumber: String = "",
    val representativeName: String = "",
    val representativeDesignation: String = "",
    val representativeNid: String = "",
    val representativePhone: String = "",
    val tradeLicencePictures: List<Photo> = emptyList(),
    val tinPictures: List<Photo> = emptyList(),
    val representativeNidPictures: List<Photo> = emptyList(),
    val nominees: List<NomineeInput> = emptyList(),
    /** The nominees' NID pictures (owner 2026-12-15), each with a label saying whose it is ("Rahima — NID front"). */
    val nomineeNidPictures: List<Photo> = emptyList(),
    val nomineeNidLabels: List<String> = emptyList(),
)

/** ERP → Investments → Projects → New, the fields the phone sends. */
@Serializable
data class NewProject(
    val name: String,
    @SerialName("deal_reference") val dealReference: String? = null,
    @SerialName("duration_type") val durationType: String,
    @SerialName("trade_cycle_days") val tradeCycleDays: Int? = null,
    @SerialName("start_date") val startDate: String,
    @SerialName("end_date") val endDate: String? = null,
    @SerialName("target_amount") val targetAmount: String? = null,
    @SerialName("investor_share_percent") val investorShare: String,
    @SerialName("channel_partner_share_percent") val partnerShare: String,
    @SerialName("company_share_percent") val companyShare: String,
    val status: String,
    val description: String? = null,
)

@Serializable
data class DefaultShares(val investor: String = "40", @SerialName("channel_partner") val channelPartner: String = "10", val company: String = "50")

@Serializable
data class CompanyChoices(
    val companies: List<Choice> = emptyList(),
    @SerialName("max_nominees") val maxNominees: Int = 5,
    val durations: List<Choice> = emptyList(),
    @SerialName("project_statuses") val projectStatuses: List<Choice> = emptyList(),
    @SerialName("default_shares") val defaultShares: DefaultShares = DefaultShares(),
)

@Serializable
data class ProjectRow(
    @SerialName("company_id") val companyId: Long,
    val company: String = "",
    val currency: String = "BDT",
    val id: Long,
    val code: String = "",
    val name: String,
    val status: String,
    val group: String? = null,
    val target: String? = null,
    val invested: String = "0",
    @SerialName("start_date") val startDate: String? = null,
    @SerialName("end_date") val endDate: String? = null,
)

@Serializable
data class ProjectInvestor(@SerialName("investor_id") val investorId: Long, val name: String, val amount: String, val status: String)

@Serializable
data class ProjectDetail(
    @SerialName("company_id") val companyId: Long,
    val company: String = "",
    val currency: String = "BDT",
    val id: Long,
    val code: String = "",
    val name: String,
    val status: String,
    val group: String? = null,
    val target: String? = null,
    val invested: String = "0",
    @SerialName("start_date") val startDate: String? = null,
    @SerialName("end_date") val endDate: String? = null,
    @SerialName("group_id") val groupId: Long? = null,
    val sequence: Int? = null,
    @SerialName("company_contribution") val companyContribution: String = "0",
    @SerialName("investor_share_percent") val investorSharePercent: Double = 0.0,
    @SerialName("channel_partner_share_percent") val partnerSharePercent: Double = 0.0,
    @SerialName("company_share_percent") val companySharePercent: Double = 0.0,
    val investors: List<ProjectInvestor> = emptyList(),
    @SerialName("investor_count") val investorCount: Int = 0,
    val documents: List<DocumentRow> = emptyList(),
)

@Serializable
data class MoneyRow(
    @SerialName("company_id") val companyId: Long,
    val company: String = "",
    val currency: String = "BDT",
    val kind: String,
    val id: Long,
    val investor: String,
    val into: String? = null,
    val amount: String,
    @SerialName("paid_by") val paidBy: String? = null,
    val reference: String? = null,
    @SerialName("kyc_status") val kycStatus: String = "",
    @SerialName("recorded_at") val recordedAt: String? = null,
    @SerialName("can_confirm") val canConfirm: Boolean = false,
)

// ---- Office phase 2 (O9 KYC, O14 requests, O15 new applications) -----------

@Serializable
data class KycRow(
    @SerialName("company_id") val companyId: Long,
    val company: String = "",
    val id: Long,
    val name: String,
    val phone: String? = null,
    @SerialName("kyc_status") val kycStatus: String = "",
    @SerialName("sent_at") val sentAt: String? = null,
)

@Serializable
data class KycPicture(val type: String, val label: String, val id: Long? = null)

/** One checklist line: ok = true (green), false (red) or null (check by eye). */
@Serializable
data class KycCheck(val key: String, val ok: Boolean? = null, val label: String)

@Serializable
data class KycDetail(
    @SerialName("company_id") val companyId: Long,
    val company: String = "",
    val id: Long,
    val name: String,
    val phone: String? = null,
    @SerialName("date_of_birth") val dateOfBirth: String? = null,
    val nid: String? = null,
    @SerialName("kyc_status") val kycStatus: String = "",
    val note: String? = null,
    @SerialName("sent_at") val sentAt: String? = null,
    val pictures: List<KycPicture> = emptyList(),
    val checks: List<KycCheck> = emptyList(),
    @SerialName("can_review") val canReview: Boolean = false,
)

@Serializable
data class RequestRow(
    @SerialName("company_id") val companyId: Long,
    val company: String = "",
    val currency: String = "BDT",
    val id: Long,
    val type: String,
    @SerialName("type_label") val typeLabel: String,
    val investor: String = "",
    val phone: String? = null,
    val details: String = "",
    val message: String? = null,
    val amount: String? = null,
    @SerialName("sent_at") val sentAt: String? = null,
    @SerialName("can_decide") val canDecide: Boolean = false,
    @SerialName("app_can_approve") val appCanApprove: Boolean = false,
    @SerialName("note_required") val noteRequired: Boolean = false,
)

@Serializable
data class DraftRow(
    @SerialName("company_id") val companyId: Long,
    val company: String = "",
    val currency: String = "BDT",
    val id: Long,
    val name: String? = null,
    val phone: String? = null,
    @SerialName("existing_investor") val existingInvestor: String? = null,
    @SerialName("source_label") val sourceLabel: String = "",
    @SerialName("is_application") val isApplication: Boolean = false,
    val ready: Boolean = false,
    val issues: List<String> = emptyList(),
    val notes: List<String> = emptyList(),
    val target: String? = null,
    val amount: String? = null,
    @SerialName("created_at") val createdAt: String? = null,
)

@Serializable
data class NoteRequest(val note: String? = null)

@Serializable
data class ReasonRequest(val reason: String)

// ---- Office phase 2 (O10 profit proposals, O16 support messages) -----------

@Serializable
data class ProposalRow(
    @SerialName("company_id") val companyId: Long,
    val company: String = "",
    val currency: String = "BDT",
    val id: Long,
    val project: String = "",
    @SerialName("period_start") val periodStart: String? = null,
    @SerialName("period_end") val periodEnd: String? = null,
    val revenue: String = "0",
    val costs: String = "0",
    @SerialName("net_profit") val netProfit: String = "0",
    @SerialName("is_loss") val isLoss: Boolean = false,
    @SerialName("shared_products") val sharedProducts: Int = 0,
    @SerialName("can_decide") val canDecide: Boolean = false,
)

/** A choice the ERP offers, with its label in the person's language. */
@Serializable
data class Choice(val key: String, val label: String)

@Serializable
data class ProposalList(val items: List<ProposalRow> = emptyList(), val outcomes: List<Choice> = emptyList())

@Serializable
data class AcceptRequest(val outcome: String? = null, @SerialName("loss_reason") val lossReason: String? = null)

@Serializable
data class ByHandRequest(@SerialName("net_profit") val netProfit: String)

@Serializable
data class ThreadRow(
    @SerialName("company_id") val companyId: Long,
    val company: String = "",
    val id: Long,
    val subject: String = "",
    val investor: String = "",
    val phone: String? = null,
    val project: String? = null,
    val status: String = "open",
    val unread: Boolean = false,
    @SerialName("last_message_at") val lastMessageAt: String? = null,
)

@Serializable
data class SupportMessageRow(
    val id: Long,
    @SerialName("from_staff") val fromStaff: Boolean = false,
    val by: String = "",
    val body: String = "",
    @SerialName("sent_at") val sentAt: String? = null,
)

@Serializable
data class ThreadDetail(
    @SerialName("company_id") val companyId: Long,
    val company: String = "",
    val id: Long,
    val subject: String = "",
    val investor: String = "",
    val phone: String? = null,
    val project: String? = null,
    val status: String = "open",
    @SerialName("can_reply") val canReply: Boolean = false,
    @SerialName("can_close") val canClose: Boolean = false,
    val messages: List<SupportMessageRow> = emptyList(),
)

@Serializable
data class ReplyRequest(val body: String, val close: Boolean = false)

// ---- Office O22 Investor groups (read only) --------------------------------

/** One project of a group, as the timeline draws it. */
@Serializable
data class GroupProjectLine(
    val id: Long,
    val sequence: Int? = null,
    val status: String = "",
    @SerialName("start_date") val startDate: String? = null,
    @SerialName("end_date") val endDate: String? = null,
    val code: String = "",
    val invested: String = "0",
    @SerialName("company_contribution") val companyContribution: String = "0",
    val target: String? = null,
    @SerialName("settlement_status") val settlementStatus: String? = null,
)

@Serializable
data class GroupRow(
    @SerialName("company_id") val companyId: Long,
    val company: String = "",
    val currency: String = "BDT",
    val id: Long,
    val code: String = "",
    val name: String = "",
    val status: String = "open",
    @SerialName("cycle_months") val cycleMonths: Int = 2,
    @SerialName("auto_cycle") val autoCycle: Boolean = false,
    @SerialName("running_since") val runningSince: String? = null,
    @SerialName("active_members") val activeMembers: Int = 0,
    @SerialName("pending_members") val pendingMembers: Int = 0,
    @SerialName("active_deposits") val activeDeposits: String = "0",
    @SerialName("projects_count") val projectsCount: Int = 0,
    @SerialName("investor_share_percent") val investorSharePercent: Double = 0.0,
    @SerialName("channel_partner_share_percent") val partnerSharePercent: Double = 0.0,
    @SerialName("company_share_percent") val companySharePercent: Double = 0.0,
    @SerialName("current_project") val currentProject: GroupProjectLine? = null,
    val timeline: List<GroupProjectLine> = emptyList(),
)

@Serializable
data class GroupMemberLine(
    val id: Long,
    @SerialName("investor_id") val investorId: Long,
    val name: String = "",
    val phone: String? = null,
    @SerialName("kyc_status") val kycStatus: String = "",
    val amount: String = "0",
    val status: String = "active",
    @SerialName("leaves_after_sequence") val leavesAfterSequence: Int? = null,
    @SerialName("invested_at") val investedAt: String? = null,
)

@Serializable
data class GroupDetail(
    @SerialName("company_id") val companyId: Long,
    val company: String = "",
    val currency: String = "BDT",
    val id: Long,
    val code: String = "",
    val name: String = "",
    val status: String = "open",
    @SerialName("cycle_months") val cycleMonths: Int = 2,
    @SerialName("auto_cycle") val autoCycle: Boolean = false,
    @SerialName("running_since") val runningSince: String? = null,
    @SerialName("active_members") val activeMembers: Int = 0,
    @SerialName("pending_members") val pendingMembers: Int = 0,
    @SerialName("active_deposits") val activeDeposits: String = "0",
    @SerialName("projects_count") val projectsCount: Int = 0,
    @SerialName("investor_share_percent") val investorSharePercent: Double = 0.0,
    @SerialName("channel_partner_share_percent") val partnerSharePercent: Double = 0.0,
    @SerialName("company_share_percent") val companySharePercent: Double = 0.0,
    @SerialName("current_project") val currentProject: GroupProjectLine? = null,
    val notes: String? = null,
    @SerialName("opened_on") val openedOn: String? = null,
    @SerialName("closed_on") val closedOn: String? = null,
    @SerialName("close_reason") val closeReason: String? = null,
    @SerialName("cycle_note") val cycleNote: String? = null,
    val projects: List<GroupProjectLine> = emptyList(),
    val members: List<GroupMemberLine> = emptyList(),
)

// ---- Office phase 2 (O11 settlements, O12 capital returns, O13 payout batches)

@Serializable
data class SettlementRow(
    @SerialName("company_id") val companyId: Long,
    val company: String = "",
    val currency: String = "BDT",
    val id: Long,
    val project: String = "",
    @SerialName("project_code") val projectCode: String? = null,
    @SerialName("net_profit") val netProfit: String = "0",
    @SerialName("investor_pool") val investorPool: String = "0",
    @SerialName("company_net") val companyNet: String = "0",
    @SerialName("outcome_label") val outcomeLabel: String = "",
    @SerialName("is_loss") val isLoss: Boolean = false,
    @SerialName("by_hand") val byHand: Boolean = false,
    val status: String = "draft",
    @SerialName("status_label") val statusLabel: String = "",
    @SerialName("settled_at") val settledAt: String? = null,
    @SerialName("pending_payouts") val pendingPayouts: Int = 0,
    @SerialName("group_id") val groupId: Long? = null,
)

@Serializable
data class SettlementPayoutRow(
    val id: Long,
    val investor: String = "",
    @SerialName("investment_amount") val investmentAmount: String = "0",
    @SerialName("profit_share") val profitShare: String = "0",
    @SerialName("capital_loss") val capitalLoss: String = "0",
    @SerialName("total_payout") val totalPayout: String = "0",
    val status: String = "pending",
    @SerialName("paid_at") val paidAt: String? = null,
    @SerialName("in_batch") val inBatch: String? = null,
    @SerialName("can_mark_paid") val canMarkPaid: Boolean = false,
)

@Serializable
data class SettlementDetail(
    @SerialName("company_id") val companyId: Long,
    val company: String = "",
    val currency: String = "BDT",
    val id: Long,
    val project: String = "",
    @SerialName("project_code") val projectCode: String? = null,
    @SerialName("net_profit") val netProfit: String = "0",
    @SerialName("investor_pool") val investorPool: String = "0",
    @SerialName("company_net") val companyNet: String = "0",
    @SerialName("outcome_label") val outcomeLabel: String = "",
    @SerialName("is_loss") val isLoss: Boolean = false,
    @SerialName("by_hand") val byHand: Boolean = false,
    val status: String = "draft",
    @SerialName("status_label") val statusLabel: String = "",
    @SerialName("settled_at") val settledAt: String? = null,
    @SerialName("total_revenue") val totalRevenue: String = "0",
    @SerialName("total_cost") val totalCost: String = "0",
    @SerialName("channel_partner_amount") val channelPartnerAmount: String = "0",
    @SerialName("loss_reason") val lossReason: String? = null,
    @SerialName("can_confirm") val canConfirm: Boolean = false,
    val payouts: List<SettlementPayoutRow> = emptyList(),
    @SerialName("project_id") val projectId: Long = 0,
)

// ---- Settling a finished project from the phone (owner 2026-12-11) --------
// The web's three steps: profit share report, share profit, settle many. Every figure is the server's.

@Serializable
data class FinishedProjectRow(
    @SerialName("company_id") val companyId: Long,
    val company: String = "",
    val currency: String = "BDT",
    val id: Long,
    val code: String = "",
    val name: String = "",
    val status: String = "",
    val group: String? = null,
    @SerialName("group_id") val groupId: Long? = null,
    val sequence: Int? = null,
    val invested: String = "0",
    @SerialName("investor_share_percent") val investorSharePercent: Double = 0.0,
    @SerialName("start_date") val startDate: String? = null,
    @SerialName("end_date") val endDate: String? = null,
    @SerialName("has_report") val hasReport: Boolean = false,
    @SerialName("report_net") val reportNet: String? = null,
    @SerialName("rate_per_lac") val ratePerLac: Int? = null,
    @SerialName("can_report") val canReport: Boolean = false,
    @SerialName("can_share") val canShare: Boolean = false,
    @SerialName("can_settle_many") val canSettleMany: Boolean = false,
)

@Serializable
data class FinishedProjects(
    @SerialName("can_settle") val canSettle: Boolean = false,
    val items: List<FinishedProjectRow> = emptyList(),
)

/** One line of a report list: what it was and its amount (a decimal string). */
@Serializable
data class ReportItem(val label: String = "", val amount: String = "")

@Serializable
data class ProfitReportInput(
    @SerialName("machine_name") val machineName: String? = null,
    @SerialName("purchase_items") val purchaseItems: List<ReportItem> = emptyList(),
    @SerialName("selling_amount") val sellingAmount: String = "",
    @SerialName("local_items") val localItems: List<ReportItem> = emptyList(),
)

@Serializable
data class ReportFigures(
    @SerialName("purchase_total") val purchaseTotal: String = "0",
    val selling: String = "0",
    val gross: String = "0",
    @SerialName("gross_percent") val grossPercent: Double = 0.0,
    @SerialName("local_total") val localTotal: String = "0",
    val net: String = "0",
    @SerialName("net_percent") val netPercent: Double = 0.0,
    val loss: String = "0",
    @SerialName("investor_percent") val investorPercent: Double = 0.0,
    val pool: String = "0",
    @SerialName("pool_percent") val poolPercent: Double = 0.0,
    @SerialName("cycle_days") val cycleDays: Int = 60,
    @SerialName("yearly_percent") val yearlyPercent: Double = 0.0,
    @SerialName("rate_per_lac") val ratePerLac: Int = 0,
)

@Serializable
data class ReportLine(
    @SerialName("investor_id") val investorId: Long = 0,
    val name: String = "",
    val amount: String = "0",
    val lakhs: Double = 0.0,
    val profit: String = "0",
)

@Serializable
data class ProfitReportDetail(
    @SerialName("company_id") val companyId: Long,
    val company: String = "",
    val currency: String = "BDT",
    val id: Long,
    val code: String = "",
    val name: String = "",
    val group: String? = null,
    val invested: String = "0",
    @SerialName("investor_share_percent") val investorSharePercent: Double = 0.0,
    @SerialName("start_date") val startDate: String? = null,
    @SerialName("end_date") val endDate: String? = null,
    val settled: Boolean = false,
    @SerialName("can_edit") val canEdit: Boolean = false,
    @SerialName("can_share") val canShare: Boolean = false,
    val report: ProfitReportInput? = null,
    val figures: ReportFigures? = null,
    val lines: List<ReportLine> = emptyList(),
)

@Serializable
data class FiguresReply(val ok: Boolean = true, val figures: ReportFigures = ReportFigures(), val lines: List<ReportLine> = emptyList())

@Serializable
data class ShareRequest(@SerialName("settled_on") val settledOn: String)

/** "Share profit" from the confirm page (owner 2026-12-13): the report as corrected there, saved and shared in one step. */
@Serializable
data class ShareWithReportRequest(
    @SerialName("settled_on") val settledOn: String,
    @SerialName("machine_name") val machineName: String? = null,
    @SerialName("purchase_items") val purchaseItems: List<ReportItem> = emptyList(),
    @SerialName("selling_amount") val sellingAmount: String = "",
    @SerialName("local_items") val localItems: List<ReportItem> = emptyList(),
)

@Serializable
data class ShareReply(val ok: Boolean = true, val message: String? = null, @SerialName("settlement_id") val settlementId: Long? = null)

@Serializable
data class SettleManyRequest(@SerialName("project_ids") val projectIds: List<Long>, val confirm: Boolean)

@Serializable
data class SettleManyReply(val ok: Boolean = true, val message: String? = null, @SerialName("settlement_ids") val settlementIds: List<Long> = emptyList())

@Serializable
data class CapitalDueRow(
    @SerialName("company_id") val companyId: Long,
    val company: String = "",
    val currency: String = "BDT",
    val target: String,
    val investor: String = "",
    val place: String? = null,
    val outstanding: String = "0",
    @SerialName("maturity_date") val maturityDate: String = "",
    val overdue: Boolean = false,
)

@Serializable
data class CapitalPaidRow(
    @SerialName("company_id") val companyId: Long,
    val company: String = "",
    val currency: String = "BDT",
    val id: Long,
    val investor: String = "",
    val amount: String = "0",
    @SerialName("returned_on") val returnedOn: String? = null,
    val method: String? = null,
    val reference: String? = null,
    val status: String = "paid",
    @SerialName("void_reason") val voidReason: String? = null,
    @SerialName("has_proof") val hasProof: Boolean = false,
    @SerialName("can_void") val canVoid: Boolean = false,
)

@Serializable
data class MoneyAccount(@SerialName("company_id") val companyId: Long, val id: Long, val name: String)

@Serializable
data class CapitalReturns(
    @SerialName("can_pay") val canPay: Boolean = false,
    val due: List<CapitalDueRow> = emptyList(),
    val paid: List<CapitalPaidRow> = emptyList(),
    val accounts: List<MoneyAccount> = emptyList(),
    val methods: List<Choice> = emptyList(),
)

/** What the "Pay back capital" form sends (the proof file goes as its own part). */
data class PayBack(
    val target: String,
    val amount: String,
    val returnedOn: String,
    val accountId: Long,
    val method: String,
    val reference: String,
    val note: String,
    val proof: ByteArray? = null,
    val proofType: String? = null,
)

@Serializable
data class BatchRow(
    @SerialName("company_id") val companyId: Long,
    val company: String = "",
    val currency: String = "BDT",
    val id: Long,
    val label: String = "",
    val status: String = "draft",
    @SerialName("status_label") val statusLabel: String = "",
    val live: Boolean = false,
    @SerialName("item_count") val itemCount: Int = 0,
    val total: String = "0",
    @SerialName("payout_date") val payoutDate: String? = null,
    @SerialName("made_by") val madeBy: String? = null,
    @SerialName("approved_by") val approvedBy: String? = null,
)

@Serializable
data class BatchItemRow(
    val id: Long,
    val payee: String = "",
    val kind: String = "",
    val project: String? = null,
    val account: String = "",
    val amount: String = "0",
    val status: String = "pending",
    @SerialName("status_label") val statusLabel: String = "",
    @SerialName("failure_reason") val failureReason: String? = null,
    @SerialName("can_mark_failed") val canMarkFailed: Boolean = false,
)

@Serializable
data class BatchDetail(
    @SerialName("company_id") val companyId: Long,
    val company: String = "",
    val currency: String = "BDT",
    val id: Long,
    val label: String = "",
    val status: String = "draft",
    @SerialName("status_label") val statusLabel: String = "",
    val live: Boolean = false,
    @SerialName("item_count") val itemCount: Int = 0,
    val total: String = "0",
    @SerialName("payout_date") val payoutDate: String? = null,
    @SerialName("made_by") val madeBy: String? = null,
    @SerialName("approved_by") val approvedBy: String? = null,
    val notes: String? = null,
    @SerialName("can_approve") val canApprove: Boolean = false,
    @SerialName("made_by_you") val madeByYou: Boolean = false,
    @SerialName("can_complete") val canComplete: Boolean = false,
    @SerialName("can_cancel") val canCancel: Boolean = false,
    val items: List<BatchItemRow> = emptyList(),
)

@Serializable
data class CompleteBatchRequest(@SerialName("bank_reference") val bankReference: String, @SerialName("paid_on") val paidOn: String)

// ---- Office phase 2 (O17 project updates and feed, O18 invites, O19 all companies)

@Serializable
data class UpdateRow(
    @SerialName("company_id") val companyId: Long,
    val company: String = "",
    val id: Long,
    val project: String = "",
    val title: String = "",
    val body: String? = null,
    @SerialName("video_url") val videoUrl: String? = null,
    val visible: Boolean = false,
    val photos: Int = 0,
    @SerialName("written_on") val writtenOn: String? = null,
)

@Serializable
data class ProjectChoice(@SerialName("company_id") val companyId: Long, val id: Long, val name: String)

@Serializable
data class UpdateList(
    val items: List<UpdateRow> = emptyList(),
    val projects: List<ProjectChoice> = emptyList(),
    @SerialName("max_photos") val maxPhotos: Int = 12,
)

@Serializable
data class FeedRow(
    @SerialName("company_id") val companyId: Long,
    val company: String = "",
    val id: Long,
    val kind: String = "post",
    val title: String? = null,
    val body: String = "",
    val pinned: Boolean = false,
    val seen: Int = 0,
    val likes: Int = 0,
    val comments: Int = 0,
    @SerialName("posted_on") val postedOn: String? = null,
)

/** A company a post can go to, with its logo, for the "Post as" switch (owner 2026-12-15). */
@Serializable
data class FeedCompany(
    val id: Long,
    val name: String = "",
    @SerialName("logo_url") val logoUrl: String? = null,
    /** How many investors read this company's feed (null = an older server that does not say). */
    val investors: Int? = null,
)

@Serializable
data class FeedList(
    @SerialName("can_write") val canWrite: Boolean = false,
    val companies: List<FeedCompany> = emptyList(),
    val items: List<FeedRow> = emptyList(),
    val kinds: List<Choice> = emptyList(),
    @SerialName("max_images") val maxImages: Int = 6,
)

/** A picture picked or taken on the phone, read into memory only when the form is sent. */
class Photo(val bytes: ByteArray, val type: String)

/** What the "Write an update" form sends. */
data class NewUpdate(val projectId: Long, val title: String, val body: String, val videoUrl: String, val visible: Boolean, val photos: List<Photo> = emptyList())

/** What the "Write a post" form sends. */
data class NewPost(val kind: String, val title: String, val body: String, val linkUrl: String, val pinned: Boolean, val comments: Boolean, val images: List<Photo> = emptyList())

@Serializable
data class InviteRow(
    @SerialName("company_id") val companyId: Long,
    val company: String = "",
    val id: Long,
    val contact: String = "",
    @SerialName("contact_type") val contactType: String = "phone",
    val name: String? = null,
    val status: String = "waiting",
    @SerialName("status_label") val statusLabel: String = "",
    @SerialName("works_until") val worksUntil: String? = null,
    @SerialName("sent_by") val sentBy: String? = null,
    @SerialName("sent_at") val sentAt: String? = null,
    @SerialName("can_cancel") val canCancel: Boolean = false,
)

@Serializable
data class InviteCompany(
    @SerialName("company_id") val companyId: Long,
    val company: String = "",
    @SerialName("ims_live") val imsLive: Boolean = false,
    @SerialName("joining_on") val joiningOn: Boolean = false,
)

@Serializable
data class InviteList(
    val items: List<InviteRow> = emptyList(),
    val companies: List<InviteCompany> = emptyList(),
    @SerialName("valid_days") val validDays: Int = 14,
)

@Serializable
data class InviteRequest(val contact: String, val name: String? = null)

@Serializable
data class InviteMade(
    val ok: Boolean = true,
    val message: String? = null,
    val sent: Boolean = false,
    val link: String = "",
    val company: String = "",
    @SerialName("valid_days") val validDays: Int = 14,
)

@Serializable
data class WaitingLine(val key: String, val label: String = "", val count: Int = 0, val tone: String = "")

@Serializable
data class CompanyProject(val id: Long, val name: String = "", val status: String = "", val invested: String = "0")

@Serializable
data class CompanyBoard(
    @SerialName("company_id") val companyId: Long,
    val company: String = "",
    val currency: String = "BDT",
    val invested: String = "0",
    @SerialName("capital_at_work") val capitalAtWork: String = "0",
    @SerialName("received_this_month") val receivedThisMonth: String = "0",
    @SerialName("profit_paid_this_month") val profitPaidThisMonth: String = "0",
    @SerialName("payouts_due") val payoutsDue: String = "0",
    @SerialName("payouts_due_count") val payoutsDueCount: Int = 0,
    @SerialName("new_investors") val newInvestors: Int = 0,
    val waiting: List<WaitingLine> = emptyList(),
    val projects: List<CompanyProject> = emptyList(),
)

@Serializable
data class NotificationRow(val id: String, val title: String = "", val body: String = "", val read: Boolean = false, @SerialName("created_at") val createdAt: String? = null, val target: String? = null, @SerialName("company_id") val companyId: Long? = null)

/** An investor's payout account, number masked to the last 4 digits (CEO-023). */
@Serializable
data class PayoutAccount(val type: String = "bank", val provider: String = "", @SerialName("account_name") val accountName: String? = null, @SerialName("number_masked") val numberMasked: String? = null, val status: String = "", @SerialName("is_default") val isDefault: Boolean = false)

// ---- Investor (I2–I6) -------------------------------------------------------

@Serializable
data class MyProject(
    val id: Long,
    @SerialName("company_id") val companyId: Long,
    val company: String = "",
    val code: String = "",
    val name: String,
    val status: String,
    val currency: String = "BDT",
    @SerialName("start_date") val startDate: String? = null,
    @SerialName("end_date") val endDate: String? = null,
    /** "<company id>:<project id>", matches StatementLine.projectKey / PayoutRow.projectKey. */
    val key: String? = null,
    @SerialName("my_capital") val myCapital: String? = null,
    @SerialName("my_profit") val myProfit: String? = null,
)

@Serializable
data class ProjectPlan(
    val code: String = "",
    val name: String,
    val description: String? = null,
    val status: String,
    @SerialName("start_date") val startDate: String? = null,
    @SerialName("end_date") val endDate: String? = null,
    @SerialName("target_amount") val targetAmount: String? = null,
)

@Serializable
data class ProjectUpdateRow(val id: Long, val title: String, val body: String? = null, @SerialName("published_at") val publishedAt: String? = null)

@Serializable
data class MilestoneRow(val title: String, @SerialName("due_on") val dueOn: String? = null, @SerialName("done_on") val doneOn: String? = null, val done: Boolean = false)

@Serializable
data class ProjectFigures(
    val estimated: Boolean = true,
    @SerialName("my_capital") val myCapital: String,
    @SerialName("my_share") val myShare: String,
    val revenue: String,
    @SerialName("net_profit") val netProfit: String,
    @SerialName("investor_share_percent") val investorSharePercent: Double = 0.0,
    @SerialName("investor_pool") val investorPool: String? = null,
    @SerialName("my_capital_percent") val myCapitalPercent: Double = 0.0,
    @SerialName("units_sold") val unitsSold: Int = 0,
    @SerialName("units_in_stock") val unitsInStock: Int = 0,
)

@Serializable
data class MyProjectDetail(
    @SerialName("company_id") val companyId: Long,
    val plan: ProjectPlan,
    val follows: Boolean = false,
    val updates: List<ProjectUpdateRow> = emptyList(),
    val milestones: List<MilestoneRow> = emptyList(),
    val figures: ProjectFigures? = null,
)

@Serializable
data class PayoutRow(
    val key: String,
    val company: String = "",
    val currency: String = "BDT",
    val project: String? = null,
    @SerialName("project_key") val projectKey: String? = null,
    @SerialName("investment_amount") val investmentAmount: String = "0",
    @SerialName("profit_share_amount") val profitShare: String,
    @SerialName("principal_returned") val principalReturned: String = "0",
    @SerialName("total_payout") val totalPayout: String,
    @SerialName("payment_status") val paymentStatus: String,
    @SerialName("paid_at") val paidAt: String? = null,
    @SerialName("stays_invested") val staysInvested: Boolean = false,
    @SerialName("payment_reference") val paymentReference: String? = null,
    /** withdraw, reinvest or partial_reinvest (InvestorCycleElection::ELECTIONS), or none. */
    val election: String? = null,
)

@Serializable
data class StatementLine(
    val date: String, val type: String, val label: String, val project: String? = null, val company: String = "", val currency: String = "BDT", val amount: String,
    @SerialName("project_key") val projectKey: String? = null,
)

@Serializable
data class DocumentRow(
    @SerialName("company_id") val companyId: Long,
    val id: Long,
    val company: String = "",
    val label: String,
    val about: String = "",
    @SerialName("created_at") val createdAt: String? = null,
    // Office list only (owner 2026-12-13): whose paper it is, so each investor's papers show together.
    @SerialName("owner_type") val ownerType: String? = null,
    @SerialName("owner_id") val ownerId: Long? = null,
    @SerialName("file_type") val fileType: String? = null,
)

interface ImsApi {
    @POST("api/v1/app/auth/login")
    suspend fun login(@Body body: LoginRequest): AuthResponse

    @POST("api/v1/app/push/token")
    suspend fun pushToken(@Body body: PushTokenRequest): OkMessage

    @POST("api/v1/app/auth/logout")
    suspend fun logout()

    @POST("api/v1/app/join/info")
    suspend fun joinInfo(@Body body: JoinTokenRequest): JoinInfo

    @POST("api/v1/app/join/code/send")
    suspend fun joinSendCode(@Body body: JoinTokenRequest): OkMessage

    @POST("api/v1/app/join/code/verify")
    suspend fun joinVerify(@Body body: JoinVerifyRequest): JoinProof

    @POST("api/v1/app/join/complete")
    suspend fun joinComplete(@Body body: JoinCompleteRequest): AuthResponse

    @GET("api/v1/app/auth/code-options")
    suspend fun codeOptions(): CodeOptions

    @POST("api/v1/app/auth/code/send")
    suspend fun sendSignInCode(@Body body: SendSignInCodeRequest): CodeSent

    @POST("api/v1/app/auth/code/verify")
    suspend fun signInWithCode(@Body body: SignInWithCodeRequest): AuthResponse

    @POST("api/v1/app/auth/password/send")
    suspend fun sendResetCode(@Body body: SendResetCodeRequest): CodeSent

    @POST("api/v1/app/auth/password/reset")
    suspend fun resetPassword(@Body body: ResetPasswordRequest): AuthResponse

    @GET("api/v1/app/profile")
    suspend fun profile(): ProfileResponse

    @Streaming
    @GET("api/v1/app/profile/photo")
    suspend fun profilePhoto(): ResponseBody

    @Multipart
    @POST("api/v1/app/profile/photo")
    suspend fun setProfilePhoto(@Part photo: MultipartBody.Part): OkMessage

    @DELETE("api/v1/app/profile/photo")
    suspend fun removeProfilePhoto(): OkMessage

    @POST("api/v1/app/profile/username")
    suspend fun setUsername(@Body body: SetUsernameRequest): UsernameResponse

    @POST("api/v1/app/profile/password")
    suspend fun changePassword(@Body body: ChangePasswordRequest): TokenResponse

    @GET("api/v1/app/office/home")
    suspend fun ceoHome(@Query("company") company: Long? = null): CeoHome

    @GET("api/v1/app/office/investment")
    suspend fun investmentCenter(@Query("company") company: Long? = null): InvestmentCenter

    @GET("api/v1/app/investor/home")
    suspend fun investorHome(): InvestorHome

    // Office
    @GET("api/v1/app/office/investors")
    suspend fun investors(@Query("q") q: String?): ItemList<InvestorRow>

    @GET("api/v1/app/office/investors/{company}/{id}")
    suspend fun investor(@Path("company") company: Long, @Path("id") id: Long): InvestorDetail

    // Add an investor by the office, and the investment papers (investments.manage)
    @GET("api/v1/app/office/investors/new-options")
    suspend fun newInvestorOptions(): CompanyChoices

    @Multipart
    @POST("api/v1/app/office/investors/{company}")
    suspend fun addInvestor(@Path("company") company: Long, @PartMap fields: Map<String, @JvmSuppressWildcards RequestBody>, @Part files: List<MultipartBody.Part>): OkMessage

    @POST("api/v1/app/office/investors/{company}/{id}/nominees")
    suspend fun saveNominees(@Path("company") company: Long, @Path("id") id: Long, @Body body: NomineesRequest): OkMessage

    @POST("api/v1/app/office/projects/{company}")
    suspend fun addProject(@Path("company") company: Long, @Body body: NewProject): OkMessage

    @GET("api/v1/app/office/documents")
    suspend fun officeDocuments(): ItemList<DocumentRow>

    @Streaming
    @GET("api/v1/app/office/documents/{company}/{id}/download")
    suspend fun downloadOfficeDocument(@Path("company") company: Long, @Path("id") id: Long): Response<ResponseBody>

    @GET("api/v1/app/office/projects")
    suspend fun projects(): ItemList<ProjectRow>

    @GET("api/v1/app/office/groups")
    suspend fun groups(): ItemList<GroupRow>

    @GET("api/v1/app/office/groups/{company}/{id}")
    suspend fun group(@Path("company") company: Long, @Path("id") id: Long): GroupDetail

    @GET("api/v1/app/office/projects/{company}/{id}")
    suspend fun project(@Path("company") company: Long, @Path("id") id: Long): ProjectDetail

    @GET("api/v1/app/office/money")
    suspend fun money(): ItemList<MoneyRow>

    @POST("api/v1/app/office/money/{company}/{kind}/{id}/confirm")
    suspend fun confirmMoney(@Path("company") company: Long, @Path("kind") kind: String, @Path("id") id: Long): OkMessage

    @POST("api/v1/app/office/money/{company}/{kind}/{id}/remove")
    suspend fun removeMoney(@Path("company") company: Long, @Path("kind") kind: String, @Path("id") id: Long, @Body body: RemoveRequest): OkMessage

    @GET("api/v1/app/office/notifications")
    suspend fun officeNotifications(): ItemList<NotificationRow>

    // CEO-030: a tap marks one read; "Mark all read" marks them all.
    @POST("api/v1/app/office/notifications/{id}/read")
    suspend fun readNotification(@Path("id") id: String): OkMessage

    @POST("api/v1/app/office/notifications/read-all")
    suspend fun readAllNotifications(): OkMessage

    // Office phase 2
    @GET("api/v1/app/office/kyc")
    suspend fun kycList(): ItemList<KycRow>

    @GET("api/v1/app/office/kyc/{company}/{id}")
    suspend fun kyc(@Path("company") company: Long, @Path("id") id: Long): KycDetail

    @GET("api/v1/app/office/kyc/{company}/pictures/{document}")
    suspend fun kycPicture(@Path("company") company: Long, @Path("document") document: Long): Response<ResponseBody>

    @POST("api/v1/app/office/kyc/{company}/{id}/approve")
    suspend fun approveKyc(@Path("company") company: Long, @Path("id") id: Long): OkMessage

    @POST("api/v1/app/office/kyc/{company}/{id}/reject")
    suspend fun rejectKyc(@Path("company") company: Long, @Path("id") id: Long, @Body body: ReasonRequest): OkMessage

    @GET("api/v1/app/office/requests")
    suspend fun requests(): ItemList<RequestRow>

    @POST("api/v1/app/office/requests/{company}/{id}/approve")
    suspend fun approveRequest(@Path("company") company: Long, @Path("id") id: Long, @Body body: NoteRequest): OkMessage

    @POST("api/v1/app/office/requests/{company}/{id}/reject")
    suspend fun rejectRequest(@Path("company") company: Long, @Path("id") id: Long, @Body body: NoteRequest): OkMessage

    @GET("api/v1/app/office/drafts")
    suspend fun drafts(): ItemList<DraftRow>

    @POST("api/v1/app/office/drafts/{company}/{id}/confirm")
    suspend fun confirmDraft(@Path("company") company: Long, @Path("id") id: Long): OkMessage

    @POST("api/v1/app/office/drafts/{company}/{id}/reject")
    suspend fun rejectDraft(@Path("company") company: Long, @Path("id") id: Long, @Body body: ReasonRequest): OkMessage

    @GET("api/v1/app/office/proposals")
    suspend fun proposals(): ProposalList

    @POST("api/v1/app/office/proposals/{company}/{id}/accept")
    suspend fun acceptProposal(@Path("company") company: Long, @Path("id") id: Long, @Body body: AcceptRequest): OkMessage

    @POST("api/v1/app/office/proposals/{company}/{id}/by-hand")
    suspend fun proposalByHand(@Path("company") company: Long, @Path("id") id: Long, @Body body: ByHandRequest): OkMessage

    @POST("api/v1/app/office/proposals/{company}/{id}/dismiss")
    suspend fun dismissProposal(@Path("company") company: Long, @Path("id") id: Long, @Body body: ReasonRequest): OkMessage

    @GET("api/v1/app/office/support")
    suspend fun support(): ItemList<ThreadRow>

    @GET("api/v1/app/office/support/{company}/{id}")
    suspend fun supportThread(@Path("company") company: Long, @Path("id") id: Long): ThreadDetail

    @POST("api/v1/app/office/support/{company}/{id}/reply")
    suspend fun replySupport(@Path("company") company: Long, @Path("id") id: Long, @Body body: ReplyRequest): OkMessage

    @POST("api/v1/app/office/support/{company}/{id}/close")
    suspend fun closeSupport(@Path("company") company: Long, @Path("id") id: Long): OkMessage

    @GET("api/v1/app/office/settlements")
    suspend fun settlements(): ItemList<SettlementRow>

    @GET("api/v1/app/office/settlements/{company}/{id}")
    suspend fun settlement(@Path("company") company: Long, @Path("id") id: Long): SettlementDetail

    @POST("api/v1/app/office/settlements/{company}/{id}/confirm")
    suspend fun confirmSettlement(@Path("company") company: Long, @Path("id") id: Long): OkMessage

    @GET("api/v1/app/office/settle")
    suspend fun finishedProjects(): FinishedProjects

    @GET("api/v1/app/office/settle/{company}/{id}/report")
    suspend fun profitReport(@Path("company") company: Long, @Path("id") id: Long): ProfitReportDetail

    @POST("api/v1/app/office/settle/{company}/{id}/report/preview")
    suspend fun previewProfitReport(@Path("company") company: Long, @Path("id") id: Long, @Body body: ProfitReportInput): FiguresReply

    @POST("api/v1/app/office/settle/{company}/{id}/report")
    suspend fun saveProfitReport(@Path("company") company: Long, @Path("id") id: Long, @Body body: ProfitReportInput): OkMessage

    @POST("api/v1/app/office/settle/{company}/{id}/share")
    suspend fun shareProfit(@Path("company") company: Long, @Path("id") id: Long, @Body body: ShareRequest): ShareReply

    @POST("api/v1/app/office/settle/{company}/{id}/share")
    suspend fun shareProfitWithReport(@Path("company") company: Long, @Path("id") id: Long, @Body body: ShareWithReportRequest): ShareReply

    @POST("api/v1/app/office/settle/{company}/settlements/{id}/confirm")
    suspend fun confirmDraftWithReport(@Path("company") company: Long, @Path("id") id: Long, @Body body: ProfitReportInput): ShareReply

    @POST("api/v1/app/office/settle/{company}/many")
    suspend fun settleMany(@Path("company") company: Long, @Body body: SettleManyRequest): SettleManyReply

    @POST("api/v1/app/office/settlements/{company}/{id}/payouts/{payout}/paid")
    suspend fun payoutPaid(@Path("company") company: Long, @Path("id") id: Long, @Path("payout") payout: Long): OkMessage

    @GET("api/v1/app/office/capital-returns")
    suspend fun capitalReturns(): CapitalReturns

    @Multipart
    @POST("api/v1/app/office/capital-returns/{company}/pay")
    suspend fun payCapital(@Path("company") company: Long, @PartMap fields: Map<String, @JvmSuppressWildcards RequestBody>, @Part proof: MultipartBody.Part?): OkMessage

    @POST("api/v1/app/office/capital-returns/{company}/{id}/void")
    suspend fun voidCapitalReturn(@Path("company") company: Long, @Path("id") id: Long, @Body body: ReasonRequest): OkMessage

    @GET("api/v1/app/office/payout-batches")
    suspend fun batches(): ItemList<BatchRow>

    @GET("api/v1/app/office/payout-batches/{company}/{id}")
    suspend fun batch(@Path("company") company: Long, @Path("id") id: Long): BatchDetail

    @POST("api/v1/app/office/payout-batches/{company}/{id}/approve")
    suspend fun approveBatch(@Path("company") company: Long, @Path("id") id: Long): OkMessage

    @POST("api/v1/app/office/payout-batches/{company}/{id}/complete")
    suspend fun completeBatch(@Path("company") company: Long, @Path("id") id: Long, @Body body: CompleteBatchRequest): OkMessage

    @POST("api/v1/app/office/payout-batches/{company}/{id}/cancel")
    suspend fun cancelBatch(@Path("company") company: Long, @Path("id") id: Long, @Body body: ReasonRequest): OkMessage

    @POST("api/v1/app/office/payout-batches/{company}/{id}/items/{item}/failed")
    suspend fun batchItemFailed(@Path("company") company: Long, @Path("id") id: Long, @Path("item") item: Long, @Body body: ReasonRequest): OkMessage

    @GET("api/v1/app/office/project-updates")
    suspend fun updates(): UpdateList

    @Multipart
    @POST("api/v1/app/office/project-updates/{company}")
    suspend fun writeUpdate(@Path("company") company: Long, @PartMap fields: Map<String, @JvmSuppressWildcards RequestBody>, @Part photos: List<MultipartBody.Part>): OkMessage

    @POST("api/v1/app/office/project-updates/{company}/{id}/show")
    suspend fun showUpdate(@Path("company") company: Long, @Path("id") id: Long): OkMessage

    @GET("api/v1/app/office/feed")
    suspend fun feed(): FeedList

    @Multipart
    @POST("api/v1/app/office/feed/{company}")
    suspend fun writePost(@Path("company") company: Long, @PartMap fields: Map<String, @JvmSuppressWildcards RequestBody>, @Part images: List<MultipartBody.Part>): OkMessage

    @GET("api/v1/app/office/invites")
    suspend fun invites(): InviteList

    @POST("api/v1/app/office/invites/{company}")
    suspend fun invite(@Path("company") company: Long, @Body body: InviteRequest): InviteMade

    @POST("api/v1/app/office/invites/{company}/{id}/cancel")
    suspend fun cancelInvite(@Path("company") company: Long, @Path("id") id: Long): OkMessage

    @GET("api/v1/app/office/companies")
    suspend fun companies(): ItemList<CompanyBoard>

    // ERP Orders & Customers
    @GET("api/v1/app/office/orders")
    suspend fun orders(@Query("status") status: String? = null, @Query("q") q: String? = null): OrderList

    @GET("api/v1/app/office/orders/create-options")
    suspend fun orderCreateOptions(@Query("company_id") companyId: Long? = null, @Query("q") q: String? = null): OrderCreateOptions

    @POST("api/v1/app/office/orders/{company}")
    suspend fun createOrder(@Path("company") company: Long, @Body body: CreateOrderRequest): OrderDetail

    @GET("api/v1/app/office/orders/{company}/{id}")
    suspend fun order(@Path("company") company: Long, @Path("id") id: Long): OrderDetail

    @Streaming
    @GET("api/v1/app/office/orders/{company}/{id}/summary-pdf")
    suspend fun orderSummaryPdf(@Path("company") company: Long, @Path("id") id: Long): Response<ResponseBody>

    @POST("api/v1/app/office/orders/{company}/{id}/stage")
    suspend fun transitionOrderStage(@Path("company") company: Long, @Path("id") id: Long, @Body body: OrderStageRequest): OrderDetail

    @POST("api/v1/app/office/orders/{company}/{id}/payment")
    suspend fun recordOrderPayment(@Path("company") company: Long, @Path("id") id: Long, @Body body: OrderPaymentRequest): OrderDetail

    @POST("api/v1/app/office/orders/{company}/{id}/book-courier")
    suspend fun bookCourier(@Path("company") company: Long, @Path("id") id: Long, @Body body: BookCourierRequest): OrderDetail

    @POST("api/v1/app/office/orders/{company}/{id}/handover")
    suspend fun handoverOrder(@Path("company") company: Long, @Path("id") id: Long, @Body body: HandoverRequest): OrderDetail

    @GET("api/v1/app/office/customers")
    suspend fun customers(@Query("q") q: String? = null): ItemList<CustomerRow>

    @GET("api/v1/app/office/customers/{company}/{id}")
    suspend fun customer(@Path("company") company: Long, @Path("id") id: Long): CustomerDetail

    @POST("api/v1/app/office/customers/{company}/{id}/payments")
    suspend fun recordCustomerPayment(@Path("company") company: Long, @Path("id") id: Long, @Body body: CustomerPaymentRequest): CustomerDetail

    // ERP Inventory, Purchases & Suppliers
    @GET("api/v1/app/office/inventory/stock")
    suspend fun inventoryStock(@Query("warehouse_id") warehouseId: Long? = null, @Query("low_stock") lowStock: Int? = null, @Query("q") q: String? = null, @Query("company_id") companyId: Long? = null, @Query("category_id") categoryId: Long? = null): StockList

    @POST("api/v1/app/office/inventory/{company}/adjust")
    suspend fun adjustStock(@Path("company") company: Long, @Body body: AdjustStockRequest): OkMessage

    @POST("api/v1/app/office/inventory/{company}/transfer")
    suspend fun transferStock(@Path("company") company: Long, @Body body: TransferStockRequest): OkMessage

    @GET("api/v1/app/office/purchases")
    suspend fun purchases(@Query("in_transit") inTransit: Int? = null, @Query("q") q: String? = null): ItemList<PurchaseRow>

    @GET("api/v1/app/office/purchases/{company}/{id}")
    suspend fun purchase(@Path("company") company: Long, @Path("id") id: Long): PurchaseDetail

    @POST("api/v1/app/office/purchases/{company}/{id}/advance")
    suspend fun advancePurchase(@Path("company") company: Long, @Path("id") id: Long, @Body body: AdvancePurchaseRequest): PurchaseDetail

    @GET("api/v1/app/office/suppliers")
    suspend fun suppliers(@Query("q") q: String? = null): ItemList<SupplierRow>

    // ERP Products
    @GET("api/v1/app/office/products")
    suspend fun products(@Query("q") q: String? = null, @Query("status") status: String? = null, @Query("low_stock") lowStock: Int? = null, @Query("company") company: Long? = null, @Query("category") category: Long? = null): ProductList

    @GET("api/v1/app/office/products/categories")
    suspend fun productCategories(): ProductCategoriesResponse

    @GET("api/v1/app/office/products/{company}/{id}")
    suspend fun product(@Path("company") company: Long, @Path("id") id: Long): ProductDetail

    @Multipart
    @POST("api/v1/app/office/products/{company}")
    suspend fun createProduct(@Path("company") company: Long, @PartMap fields: Map<String, @JvmSuppressWildcards RequestBody>, @Part image: MultipartBody.Part?): ProductDetail

    @PATCH("api/v1/app/office/products/{company}/{id}")
    suspend fun updateProduct(@Path("company") company: Long, @Path("id") id: Long, @Body body: UpdateProductRequest): ProductDetail

    @Multipart
    @POST("api/v1/app/office/products/{company}/{id}/image")
    suspend fun uploadProductImage(@Path("company") company: Long, @Path("id") id: Long, @Part image: MultipartBody.Part): ProductDetail

    // ERP Sales Reports
    @GET("api/v1/app/office/reports/sales")
    suspend fun salesReport(@Query("period") period: String = "today"): SalesReportResponse

    // O21 Website (read only)
    @GET("api/v1/app/office/website")
    suspend fun website(): WebsiteResponse

    // Website-admin move step 4: the website staff's work and the website content (docs/website-admin-move/PLAN.md).
    @GET("api/v1/app/office/websites/leads")
    suspend fun webLeads(@Query("filter") filter: String? = null, @Query("q") q: String? = null, @Query("company") company: Long? = null): WebLeadList

    @GET("api/v1/app/office/websites/leads/{company}/{id}")
    suspend fun webLead(@Path("company") company: Long, @Path("id") id: Long): WebLeadResponse

    @POST("api/v1/app/office/websites/leads/{company}/{id}/contact")
    suspend fun webLeadContact(@Path("company") company: Long, @Path("id") id: Long, @Body body: WebContactRequest): OkMessage

    @POST("api/v1/app/office/websites/leads/{company}/{id}/follow-up")
    suspend fun webLeadFollowUp(@Path("company") company: Long, @Path("id") id: Long, @Body body: WebFollowUpRequest): OkMessage

    @POST("api/v1/app/office/websites/leads/{company}/{id}/status")
    suspend fun webLeadStatus(@Path("company") company: Long, @Path("id") id: Long, @Body body: WebStatusRequest): OkMessage

    @GET("api/v1/app/office/websites/forms")
    suspend fun webForms(@Query("status") status: String? = null, @Query("company") company: Long? = null): WebFormList

    @POST("api/v1/app/office/websites/forms/{company}/{id}/status")
    suspend fun webFormStatus(@Path("company") company: Long, @Path("id") id: Long, @Body body: WebStatusRequest): OkMessage

    @POST("api/v1/app/office/websites/forms/{company}/{id}/convert")
    suspend fun webFormConvert(@Path("company") company: Long, @Path("id") id: Long): OkMessage

    @GET("api/v1/app/office/websites/stock")
    suspend fun webStock(@Query("company") company: Long? = null): WebStockResponse

    @POST("api/v1/app/office/websites/stock/{company}")
    suspend fun webStockRecord(@Path("company") company: Long, @Body body: WebStockRequest): OkMessage

    @GET("api/v1/app/office/websites/comments")
    suspend fun webComments(@Query("status") status: String? = null, @Query("company") company: Long? = null): WebCommentList

    @POST("api/v1/app/office/websites/comments/{company}/{id}/status")
    suspend fun webCommentStatus(@Path("company") company: Long, @Path("id") id: Long, @Body body: WebStatusRequest): OkMessage

    @GET("api/v1/app/office/websites/content")
    suspend fun webContentTypes(): WebContentTypes

    @GET("api/v1/app/office/websites/content/{type}")
    suspend fun webContent(@Path("type") type: String, @Query("q") q: String? = null, @Query("company") company: Long? = null): WebContentList

    @GET("api/v1/app/office/websites/content/{type}/{company}/{id}")
    suspend fun webContentItem(@Path("type") type: String, @Path("company") company: Long, @Path("id") id: Long): WebContentItemResponse

    @POST("api/v1/app/office/websites/content/{type}/{company}")
    suspend fun webContentCreate(@Path("type") type: String, @Path("company") company: Long, @Body body: JsonObject): WebContentItemResponse

    @PATCH("api/v1/app/office/websites/content/{type}/{company}/{id}")
    suspend fun webContentUpdate(@Path("type") type: String, @Path("company") company: Long, @Path("id") id: Long, @Body body: JsonObject): WebContentItemResponse

    @Multipart
    @POST("api/v1/app/office/websites/content/{type}/{company}/{id}/picture")
    suspend fun webContentPicture(
        @Path("type") type: String, @Path("company") company: Long, @Path("id") id: Long,
        @PartMap fields: Map<String, @JvmSuppressWildcards RequestBody>, @Part picture: MultipartBody.Part?,
    ): WebContentItemResponse

    @Multipart
    @POST("api/v1/app/office/websites/content/{type}/{company}/{id}/inline-picture")
    suspend fun webInlinePicture(
        @Path("type") type: String, @Path("company") company: Long, @Path("id") id: Long, @Part picture: MultipartBody.Part,
    ): WebInlinePicture

    @GET("api/v1/app/office/websites/products/{company}/{id}")
    suspend fun webProduct(@Path("company") company: Long, @Path("id") id: Long): WebProduct

    @PATCH("api/v1/app/office/websites/products/{company}/{id}")
    suspend fun webProductUpdate(@Path("company") company: Long, @Path("id") id: Long, @Body body: JsonObject): WebProduct

    @Multipart
    @POST("api/v1/app/office/websites/products/{company}/{id}/gallery")
    suspend fun webProductGallery(
        @Path("company") company: Long, @Path("id") id: Long,
        @PartMap fields: Map<String, @JvmSuppressWildcards RequestBody>, @Part picture: MultipartBody.Part?,
    ): WebProduct

    @HTTP(method = "DELETE", path = "api/v1/app/office/websites/content/{type}/{company}/{id}", hasBody = true)
    suspend fun webContentDelete(@Path("type") type: String, @Path("company") company: Long, @Path("id") id: Long, @Body body: WebConfirmRequest): OkMessage

    @GET("api/v1/app/office/websites/settings/{company}")
    suspend fun webSettings(@Path("company") company: Long): WebSettingsResponse

    @PATCH("api/v1/app/office/websites/settings/{company}")
    suspend fun webSettingsUpdate(@Path("company") company: Long, @Body body: JsonObject): WebSettingsResponse

    @GET("api/v1/app/office/websites/sheets")
    suspend fun webSheets(@Query("company") company: Long? = null): WebSheetList

    @GET("api/v1/app/office/websites/sheets/{company}/{id}")
    suspend fun webSheet(@Path("company") company: Long, @Path("id") id: Long): WebSheetResponse

    @POST("api/v1/app/office/websites/sheets/{company}")
    suspend fun webSheetCreate(@Path("company") company: Long, @Body body: WebNewSheetRequest): WebSheetResponse

    @PATCH("api/v1/app/office/websites/sheets/{company}/{id}")
    suspend fun webSheetUpdate(@Path("company") company: Long, @Path("id") id: Long, @Body body: JsonObject): WebSheetResponse

    @HTTP(method = "DELETE", path = "api/v1/app/office/websites/sheets/{company}/{id}", hasBody = true)
    suspend fun webSheetDelete(@Path("company") company: Long, @Path("id") id: Long, @Body body: WebConfirmRequest): OkMessage

    // ERP Courier & Fraud Check
    @GET("api/v1/app/office/courier/bookings")
    suspend fun courierBookings(@Query("status") status: String? = null, @Query("q") q: String? = null): ItemList<CourierBookingRow>

    @POST("api/v1/app/office/courier/{company}/bookings/{id}/sync")
    suspend fun syncCourierBooking(@Path("company") company: Long, @Path("id") id: Long): OkMessage

    @GET("api/v1/app/office/courier/fraud-check")
    suspend fun fraudCheck(@Query("phone") phone: String): FraudCheckResponse

    @GET("api/v1/app/office/courier/returns")
    suspend fun courierReturns(): ItemList<CourierReturnRow>

    @POST("api/v1/app/office/courier/{company}/returns/{id}/complete")
    suspend fun completeCourierReturn(@Path("company") company: Long, @Path("id") id: Long): OkMessage

    // ERP Email & SMS
    @GET("api/v1/app/office/email/threads")
    suspend fun emailThreads(@Query("folder") folder: String = "inbox", @Query("q") q: String? = null): EmailThreadList

    @GET("api/v1/app/office/email/threads/{company}/{id}")
    suspend fun emailThread(@Path("company") company: Long, @Path("id") id: Long): EmailThreadDetail

    @POST("api/v1/app/office/email/threads/{company}/{id}/reply")
    suspend fun replyEmail(@Path("company") company: Long, @Path("id") id: Long, @Body body: EmailReplyRequest): OkMessage

    @POST("api/v1/app/office/email/{company}/compose")
    suspend fun composeEmail(@Path("company") company: Long, @Body body: ComposeEmailRequest): OkMessage

    // Rich text + files (owner 2026-12-10): the same two routes as multipart.
    @Multipart
    @POST("api/v1/app/office/email/threads/{company}/{id}/reply")
    suspend fun replyEmailRich(@Path("company") company: Long, @Path("id") id: Long, @PartMap fields: Map<String, @JvmSuppressWildcards RequestBody>, @Part files: List<MultipartBody.Part>): OkMessage

    @Multipart
    @POST("api/v1/app/office/email/{company}/compose")
    suspend fun composeEmailRich(@Path("company") company: Long, @PartMap fields: Map<String, @JvmSuppressWildcards RequestBody>, @Part files: List<MultipartBody.Part>): OkMessage

    @Streaming
    @GET("api/v1/app/office/email/attachments/{company}/{id}")
    suspend fun emailAttachment(@Path("company") company: Long, @Path("id") id: Long): Response<ResponseBody>

    @POST("api/v1/app/office/email/mailboxes/{company}/{id}/notify")
    suspend fun setMailboxNotify(@Path("company") company: Long, @Path("id") id: Long, @Body body: MailboxNotifyRequest): OkMessage

    @GET("api/v1/app/office/sms/summary")
    suspend fun smsSummary(): SmsSummaryResponse

    // ERP Resellers & Withdrawals
    @GET("api/v1/app/office/resellers")
    suspend fun resellers(@Query("status") status: String? = null, @Query("q") q: String? = null): ItemList<ResellerRow>

    @POST("api/v1/app/office/resellers/{company}/{id}/approve")
    suspend fun approveReseller(@Path("company") company: Long, @Path("id") id: Long): OkMessage

    @POST("api/v1/app/office/resellers/{company}/{id}/reject")
    suspend fun rejectReseller(@Path("company") company: Long, @Path("id") id: Long, @Body body: NoteRequest): OkMessage

    @GET("api/v1/app/office/resellers/payout-requests")
    suspend fun resellerPayouts(@Query("status") status: String? = null): ItemList<ResellerPayoutRow>

    @POST("api/v1/app/office/resellers/payout-requests/{company}/{id}/approve")
    suspend fun approveResellerPayout(@Path("company") company: Long, @Path("id") id: Long): OkMessage

    @POST("api/v1/app/office/resellers/payout-requests/{company}/{id}/reject")
    suspend fun rejectResellerPayout(@Path("company") company: Long, @Path("id") id: Long, @Body body: NoteRequest): OkMessage

    // Manager portal (MANAGER-PORTAL-PLAN.md): the web Trade Portal under office/trade/....
    @GET("api/v1/app/office/trade/home")
    suspend fun tradeHome(@Query("company") companyId: Long? = null): TradeHome

    // Manager portal M2: Sales (challans), Dues, Stock.
    @GET("api/v1/app/office/trade/challans")
    suspend fun tradeChallans(
        @Query("company") companyId: Long?,
        @Query("status") status: String?,
        @Query("with_due") withDue: Int?,
        @Query("q") q: String?,
        @Query("page") page: Int,
    ): TradeChallanList

    @GET("api/v1/app/office/trade/challans/new")
    suspend fun tradeChallanForm(@Query("company") companyId: Long?): TradeChallanForm

    @POST("api/v1/app/office/trade/challans/preview")
    suspend fun tradeChallanPreview(@Query("company") companyId: Long, @Body body: TradeChallanBody): TradeChallanPreview

    @POST("api/v1/app/office/trade/challans/{company}")
    suspend fun tradeChallanStore(@Path("company") company: Long, @Body body: TradeChallanBody): TradeChallanResponse

    @GET("api/v1/app/office/trade/challans/{company}/{id}")
    suspend fun tradeChallan(@Path("company") company: Long, @Path("id") id: Long): TradeChallanResponse

    @POST("api/v1/app/office/trade/challans/{company}/{id}/receive")
    suspend fun tradeChallanReceive(@Path("company") company: Long, @Path("id") id: Long, @Body body: TradeReceiveBody): TradeChallanResponse

    @POST("api/v1/app/office/trade/challans/{company}/{id}/serials")
    suspend fun tradeChallanSerials(@Path("company") company: Long, @Path("id") id: Long, @Body body: TradeSerialsBody): TradeChallanResponse

    @POST("api/v1/app/office/trade/challans/{company}/{id}/cancel")
    suspend fun tradeChallanCancel(@Path("company") company: Long, @Path("id") id: Long, @Body body: TradeCancelBody): TradeChallanResponse

    @Streaming
    @GET("api/v1/app/office/trade/challans/{company}/{id}/pdf")
    suspend fun tradeChallanPdf(@Path("company") company: Long, @Path("id") id: Long): Response<ResponseBody>

    @GET("api/v1/app/office/trade/dues")
    suspend fun tradeDues(@Query("company") companyId: Long?, @Query("q") q: String?, @Query("page") page: Int): TradeDueList

    @GET("api/v1/app/office/trade/dues/{company}/{customer}")
    suspend fun tradeDueOptions(@Path("company") company: Long, @Path("customer") customer: Long): TradeDueOptions

    @POST("api/v1/app/office/trade/dues/{company}/{customer}/receive")
    suspend fun tradeDueReceive(@Path("company") company: Long, @Path("customer") customer: Long, @Body body: TradeReceiveBody): TradeDueReceived

    @GET("api/v1/app/office/trade/stock")
    suspend fun tradeStock(@Query("company") companyId: Long?, @Query("low") low: Int?, @Query("q") q: String?, @Query("page") page: Int): TradeStockList

    @POST("api/v1/app/office/trade/stock/{company}")
    suspend fun tradeStockStore(@Path("company") company: Long, @Body body: TradeItemBody): TradeStockSaved

    @POST("api/v1/app/office/trade/stock/{company}/{id}/update")
    suspend fun tradeStockUpdate(@Path("company") company: Long, @Path("id") id: Long, @Body body: TradeItemBody): TradeStockSaved

    @POST("api/v1/app/office/trade/stock/{company}/{id}/correct")
    suspend fun tradeStockCorrect(@Path("company") company: Long, @Path("id") id: Long, @Body body: TradeCorrectBody): TradeStockSaved

    // Manager portal M3: Imports (Goods in + journey), LC files, Landed cost, Serial numbers.
    // The detail answers come as JSON objects: Repository reads the shared Warehouse payload and the Trade extras from each.
    @GET("api/v1/app/office/trade/imports")
    suspend fun tradeImports(@Query("company") companyId: Long?, @Query("filter") filter: String?, @Query("q") q: String?, @Query("page") page: Int): TradeImportList

    @GET("api/v1/app/office/trade/imports/new")
    suspend fun tradeGoodsInForm(@Query("company") companyId: Long?): TradeGoodsInForm

    @POST("api/v1/app/office/trade/imports/{company}")
    suspend fun tradeGoodsInStore(@Path("company") company: Long, @Body body: TradeGoodsInBody): JsonObject

    @POST("api/v1/app/office/trade/imports/{company}/suppliers")
    suspend fun tradeSupplierStore(@Path("company") company: Long, @Body body: TradeNameBody): TradeSupplierAdded

    @GET("api/v1/app/office/trade/imports/{company}/{id}")
    suspend fun tradeImport(@Path("company") company: Long, @Path("id") id: Long): JsonObject

    @POST("api/v1/app/office/trade/imports/{company}/{id}/advance")
    suspend fun tradeImportAdvance(@Path("company") company: Long, @Path("id") id: Long, @Body body: AdvancePurchaseRequest): JsonObject

    @POST("api/v1/app/office/trade/imports/{company}/{id}/arrived")
    suspend fun tradeImportArrived(@Path("company") company: Long, @Path("id") id: Long): JsonObject

    @POST("api/v1/app/office/trade/imports/{company}/{id}/logistics")
    suspend fun tradeImportLogistics(@Path("company") company: Long, @Path("id") id: Long, @Body body: UpdateImportLogisticsRequest): JsonObject

    @POST("api/v1/app/office/trade/imports/{company}/{id}/transport-mode")
    suspend fun tradeImportTransportMode(@Path("company") company: Long, @Path("id") id: Long, @Body body: TransportModeRequest): JsonObject

    @POST("api/v1/app/office/trade/imports/{company}/{id}/payment-terms")
    suspend fun tradeImportPaymentTerms(@Path("company") company: Long, @Path("id") id: Long, @Body body: PaymentTermsRequest): JsonObject

    @Multipart
    @POST("api/v1/app/office/trade/imports/{company}/{id}/attachments")
    suspend fun tradeImportPaperUpload(
        @Path("company") company: Long,
        @Path("id") id: Long,
        @Part file: MultipartBody.Part,
        @Part("kind") kind: RequestBody,
        @Part("label") label: RequestBody? = null,
    ): JsonObject

    @Streaming
    @GET("api/v1/app/office/trade/imports/{company}/{id}/attachments/{attachment}")
    suspend fun tradeImportPaper(@Path("company") company: Long, @Path("id") id: Long, @Path("attachment") attachment: Long): Response<ResponseBody>

    @Streaming
    @GET("api/v1/app/office/trade/imports/{company}/{id}/documents/{type}")
    suspend fun tradeImportDocument(@Path("company") company: Long, @Path("id") id: Long, @Path("type") type: String, @Query("format") format: String? = null): Response<ResponseBody>

    @POST("api/v1/app/office/trade/imports/{company}/{id}/pi-details")
    suspend fun tradeImportPiDetails(@Path("company") company: Long, @Path("id") id: Long, @Body body: PiDetailsRequest): JsonObject

    @Streaming
    @POST("api/v1/app/office/trade/imports/{company}/{id}/bank-letter")
    suspend fun tradeImportBankLetter(@Path("company") company: Long, @Path("id") id: Long, @Body body: BankLetterRequest): Response<ResponseBody>

    @GET("api/v1/app/office/trade/lc-files")
    suspend fun tradeLcFiles(@Query("company") companyId: Long?, @Query("stage") stage: String?, @Query("q") q: String?, @Query("page") page: Int): TradeLcList

    @GET("api/v1/app/office/trade/lc-files/new")
    suspend fun tradeLcForm(@Query("company") companyId: Long?): TradeLcForm

    @POST("api/v1/app/office/trade/lc-files/{company}")
    suspend fun tradeLcStore(@Path("company") company: Long, @Body body: JsonObject): JsonObject

    @GET("api/v1/app/office/trade/lc-files/{company}/{id}")
    suspend fun tradeLc(@Path("company") company: Long, @Path("id") id: Long): JsonObject

    @POST("api/v1/app/office/trade/lc-files/{company}/{id}/update")
    suspend fun tradeLcUpdate(@Path("company") company: Long, @Path("id") id: Long, @Body body: JsonObject): JsonObject

    @POST("api/v1/app/office/trade/lc-files/{company}/{id}/next-stage")
    suspend fun tradeLcNextStage(@Path("company") company: Long, @Path("id") id: Long): JsonObject

    @POST("api/v1/app/office/trade/lc-files/{company}/{id}/serials")
    suspend fun tradeLcSerials(@Path("company") company: Long, @Path("id") id: Long, @Body body: TradeSerialsAddBody): JsonObject

    @Multipart
    @POST("api/v1/app/office/trade/lc-files/{company}/{id}/scans")
    suspend fun tradeLcScanUpload(
        @Path("company") company: Long,
        @Path("id") id: Long,
        @Part file: MultipartBody.Part,
        @Part("label") label: RequestBody? = null,
    ): JsonObject

    @Streaming
    @GET("api/v1/app/office/trade/lc-files/{company}/{id}/scans/{attachment}")
    suspend fun tradeLcScan(@Path("company") company: Long, @Path("id") id: Long, @Path("attachment") attachment: Long): Response<ResponseBody>

    @Streaming
    @GET("api/v1/app/office/trade/lc-files/{company}/{id}/purchase-papers/{attachment}")
    suspend fun tradeLcPurchasePaper(@Path("company") company: Long, @Path("id") id: Long, @Path("attachment") attachment: Long): Response<ResponseBody>

    @Streaming
    @GET("api/v1/app/office/trade/lc-files/{company}/{id}/papers/{document}")
    suspend fun tradeLcPaper(@Path("company") company: Long, @Path("id") id: Long, @Path("document") document: String): Response<ResponseBody>

    @GET("api/v1/app/office/trade/lc-files/{company}/{id}/landed-cost")
    suspend fun tradeLandedCost(@Path("company") company: Long, @Path("id") id: Long): JsonObject

    @POST("api/v1/app/office/trade/lc-files/{company}/{id}/landed-cost/lines")
    suspend fun tradeLandedCostAdd(@Path("company") company: Long, @Path("id") id: Long, @Body body: AddLandedCostLineRequest): JsonObject

    @DELETE("api/v1/app/office/trade/lc-files/{company}/{id}/landed-cost/lines/{line}")
    suspend fun tradeLandedCostRemove(@Path("company") company: Long, @Path("id") id: Long, @Path("line") line: Long): JsonObject

    @POST("api/v1/app/office/trade/lc-files/{company}/{id}/landed-cost/rate")
    suspend fun tradeLandedCostRate(@Path("company") company: Long, @Path("id") id: Long, @Body body: TradeRateBody): JsonObject

    @POST("api/v1/app/office/trade/lc-files/{company}/{id}/landed-cost/apply")
    suspend fun tradeLandedCostApply(@Path("company") company: Long, @Path("id") id: Long): JsonObject

    @GET("api/v1/app/office/trade/serials")
    suspend fun tradeSerials(@Query("company") companyId: Long?, @Query("sold") sold: String?, @Query("q") q: String?, @Query("page") page: Int): TradeSerialList

    // Manager portal M4: Cash and bank accounts, Cash book, Balance sheet, Reports.
    @GET("api/v1/app/office/trade/accounts")
    suspend fun tradeAccounts(@Query("company") companyId: Long?): TradeMoneyAccountList

    @POST("api/v1/app/office/trade/accounts/{company}")
    suspend fun tradeAccountStore(@Path("company") company: Long, @Body body: TradeMoneyAccountBody): TradeMoneyAccountSaved

    @POST("api/v1/app/office/trade/accounts/{company}/{id}/update")
    suspend fun tradeAccountUpdate(@Path("company") company: Long, @Path("id") id: Long, @Body body: TradeMoneyAccountBody): TradeMoneyAccountSaved

    @GET("api/v1/app/office/trade/cash-book")
    suspend fun tradeCashBook(@Query("company") companyId: Long?, @Query("mode") mode: String, @Query("date") date: String?): TradeCashBook

    @POST("api/v1/app/office/trade/cash-book/{company}/move-money")
    suspend fun tradeMoveMoney(@Path("company") company: Long, @Body body: TradeMoveMoneyBody): TradeDone

    @POST("api/v1/app/office/trade/cash-book/{company}/pay-supplier")
    suspend fun tradePaySupplier(@Path("company") company: Long, @Body body: TradePaySupplierBody): TradeDone

    @POST("api/v1/app/office/trade/cash-book/{company}/cost")
    suspend fun tradeRecordCost(@Path("company") company: Long, @Body body: TradeCostBody): TradeDone

    @GET("api/v1/app/office/trade/balance-sheet")
    suspend fun tradeBalanceSheet(@Query("company") companyId: Long?): TradeBalanceSheet

    @GET("api/v1/app/office/trade/reports")
    suspend fun tradeReports(@Query("company") companyId: Long?): TradeReportList

    @GET("api/v1/app/office/trade/reports/{report}")
    suspend fun tradeReport(@Path("report") report: String, @Query("company") companyId: Long?, @Query("from") from: String?, @Query("to") to: String?): TradeReport

    @Streaming
    @GET("api/v1/app/office/trade/reports/{company}/{report}/{format}")
    suspend fun tradeReportFile(
        @Path("company") company: Long,
        @Path("report") report: String,
        @Path("format") format: String,
        @Query("from") from: String?,
        @Query("to") to: String?,
    ): Response<ResponseBody>

    // Manager portal M5: Bring in old data, Business profile.
    @GET("api/v1/app/office/trade/import")
    suspend fun tradeImportPage(@Query("company") companyId: Long?): TradeImportPage

    @Streaming
    @GET("api/v1/app/office/trade/import/{company}/sample/{kind}")
    suspend fun tradeImportSample(@Path("company") company: Long, @Path("kind") kind: String): Response<ResponseBody>

    @Multipart
    @POST("api/v1/app/office/trade/import/{company}/{kind}")
    suspend fun tradeImportUpload(@Path("company") company: Long, @Path("kind") kind: String, @Part file: MultipartBody.Part): TradeImportDone

    @GET("api/v1/app/office/trade/profile")
    suspend fun tradeProfile(@Query("company") companyId: Long?): TradeProfile

    @POST("api/v1/app/office/trade/profile/{company}")
    suspend fun tradeProfileSave(@Path("company") company: Long, @Body body: TradeProfileBody): TradeProfile

    @Streaming
    @GET("api/v1/app/office/trade/profile/{company}/letterhead")
    suspend fun tradeLetterhead(@Path("company") company: Long): ResponseBody

    @Multipart
    @POST("api/v1/app/office/trade/profile/{company}/letterhead")
    suspend fun tradeLetterheadUpload(@Path("company") company: Long, @Part letterhead: MultipartBody.Part): TradeProfile

    @DELETE("api/v1/app/office/trade/profile/{company}/letterhead")
    suspend fun tradeLetterheadRemove(@Path("company") company: Long): TradeProfile

    // Warehouse (W1–W6)
    @GET("api/v1/app/office/warehouse/home")
    suspend fun warehouseHome(@Query("company_id") companyId: Long? = null): WarehouseHome

    @GET("api/v1/app/office/warehouse/imports")
    suspend fun warehouseImports(
        @Query("filter") filter: String = "in_transit",
        @Query("q") q: String? = null,
        @Query("company_id") companyId: Long? = null,
    ): WarehouseImportList

    @GET("api/v1/app/office/warehouse/imports/create-options")
    suspend fun warehouseImportCreateOptions(
        @Query("company_id") companyId: Long? = null,
        @Query("q") q: String? = null,
    ): WarehousePurchaseCreateOptions

    @POST("api/v1/app/office/warehouse/imports/{company}")
    suspend fun createWarehouseImport(
        @Path("company") company: Long,
        @Body body: CreateWarehousePurchaseRequest,
    ): WarehouseImportDetail

    @GET("api/v1/app/office/warehouse/imports/{company}/{id}")
    suspend fun warehouseImport(@Path("company") company: Long, @Path("id") id: Long): WarehouseImportDetail

    @POST("api/v1/app/office/warehouse/imports/{company}/{id}/advance")
    suspend fun advanceWarehouseImport(@Path("company") company: Long, @Path("id") id: Long, @Body body: AdvancePurchaseRequest): WarehouseImportDetail

    @POST("api/v1/app/office/warehouse/imports/{company}/{id}/logistics")
    suspend fun updateWarehouseImportLogistics(
        @Path("company") company: Long,
        @Path("id") id: Long,
        @Body body: UpdateImportLogisticsRequest,
    ): WarehouseImportDetail

    @Streaming
    @GET("api/v1/app/office/warehouse/imports/{company}/{id}/documents/{type}")
    suspend fun downloadImportDocument(@Path("company") company: Long, @Path("id") id: Long, @Path("type") type: String, @Query("format") format: String = "pdf"): Response<ResponseBody>

    /** The PI's own details (owner 2026-12-13): PI no./date, USD price and HS code per item. */
    @POST("api/v1/app/office/warehouse/imports/{company}/{id}/pi-details")
    suspend fun saveImportPiDetails(@Path("company") company: Long, @Path("id") id: Long, @Body body: PiDetailsRequest): WarehouseImportDetail

    /** The bank request letter (LC opening / TT payment) as PDF or Word. */
    @Streaming
    @POST("api/v1/app/office/warehouse/imports/{company}/{id}/bank-letter")
    suspend fun downloadBankLetter(@Path("company") company: Long, @Path("id") id: Long, @Body body: BankLetterRequest): Response<ResponseBody>

    @POST("api/v1/app/office/warehouse/imports/{company}/{id}/transport-mode")
    suspend fun changeImportTransportMode(@Path("company") company: Long, @Path("id") id: Long, @Body body: TransportModeRequest): WarehouseImportDetail

    @POST("api/v1/app/office/warehouse/imports/{company}/{id}/payment-terms")
    suspend fun setImportPaymentTerms(@Path("company") company: Long, @Path("id") id: Long, @Body body: PaymentTermsRequest): WarehouseImportDetail

    @Multipart
    @POST("api/v1/app/office/warehouse/imports/{company}/{id}/attachments")
    suspend fun uploadImportPaper(
        @Path("company") company: Long,
        @Path("id") id: Long,
        @Part file: MultipartBody.Part,
        @Part("kind") kind: RequestBody,
        @Part("label") label: RequestBody? = null,
    ): WarehouseImportDetail

    @POST("api/v1/app/office/warehouse/imports/{company}/{id}/attachments/from-email")
    suspend fun saveImportPaperFromEmail(@Path("company") company: Long, @Path("id") id: Long, @Body body: PaperFromEmailRequest): WarehouseImportDetail

    @Streaming
    @GET("api/v1/app/office/warehouse/imports/{company}/{id}/attachments/{attachment}")
    suspend fun downloadImportPaper(@Path("company") company: Long, @Path("id") id: Long, @Path("attachment") attachment: Long): Response<ResponseBody>

    @POST("api/v1/app/office/warehouse/suppliers/{company}")
    suspend fun createQuickSupplier(@Path("company") company: Long, @Body body: CreateQuickSupplierRequest): QuickSupplierResponse

    @POST("api/v1/app/office/warehouse/products/{company}")
    suspend fun createQuickProduct(@Path("company") company: Long, @Body body: CreateQuickProductRequest): QuickProductResponse

    @GET("api/v1/app/office/warehouse/lc-files")
    suspend fun warehouseLcFiles(
        @Query("stage") stage: String? = null,
        @Query("q") q: String? = null,
        @Query("company_id") companyId: Long? = null,
    ): WarehouseLcList

    @GET("api/v1/app/office/warehouse/lc-files/create-options")
    suspend fun warehouseLcCreateOptions(@Query("company_id") companyId: Long? = null): WarehouseLcCreateOptions

    @POST("api/v1/app/office/warehouse/lc-files/{company}")
    suspend fun createWarehouseLc(
        @Path("company") company: Long,
        @Body body: CreateWarehouseLcRequest,
    ): WarehouseLcDetail

    @GET("api/v1/app/office/warehouse/lc-files/{company}/{id}")
    suspend fun warehouseLc(@Path("company") company: Long, @Path("id") id: Long): WarehouseLcDetail

    @POST("api/v1/app/office/warehouse/lc-files/{company}/{id}/update")
    suspend fun updateWarehouseLc(
        @Path("company") company: Long,
        @Path("id") id: Long,
        @Body body: UpdateWarehouseLcRequest,
    ): WarehouseLcDetail

    @POST("api/v1/app/office/warehouse/lc-files/{company}/{id}/next-stage")
    suspend fun nextWarehouseLcStage(@Path("company") company: Long, @Path("id") id: Long): WarehouseLcDetail

    @Multipart
    @POST("api/v1/app/office/warehouse/lc-files/{company}/{id}/attachments")
    suspend fun uploadLcAttachment(
        @Path("company") company: Long,
        @Path("id") id: Long,
        @Part file: MultipartBody.Part,
        @Part("label") label: RequestBody? = null,
    ): WarehouseLcDetail

    @Streaming
    @GET("api/v1/app/office/warehouse/lc-files/{company}/{id}/attachments/{attachment}")
    suspend fun downloadLcAttachment(
        @Path("company") company: Long,
        @Path("id") id: Long,
        @Path("attachment") attachment: Long,
    ): Response<ResponseBody>

    @Streaming
    @GET("api/v1/app/office/warehouse/lc-files/{company}/{id}/papers/{document}")
    suspend fun downloadLcPaper(@Path("company") company: Long, @Path("id") id: Long, @Path("document") document: String): Response<ResponseBody>

    @GET("api/v1/app/office/warehouse/lc-files/{company}/{id}/landed-cost")
    suspend fun warehouseLandedCost(@Path("company") company: Long, @Path("id") id: Long): WarehouseLandedCost

    @POST("api/v1/app/office/warehouse/lc-files/{company}/{id}/landed-cost/lines")
    suspend fun addLandedCostLine(@Path("company") company: Long, @Path("id") id: Long, @Body body: AddLandedCostLineRequest): WarehouseLandedCost

    @DELETE("api/v1/app/office/warehouse/lc-files/{company}/{id}/landed-cost/lines/{line}")
    suspend fun deleteLandedCostLine(@Path("company") company: Long, @Path("id") id: Long, @Path("line") line: Long): WarehouseLandedCost

    @POST("api/v1/app/office/warehouse/lc-files/{company}/{id}/landed-cost/apply")
    suspend fun applyLandedCost(@Path("company") company: Long, @Path("id") id: Long): WarehouseLandedCost

    @GET("api/v1/app/office/warehouse/shipments")
    suspend fun warehouseShipments(
        @Query("q") q: String? = null,
        @Query("company_id") companyId: Long? = null,
    ): WarehouseShipmentsResponse

    @POST("api/v1/app/office/warehouse/shipments/{company}/{id}/status")
    suspend fun updateShipmentStatus(@Path("company") company: Long, @Path("id") id: Long, @Body body: StatusUpdateRequest): ShipmentStatusResponse

    @POST("api/v1/app/office/warehouse/containers/{company}/{id}/status")
    suspend fun updateContainerStatus(@Path("company") company: Long, @Path("id") id: Long, @Body body: StatusUpdateRequest): ContainerStatusResponse

    @GET("api/v1/app/office/warehouse/suppliers")
    suspend fun warehouseSuppliers(
        @Query("q") q: String? = null,
        @Query("company_id") companyId: Long? = null,
    ): WarehouseSuppliersResponse

    // Investor
    @GET("api/v1/app/investor/projects")
    suspend fun myProjects(): ItemList<MyProject>

    @GET("api/v1/app/investor/projects/{company}/{id}")
    suspend fun myProject(@Path("company") company: Long, @Path("id") id: Long): MyProjectDetail

    @GET("api/v1/app/investor/payouts")
    suspend fun payouts(): ItemList<PayoutRow>

    @GET("api/v1/app/investor/statement")
    suspend fun statement(): ItemList<StatementLine>

    @GET("api/v1/app/investor/documents")
    suspend fun documents(): ItemList<DocumentRow>

    @Streaming
    @GET("api/v1/app/investor/documents/{company}/{id}/download")
    suspend fun downloadDocument(@Path("company") company: Long, @Path("id") id: Long): Response<ResponseBody>

    @GET("api/v1/app/investor/notifications")
    suspend fun investorNotifications(): ItemList<NotificationRow>

    // Investor Portal phase 2: I12 My businesses, I7 Requests
    @GET("api/v1/app/investor/businesses")
    suspend fun myBusinesses(): ItemList<BusinessRow>

    @GET("api/v1/app/investor/requests")
    suspend fun myRequests(): ItemList<MyRequestRow>

    @GET("api/v1/app/investor/requests/options")
    suspend fun requestOptions(): RequestOptions

    @POST("api/v1/app/investor/requests")
    suspend fun sendRequest(@Body body: NewInvestorRequest): OkMessage

    @POST("api/v1/app/investor/requests/{company}/{id}/cancel")
    suspend fun cancelRequest(@Path("company") company: Long, @Path("id") id: Long): OkMessage

    // I9 Support, I10 Profile / payment accounts / nominees
    @GET("api/v1/app/investor/support")
    suspend fun mySupport(): InvestorSupportList

    @GET("api/v1/app/investor/support/{company}/{id}")
    suspend fun mySupportThread(@Path("company") company: Long, @Path("id") id: Long): ThreadDetail

    @POST("api/v1/app/investor/support")
    suspend fun askSupport(@Body body: NewSupportQuestion): OkMessage

    @POST("api/v1/app/investor/support/{company}/{id}/reply")
    suspend fun replyMySupport(@Path("company") company: Long, @Path("id") id: Long, @Body body: ReplyRequest): OkMessage

    @GET("api/v1/app/investor/account")
    suspend fun myAccount(): InvestorAccountDetails

    @POST("api/v1/app/investor/account/payment-accounts")
    suspend fun addPaymentAccount(@Body body: NewPaymentAccount): OkMessage

    // I11 KYC and I6 Agreements
    @GET("api/v1/app/investor/kyc")
    suspend fun myKyc(): KycList

    @Multipart
    @POST("api/v1/app/investor/kyc")
    suspend fun sendKyc(@PartMap fields: Map<String, @JvmSuppressWildcards RequestBody>, @Part pictures: List<MultipartBody.Part>): OkMessage

    @GET("api/v1/app/investor/agreements")
    suspend fun myAgreements(): AgreementList

    @POST("api/v1/app/investor/agreements/{company}/{id}/accept")
    suspend fun acceptAgreement(@Path("company") company: Long, @Path("id") id: Long): OkMessage
    // I8 Feed
    @GET("api/v1/app/investor/feed")
    suspend fun investorFeed(): InvestorFeedList

    @POST("api/v1/app/investor/feed/{company}/{post}/like")
    suspend fun toggleFeedLike(@Path("company") company: Long, @Path("post") post: Long): FeedLikeResponse

    @POST("api/v1/app/investor/feed/{company}/{post}/comments")
    suspend fun addFeedComment(@Path("company") company: Long, @Path("post") post: Long, @Body body: FeedCommentRequest): FeedCommentResponse

    @POST("api/v1/app/investor/feed/{company}/comments/{comment}/delete")
    suspend fun deleteFeedComment(@Path("company") company: Long, @Path("comment") comment: Long): OkMessage

    @GET
    suspend fun feedImage(@Url url: String): Response<ResponseBody>
}

// ---- Investor Portal phase 2 DTOs (I12 My businesses, I7 Requests) ----

/** One business the person invests in; figures are that company's own, in its own currency. */
@Serializable
data class BusinessRow(
    @SerialName("company_id") val companyId: Long,
    val name: String,
    val currency: String = "BDT",
    val current: Boolean = false,
    val investor: Boolean = false,
    val partner: Boolean = false,
    @SerialName("capital_at_work") val capitalAtWork: String = "0.00",
    @SerialName("total_invested") val totalInvested: String = "0.00",
    @SerialName("profit_received") val profitReceived: String = "0.00",
    @SerialName("profit_pending") val profitPending: String = "0.00",
    @SerialName("commission_due") val commissionDue: String = "0.00",
)

/** One of the person's own requests and the company's answer. */
@Serializable
data class MyRequestRow(
    @SerialName("company_id") val companyId: Long,
    val id: Long,
    val company: String = "",
    val currency: String = "BDT",
    val type: String,
    @SerialName("type_label") val typeLabel: String = "",
    val about: String = "",
    val amount: String? = null,
    val status: String = "",
    @SerialName("status_label") val statusLabel: String = "",
    val answer: String? = null,
    @SerialName("created_at") val createdAt: String? = null,
    @SerialName("can_cancel") val canCancel: Boolean = false,
)

/** The new-request form's choices; every target / payout key is "<company id>:<key>". */
@Serializable
data class RequestOptions(
    val types: List<Choice> = emptyList(),
    val targets: List<Choice> = emptyList(),
    @SerialName("withdrawal_targets") val withdrawalTargets: List<Choice> = emptyList(),
    val payouts: List<Choice> = emptyList(),
    val elections: List<Choice> = emptyList(),
    @SerialName("payment_methods") val paymentMethods: List<Choice> = emptyList(),
)

@Serializable
data class NewInvestorRequest(
    val type: String,
    val target: String? = null,
    val amount: String? = null,
    @SerialName("payment_method") val paymentMethod: String? = null,
    @SerialName("payment_reference") val paymentReference: String? = null,
    @SerialName("sent_on") val sentOn: String? = null,
    @SerialName("settlement_payout_id") val settlementPayoutId: String? = null,
    val election: String? = null,
    @SerialName("next_target") val nextTarget: String? = null,
    val message: String? = null,
)

// ---- Investor Portal phase 2 DTOs (I9 Support, I10 Profile / payment accounts / nominees) ----

@Serializable
data class InvestorSupportList(
    val items: List<ThreadRow> = emptyList(),
    /** Companies where a new question can go (key = company id). */
    val companies: List<Choice> = emptyList(),
    /** Projects the investor has money in (key = "<company id>:<project id>"). */
    val projects: List<Choice> = emptyList(),
)

@Serializable
data class NewSupportQuestion(
    @SerialName("company_id") val companyId: Long? = null,
    @SerialName("project_id") val projectId: Long? = null,
    val subject: String,
    val body: String,
)

@Serializable
data class NomineeInfo(val name: String, val relation: String? = null, val phone: String? = null, val share: Double? = null)

@Serializable
data class RepresentativeInfo(val name: String? = null, val designation: String? = null, val phone: String? = null)

@Serializable
data class PaymentAccountRow(
    @SerialName("company_id") val companyId: Long,
    val company: String = "",
    val id: Long,
    val type: String = "bank",
    val display: String = "",
    @SerialName("account_name") val accountName: String? = null,
    val status: String = "pending",
    @SerialName("status_label") val statusLabel: String = "",
    @SerialName("rejection_reason") val rejectionReason: String? = null,
    @SerialName("is_default") val isDefault: Boolean = false,
)

@Serializable
data class InvestorAccountDetails(
    val name: String = "",
    val phone: String? = null,
    val email: String? = null,
    val address: String? = null,
    @SerialName("is_company") val isCompany: Boolean = false,
    @SerialName("investor_id_masked") val investorIdMasked: String? = null,
    @SerialName("tin_number") val tinNumber: String? = null,
    val representative: RepresentativeInfo? = null,
    val nominees: List<NomineeInfo> = emptyList(),
    @SerialName("payment_accounts") val paymentAccounts: List<PaymentAccountRow> = emptyList(),
    val companies: List<Choice> = emptyList(),
    @SerialName("mfs_providers") val mfsProviders: List<Choice> = emptyList(),
)

@Serializable
data class NewPaymentAccount(
    @SerialName("company_id") val companyId: Long? = null,
    val type: String,
    @SerialName("bank_name") val bankName: String? = null,
    @SerialName("branch_name") val branchName: String? = null,
    @SerialName("routing_number") val routingNumber: String? = null,
    @SerialName("account_name") val accountName: String? = null,
    @SerialName("account_number") val accountNumber: String? = null,
    @SerialName("mfs_provider") val mfsProvider: String? = null,
    @SerialName("mfs_number") val mfsNumber: String? = null,
)

// ---- ERP Orders & Customers DTOs ----

@Serializable
data class OrderCounts(
    val all: Int = 0,
    val confirmed: Int = 0,
    val processing: Int = 0,
    val shipping: Int = 0,
    val completed: Int = 0,
)

@Serializable
data class OrderRow(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val currency: String = "BDT",
    val id: Long,
    @SerialName("order_number") val orderNumber: String,
    @SerialName("customer_name") val customerName: String = "",
    @SerialName("customer_phone") val customerPhone: String? = null,
    @SerialName("order_date") val orderDate: String? = null,
    val status: String = "",
    val stage: String = "",
    @SerialName("stage_label") val stageLabel: String = "",
    @SerialName("delivery_method") val deliveryMethod: String = "courier",
    @SerialName("delivery_status") val deliveryStatus: String = "",
    @SerialName("tracking_code") val trackingCode: String? = null,
    @SerialName("items_count") val itemsCount: Int = 0,
    @SerialName("total_amount") val totalAmount: String = "0.00",
    @SerialName("paid_amount") val paidAmount: String = "0.00",
    @SerialName("due_amount") val dueAmount: String = "0.00",
)

@Serializable
data class OrderList(
    val counts: OrderCounts = OrderCounts(),
    val items: List<OrderRow> = emptyList(),
)

@Serializable
data class OrderCourierInfo(
    val provider: String? = null,
    @SerialName("tracking_code") val trackingCode: String? = null,
    val status: String = "",
)

@Serializable
data class OrderStageOption(
    val key: String,
    val label: String,
    @SerialName("reason_required") val reasonRequired: Boolean = false,
)

@Serializable
data class OrderItemRow(
    val id: Long,
    val name: String,
    val variant: String? = null,
    val quantity: Int = 1,
    @SerialName("unit_price") val unitPrice: String = "0.00",
    val subtotal: String = "0.00",
)

@Serializable
data class OrderPaymentRow(
    val id: Long,
    val amount: String = "0.00",
    val method: String = "",
    val type: String = "",
    @SerialName("paid_at") val paidAt: String? = null,
    val note: String? = null,
)

@Serializable
data class OrderDetail(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val currency: String = "BDT",
    val id: Long,
    @SerialName("order_number") val orderNumber: String,
    @SerialName("order_date") val orderDate: String? = null,
    val status: String = "",
    val stage: String = "",
    @SerialName("stage_label") val stageLabel: String = "",
    @SerialName("delivery_method") val deliveryMethod: String = "courier",
    @SerialName("delivery_status") val deliveryStatus: String = "",
    val note: String? = null,
    @SerialName("customer_id") val customerId: Long? = null,
    @SerialName("customer_name") val customerName: String = "",
    @SerialName("customer_phone") val customerPhone: String? = null,
    @SerialName("customer_address") val customerAddress: String? = null,
    val subtotal: String = "0.00",
    val discount: String = "0.00",
    @SerialName("shipping_fee") val shippingFee: String = "0.00",
    @SerialName("total_amount") val totalAmount: String = "0.00",
    @SerialName("paid_amount") val paidAmount: String = "0.00",
    @SerialName("due_amount") val dueAmount: String = "0.00",
    val courier: OrderCourierInfo? = null,
    @SerialName("can_update") val canUpdate: Boolean = false,
    @SerialName("can_book_courier") val canBookCourier: Boolean = false,
    @SerialName("can_handover") val canHandover: Boolean = false,
    @SerialName("courier_providers") val courierProviders: List<CourierProviderOption> = emptyList(),
    @SerialName("allowed_stages") val allowedStages: List<OrderStageOption> = emptyList(),
    @SerialName("payment_methods") val paymentMethods: List<Choice> = emptyList(),
    val items: List<OrderItemRow> = emptyList(),
    val payments: List<OrderPaymentRow> = emptyList(),
)

@Serializable
data class OrderStageRequest(val stage: String, val reason: String? = null)

@Serializable
data class OrderPaymentRequest(val amount: String, val method: String, val note: String? = null)

@Serializable
data class CustomerRow(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val currency: String = "BDT",
    val id: Long,
    val name: String,
    val phone: String? = null,
    val address: String? = null,
    @SerialName("customer_type") val customerType: String = "regular",
    @SerialName("orders_count") val ordersCount: Int = 0,
    @SerialName("due_amount") val dueAmount: String = "0.00",
)

@Serializable
data class CustomerOrderRef(
    val id: Long,
    @SerialName("order_number") val orderNumber: String,
    @SerialName("order_date") val orderDate: String? = null,
    val stage: String = "",
    @SerialName("stage_label") val stageLabel: String = "",
    @SerialName("total_amount") val totalAmount: String = "0.00",
    @SerialName("due_amount") val dueAmount: String = "0.00",
)

@Serializable
data class CustomerDetail(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val currency: String = "BDT",
    val id: Long,
    val name: String,
    val phone: String? = null,
    val email: String? = null,
    val address: String? = null,
    @SerialName("customer_type") val customerType: String = "regular",
    @SerialName("orders_count") val ordersCount: Int = 0,
    @SerialName("total_purchased") val totalPurchased: String = "0.00",
    @SerialName("total_paid") val totalPaid: String = "0.00",
    @SerialName("due_amount") val dueAmount: String = "0.00",
    @SerialName("can_record_payment") val canRecordPayment: Boolean = false,
    val accounts: List<SimpleAccount> = emptyList(),
    @SerialName("payment_methods") val paymentMethods: List<Choice> = emptyList(),
    @SerialName("recent_orders") val recentOrders: List<CustomerOrderRef> = emptyList(),
)

@Serializable
data class CourierProviderOption(val id: Long, val name: String, val driver: String = "")

@Serializable
data class SimpleAccount(val id: Long, val name: String)

@Serializable
data class ProductVariantOption(val id: Long, val label: String, val price: String = "0.00", val stock: Int = 0)

@Serializable
data class OrderProductOption(
    val id: Long,
    val name: String,
    val sku: String? = null,
    val price: String = "0.00",
    val stock: Int = 0,
    val variants: List<ProductVariantOption> = emptyList(),
)

@Serializable
data class OrderCustomerOption(val id: Long, val name: String, val phone: String? = null, val address: String? = null)

@Serializable
data class OrderCompanyOption(val id: Long, val name: String, val currency: String = "BDT")

@Serializable
data class OrderCreateOptions(
    @SerialName("company_id") val companyId: Long = 0,
    @SerialName("company_name") val companyName: String = "",
    val currency: String = "BDT",
    val companies: List<OrderCompanyOption> = emptyList(),
    val products: List<OrderProductOption> = emptyList(),
    val customers: List<OrderCustomerOption> = emptyList(),
    @SerialName("delivery_methods") val deliveryMethods: List<Choice> = emptyList(),
    @SerialName("payment_methods") val paymentMethods: List<Choice> = emptyList(),
)

@Serializable
data class CreateOrderItemRequest(
    @SerialName("product_id") val productId: Long,
    @SerialName("product_variant_id") val productVariantId: Long? = null,
    val quantity: Int,
    @SerialName("unit_price") val unitPrice: String? = null,
)

@Serializable
data class CreateOrderRequest(
    @SerialName("customer_id") val customerId: Long? = null,
    @SerialName("customer_name") val customerName: String? = null,
    @SerialName("customer_phone") val customerPhone: String? = null,
    @SerialName("customer_address") val customerAddress: String? = null,
    @SerialName("delivery_method") val deliveryMethod: String,
    @SerialName("shipping_fee") val shippingFee: String? = null,
    val discount: String? = null,
    @SerialName("advance_amount") val advanceAmount: String? = null,
    @SerialName("advance_method") val advanceMethod: String? = null,
    val note: String? = null,
    val items: List<CreateOrderItemRequest>,
)

@Serializable
data class BookCourierRequest(@SerialName("provider_id") val providerId: Long, val note: String? = null)

@Serializable
data class HandoverRequest(val reference: String? = null)

@Serializable
data class CustomerPaymentRequest(
    val amount: String,
    @SerialName("account_id") val accountId: Long,
    val method: String,
    val reference: String? = null,
    val note: String? = null,
)

// ---- ERP Inventory, Purchases & Suppliers DTOs ----

@Serializable
data class WarehouseOption(
    @SerialName("company_id") val companyId: Long,
    val id: Long,
    val name: String,
)

@Serializable
data class StockRow(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val currency: String = "BDT",
    val id: Long,
    val name: String,
    val sku: String? = null,
    val stock: Int = 0,
    @SerialName("reorder_level") val reorderLevel: Int = 0,
    @SerialName("is_low_stock") val isLowStock: Boolean = false,
    val price: String = "0.00",
    @SerialName("can_update") val canUpdate: Boolean = false,
    /** The product's website picture (owner 2026-12-15); null = the card shows no picture. */
    @SerialName("image_url") val imageUrl: String? = null,
    /** The website's short description, one plain line. */
    @SerialName("short_description") val shortDescription: String? = null,
)

@Serializable
data class StockList(
    @SerialName("in_stock_count") val inStockCount: Int = 0,
    @SerialName("low_stock_count") val lowStockCount: Int = 0,
    @SerialName("can_update") val canUpdate: Boolean = false,
    val warehouses: List<WarehouseOption> = emptyList(),
    val categories: List<StockCategory> = emptyList(),
    @SerialName("damage_sources") val damageSources: List<Choice> = emptyList(),
    val items: List<StockRow> = emptyList(),
)

/** A product category of the chosen company, with how many active products it holds (owner 2026-12-13). */
@Serializable
data class StockCategory(
    @SerialName("company_id") val companyId: Long = 0,
    val id: Long,
    val name: String = "",
    val count: Int = 0,
)

@Serializable
data class AdjustStockRequest(
    @SerialName("product_id") val productId: Long,
    @SerialName("warehouse_id") val warehouseId: Long? = null,
    val type: String,
    val quantity: Int,
    @SerialName("damage_source") val damageSource: String? = null,
    val reason: String,
    val note: String? = null,
)

@Serializable
data class TransferStockRequest(
    @SerialName("product_id") val productId: Long,
    @SerialName("from_warehouse_id") val fromWarehouseId: Long,
    @SerialName("to_warehouse_id") val toWarehouseId: Long,
    val quantity: Int,
    val note: String? = null,
)

@Serializable
data class PurchaseRow(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val currency: String = "BDT",
    val id: Long,
    @SerialName("purchase_number") val purchaseNumber: String,
    @SerialName("supplier_name") val supplierName: String = "",
    @SerialName("purchase_date") val purchaseDate: String? = null,
    val status: String = "",
    @SerialName("status_label") val statusLabel: String = "",
    @SerialName("in_transit") val inTransit: Boolean = false,
    @SerialName("items_count") val itemsCount: Int = 0,
    @SerialName("total_amount") val totalAmount: String = "0.00",
    @SerialName("due_amount") val dueAmount: String = "0.00",
)

@Serializable
data class PurchaseFlowStep(val key: String, val label: String, val done: Boolean = false)

@Serializable
data class PurchaseItemRow(val id: Long, val name: String, val quantity: Int = 0, @SerialName("unit_cost") val unitCost: String = "0.00")

@Serializable
data class PurchaseShipmentRow(
    val id: Long,
    @SerialName("tracking_number") val trackingNumber: String? = null,
    val carrier: String? = null,
    val status: String = "",
    @SerialName("estimated_arrival") val estimatedArrival: String? = null,
)

@Serializable
data class PurchaseDetail(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val currency: String = "BDT",
    val id: Long,
    @SerialName("purchase_number") val purchaseNumber: String,
    @SerialName("purchase_date") val purchaseDate: String? = null,
    @SerialName("supplier_name") val supplierName: String = "",
    @SerialName("supplier_phone") val supplierPhone: String? = null,
    @SerialName("warehouse_name") val warehouseName: String? = null,
    val status: String = "",
    @SerialName("status_label") val statusLabel: String = "",
    @SerialName("total_amount") val totalAmount: String = "0.00",
    @SerialName("paid_amount") val paidAmount: String = "0.00",
    @SerialName("due_amount") val dueAmount: String = "0.00",
    @SerialName("can_update") val canUpdate: Boolean = false,
    @SerialName("allowed_transitions") val allowedTransitions: List<Choice> = emptyList(),
    val flow: List<PurchaseFlowStep> = emptyList(),
    val items: List<PurchaseItemRow> = emptyList(),
    val shipments: List<PurchaseShipmentRow> = emptyList(),
)

@Serializable
data class AdvancePurchaseRequest(val status: String, val note: String? = null)

@Serializable
data class SupplierRow(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val currency: String = "BDT",
    val id: Long,
    val name: String,
    @SerialName("company_label") val companyLabel: String? = null,
    val phone: String? = null,
    val email: String? = null,
    val balance: String = "0.00",
)

// ---- ERP Products DTOs ----

@Serializable
data class ProductRow(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val currency: String = "BDT",
    val id: Long,
    val name: String,
    val sku: String? = null,
    @SerialName("category_name") val categoryName: String? = null,
    @SerialName("cost_price") val costPrice: String = "0.00",
    @SerialName("sale_price") val salePrice: String = "0.00",
    val stock: Int = 0,
    @SerialName("reorder_level") val reorderLevel: Int = 0,
    @SerialName("is_low_stock") val isLowStock: Boolean = false,
    val status: String = "available",
    @SerialName("is_active") val isActive: Boolean = true,
    @SerialName("image_url") val imageUrl: String? = null,
    @SerialName("category_id") val categoryId: Long? = null,
)

@Serializable
data class ProductList(
    @SerialName("can_create") val canCreate: Boolean = false,
    @SerialName("can_update") val canUpdate: Boolean = false,
    val items: List<ProductRow> = emptyList(),
)

@Serializable
data class CategoryOption(
    @SerialName("company_id") val companyId: Long,
    val id: Long,
    val name: String,
)

@Serializable
data class ProductCategoriesResponse(
    val companies: List<OrderCompanyOption> = emptyList(),
    val categories: List<CategoryOption> = emptyList(),
    val statuses: List<Choice> = emptyList(),
)

@Serializable
data class ProductVariantDetail(
    val id: Long,
    val name: String,
    val sku: String? = null,
    val price: String = "0.00",
    val stock: Int = 0,
)

@Serializable
data class ProductDetail(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val currency: String = "BDT",
    val id: Long,
    val name: String,
    @SerialName("name_bn") val nameBn: String? = null,
    val sku: String? = null,
    val barcode: String? = null,
    val unit: String = "pcs",
    @SerialName("category_id") val categoryId: Long? = null,
    @SerialName("category_name") val categoryName: String? = null,
    @SerialName("cost_price") val costPrice: String = "0.00",
    @SerialName("sale_price") val salePrice: String = "0.00",
    val stock: Int = 0,
    @SerialName("reorder_level") val reorderLevel: Int = 0,
    val status: String = "available",
    @SerialName("status_label") val statusLabel: String = "",
    @SerialName("is_active") val isActive: Boolean = true,
    val description: String? = null,
    @SerialName("image_url") val imageUrl: String? = null,
    @SerialName("can_update") val canUpdate: Boolean = false,
    val variants: List<ProductVariantDetail> = emptyList(),
)

@Serializable
data class UpdateProductRequest(
    val name: String? = null,
    @SerialName("name_bn") val nameBn: String? = null,
    val sku: String? = null,
    @SerialName("cost_price") val costPrice: String? = null,
    @SerialName("sale_price") val salePrice: String? = null,
    @SerialName("reorder_level") val reorderLevel: Int? = null,
    val status: String? = null,
    @SerialName("is_active") val isActive: Boolean? = null,
    val description: String? = null,
)

data class NewProductForm(
    val name: String,
    val nameBn: String = "",
    val sku: String = "",
    val categoryId: Long? = null,
    val costPrice: String,
    val salePrice: String,
    val openingStock: String = "",
    val reorderLevel: String = "5",
    val status: String = "available",
    val description: String = "",
    val photo: Photo? = null,
)

// ---- ERP Sales Reports DTOs ----

@Serializable
data class TopProductRow(val name: String, val quantity: Int = 0, val revenue: String = "0.00")

@Serializable
data class CompanySalesReport(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val currency: String = "BDT",
    @SerialName("period_sales") val periodSales: String = "0.00",
    @SerialName("period_orders") val periodOrders: Int = 0,
    @SerialName("sales_today") val salesToday: String = "0.00",
    @SerialName("collections_today") val collectionsToday: String = "0.00",
    @SerialName("expenses_today") val expensesToday: String = "0.00",
    @SerialName("customer_due") val customerDue: String = "0.00",
    @SerialName("supplier_due") val supplierDue: String = "0.00",
    @SerialName("account_balance") val accountBalance: String = "0.00",
    @SerialName("low_stock_count") val lowStockCount: Int = 0,
    @SerialName("purchases_in_progress") val purchasesInProgress: Int = 0,
    @SerialName("storefront_pending") val storefrontPending: Int = 0,
    @SerialName("top_products") val topProducts: List<TopProductRow> = emptyList(),
)

@Serializable
data class SalesReportResponse(
    val period: String = "today",
    val from: String = "",
    val to: String = "",
    val companies: List<CompanySalesReport> = emptyList(),
)

// ---- O21 Website DTOs ----

/** One website of a company. type: "store" (Blade storefront) or "nextjs" (main site). */
@Serializable
data class WebsiteSite(
    val type: String,
    val domain: String? = null,
    val online: Boolean = false,
    /** Did the site answer over the internet just now (server, kept 5 min)? null = not asked. */
    val reachable: Boolean? = null,
) {
    /** Switched on, has an address, and not known to be silent (a server before 2026-12-13 sends no `reachable`). */
    val live: Boolean get() = online && !domain.isNullOrBlank() && reachable != false
}

@Serializable
data class CompanyWebsite(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    /** The company's logo from the ERP (owner 2026-12-14); null = none yet, the initials show. */
    @SerialName("logo_url") val logoUrl: String? = null,
    val currency: String = "BDT",
    val sites: List<WebsiteSite> = emptyList(),
    @SerialName("orders_today") val ordersToday: Int = 0,
    @SerialName("orders_today_amount") val ordersTodayAmount: String = "0.00",
    @SerialName("pending_orders") val pendingOrders: Int = 0,
    @SerialName("pending_amount") val pendingAmount: String = "0.00",
)

@Serializable
data class WebsiteResponse(val companies: List<CompanyWebsite> = emptyList())

// ---- ERP Courier & Fraud Check DTOs ----

@Serializable
data class CourierBookingRow(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val currency: String = "BDT",
    val id: Long,
    @SerialName("order_id") val orderId: Long? = null,
    @SerialName("order_number") val orderNumber: String = "",
    val provider: String = "",
    @SerialName("tracking_id") val trackingId: String? = null,
    @SerialName("recipient_name") val recipientName: String = "",
    @SerialName("recipient_phone") val recipientPhone: String? = null,
    @SerialName("cod_amount") val codAmount: String = "0.00",
    val status: String = "",
    @SerialName("status_label") val statusLabel: String = "",
    @SerialName("booked_at") val bookedAt: String? = null,
    @SerialName("can_sync") val canSync: Boolean = false,
)

@Serializable
data class FraudCourierStat(val name: String, val total: Int = 0, val delivered: Int = 0, val cancelled: Int = 0, val ratio: Double? = null)

@Serializable
data class FraudLocalOrders(val total: Int = 0, val completed: Int = 0, val cancelled: Int = 0, val returned: Int = 0)

@Serializable
data class FraudCheckResponse(
    val phone: String = "",
    @SerialName("overall_ratio") val overallRatio: Double? = null,
    val couriers: List<FraudCourierStat> = emptyList(),
    @SerialName("local_orders") val localOrders: FraudLocalOrders = FraudLocalOrders(),
)

@Serializable
data class CourierReturnRow(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val id: Long,
    @SerialName("order_number") val orderNumber: String = "",
    @SerialName("tracking_id") val trackingId: String? = null,
    val provider: String = "",
    val reason: String? = null,
    val status: String = "",
    @SerialName("status_label") val statusLabel: String = "",
    @SerialName("requested_at") val requestedAt: String? = null,
    @SerialName("can_complete") val canComplete: Boolean = false,
)

// ---- ERP Email & SMS DTOs ----

@Serializable
data class MailboxOption(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val id: Long,
    val name: String,
    val address: String,
    /** "Alert staff on new mail" (the web's Email inbox settings switch). */
    val notify: Boolean = true,
    @SerialName("can_change_notify") val canChangeNotify: Boolean = false,
    /** The company's logo (company logo, else the website's), for the e-mail company switch (owner 2026-12-15). */
    @SerialName("company_logo_url") val companyLogoUrl: String? = null,
)

@Serializable
data class EmailAttachmentRow(val id: Long, val filename: String = "", val mime: String = "", val size: Long = 0)

@Serializable
data class EmailThreadRow(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val id: Long,
    @SerialName("mailbox_name") val mailboxName: String = "",
    val subject: String = "",
    val snippet: String = "",
    @SerialName("contact_name") val contactName: String? = null,
    @SerialName("contact_email") val contactEmail: String? = null,
    @SerialName("unread_count") val unreadCount: Int = 0,
    @SerialName("last_message_at") val lastMessageAt: String? = null,
    @SerialName("mailbox_id") val mailboxId: Long? = null,
)

@Serializable
data class EmailThreadList(
    @SerialName("can_send") val canSend: Boolean = false,
    @SerialName("unread_total") val unreadTotal: Int = 0,
    val mailboxes: List<MailboxOption> = emptyList(),
    val items: List<EmailThreadRow> = emptyList(),
)

@Serializable
data class EmailMessageRow(
    val id: Long,
    val direction: String = "in",
    @SerialName("from_name") val fromName: String? = null,
    @SerialName("from_address") val fromAddress: String? = null,
    @SerialName("body_text") val bodyText: String = "",
    @SerialName("body_html") val bodyHtml: String? = null,
    val attachments: List<EmailAttachmentRow> = emptyList(),
    val status: String = "",
    @SerialName("sent_at") val sentAt: String? = null,
)

@Serializable
data class EmailThreadDetail(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val id: Long,
    @SerialName("mailbox_name") val mailboxName: String = "",
    val subject: String = "",
    @SerialName("contact_name") val contactName: String? = null,
    @SerialName("contact_email") val contactEmail: String? = null,
    @SerialName("can_reply") val canReply: Boolean = false,
    val messages: List<EmailMessageRow> = emptyList(),
)

@Serializable
data class EmailReplyRequest(val body: String)

@Serializable
data class MailboxNotifyRequest(val on: Boolean)

/** A file picked on the phone to send with an e-mail. */
class MailFile(val name: String, val mime: String, val bytes: ByteArray)

@Serializable
data class ComposeEmailRequest(@SerialName("mailbox_id") val mailboxId: Long, val to: String, val subject: String, val body: String)

@Serializable
data class SmsLogRow(
    @SerialName("company_name") val companyName: String = "",
    val id: Long,
    val phone: String = "",
    val kind: String = "",
    val status: String = "",
    @SerialName("created_at") val createdAt: String? = null,
)

@Serializable
data class BroadcastRow(
    @SerialName("company_name") val companyName: String = "",
    val id: Long,
    val name: String = "",
    val channel: String = "",
    val status: String = "",
    @SerialName("sent_count") val sentCount: Int = 0,
)

@Serializable
data class SmsSummaryResponse(
    @SerialName("sent_today") val sentToday: Int = 0,
    @SerialName("failed_today") val failedToday: Int = 0,
    val logs: List<SmsLogRow> = emptyList(),
    val broadcasts: List<BroadcastRow> = emptyList(),
)

// ---- ERP Resellers DTOs ----

@Serializable
data class ResellerRow(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val currency: String = "BDT",
    val id: Long,
    val name: String,
    @SerialName("business_name") val businessName: String? = null,
    val phone: String? = null,
    val status: String = "",
    @SerialName("status_label") val statusLabel: String = "",
    @SerialName("orders_count") val ordersCount: Int = 0,
    @SerialName("deposit_balance") val depositBalance: String = "0.00",
    @SerialName("can_approve") val canApprove: Boolean = false,
    @SerialName("can_reject") val canReject: Boolean = false,
)

@Serializable
data class ResellerPayoutRow(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val currency: String = "BDT",
    val id: Long,
    @SerialName("reseller_name") val resellerName: String = "",
    @SerialName("reseller_phone") val resellerPhone: String? = null,
    val amount: String = "0.00",
    val method: String = "",
    @SerialName("account_details") val accountDetails: String = "",
    val status: String = "",
    @SerialName("status_label") val statusLabel: String = "",
    @SerialName("requested_at") val requestedAt: String? = null,
    @SerialName("can_approve") val canApprove: Boolean = false,
    @SerialName("can_reject") val canReject: Boolean = false,
)

// I8 Feed

@Serializable
data class InvestorFeedComment(
    val id: Long,
    val author: String = "",
    val body: String = "",
    val mine: Boolean = false,
    @SerialName("created_at") val createdAt: String? = null,
)

@Serializable
data class InvestorFeedPost(
    @SerialName("company_id") val companyId: Long,
    val company: String = "",
    val id: Long,
    val kind: String = "post",
    val title: String? = null,
    val body: String = "",
    @SerialName("link_url") val linkUrl: String? = null,
    @SerialName("is_pinned") val isPinned: Boolean = false,
    @SerialName("published_at") val publishedAt: String? = null,
    @SerialName("likes_count") val likesCount: Int = 0,
    @SerialName("liked_by_me") val likedByMe: Boolean = false,
    @SerialName("comments_enabled") val commentsEnabled: Boolean = true,
    val images: List<String> = emptyList(),
    val comments: List<InvestorFeedComment> = emptyList(),
)

@Serializable
data class InvestorFeedList(
    @SerialName("ims_live") val imsLive: Boolean = true,
    val items: List<InvestorFeedPost> = emptyList(),
)

@Serializable
data class FeedLikeResponse(
    val ok: Boolean = true,
    val liked: Boolean = false,
    @SerialName("likes_count") val likesCount: Int = 0,
)

@Serializable
data class FeedCommentRequest(val body: String)

@Serializable
data class FeedCommentResponse(
    val ok: Boolean = true,
    val comment: InvestorFeedComment? = null,
)

/** This phone, as the sign-in protection sees it: app version + model, a random id per install, and its known-device token. */
class DeviceIdentity(val userAgent: String, val installId: String, val deviceToken: () -> String?)

object ApiFactory {
    val json = Json { ignoreUnknownKeys = true; explicitNulls = false; coerceInputValues = true }

    /**
     * [device]: who this phone is when signing in (owner report 2026-12-14). Every copy of the app
     * looked like one client to the server, so other people's wrong passwords locked everyone out.
     */
    fun create(baseUrl: String, device: DeviceIdentity? = null, token: () -> String?): ImsApi {
        val client = OkHttpClient.Builder()
            .connectTimeout(15, TimeUnit.SECONDS)
            .readTimeout(30, TimeUnit.SECONDS)
            .addInterceptor { chain ->
                val b = chain.request().newBuilder()
                    .header("Accept", "application/json")
                    .header("Accept-Language", AppLanguage.activeTag)
                token()?.let { b.header("Authorization", "Bearer $it") }
                device?.let { d ->
                    b.header("User-Agent", d.userAgent).header("X-App-Install", d.installId)
                    // The known-device token goes only to the sign-in calls.
                    if (chain.request().url.encodedPath.contains("/auth/")) d.deviceToken()?.let { b.header("X-Device-Token", it) }
                }
                val request = b.build()
                val response = chain.proceed(request)
                if (response.isSuccessful && request.method != "GET" && request.method != "HEAD" && request.method != "OPTIONS") {
                    AppCache.markStale()
                }
                response
            }
            .build()
        return Retrofit.Builder()
            .baseUrl(if (baseUrl.endsWith("/")) baseUrl else "$baseUrl/")
            .client(client)
            .addConverterFactory(json.asConverterFactory("application/json".toMediaType()))
            .build()
            .create(ImsApi::class.java)
    }
}

// ---- I11 KYC and I6 Agreements ----

@Serializable
data class KycList(val items: List<KycItem> = emptyList())

@Serializable
data class KycItem(
    @SerialName("company_id") val companyId: Long,
    val company: String = "",
    val status: String = "not_submitted",
    @SerialName("status_label") val statusLabel: String = "",
    val note: String? = null,
    @SerialName("can_send") val canSend: Boolean = false,
    @SerialName("needs_nid_number") val needsNidNumber: Boolean = false,
    @SerialName("needs_date_of_birth") val needsDateOfBirth: Boolean = false,
)

/** The three KYC pictures (JPEG) and the details the web form asks for only when missing. */
class KycForm(val companyId: Long, val nidFront: Photo, val nidBack: Photo, val selfie: Photo, val nidNumber: String = "", val dateOfBirth: String = "")

@Serializable
data class AgreementList(val waiting: List<AgreementRow> = emptyList(), val accepted: List<AgreementRow> = emptyList())

@Serializable
data class AgreementRow(
    @SerialName("company_id") val companyId: Long,
    val company: String = "",
    val id: Long,
    val title: String = "",
    val version: Int = 0,
    val body: String = "",
    @SerialName("accepted_at") val acceptedAt: String? = null,
)

// ---- Warehouse (W1–W6) ----

@Serializable
data class WarehouseCompanySummary(
    val id: Long,
    val name: String = "",
    val currency: String = "BDT",
    @SerialName("in_transit_count") val inTransitCount: Int = 0,
    @SerialName("draft_count") val draftCount: Int = 0,
    @SerialName("running_count") val runningCount: Int = 0,
    @SerialName("open_lc_count") val openLcCount: Int = 0,
    @SerialName("has_trade_portal") val hasTradePortal: Boolean = false,
    /** The company's own logo (ERP → Companies → Branding and Contact), as on the Website switch. */
    @SerialName("logo_url") val logoUrl: String? = null,
)

@Serializable
data class WarehouseHome(
    @SerialName("selected_company_id") val selectedCompanyId: Long? = null,
    @SerialName("in_transit_count") val inTransitCount: Int = 0,
    @SerialName("at_port_count") val atPortCount: Int = 0,
    @SerialName("open_lc_count") val openLcCount: Int = 0,
    @SerialName("stock_items_count") val stockItemsCount: Int = 0,
    @SerialName("low_stock_count") val lowStockCount: Int = 0,
    // CEO-031: the low ones split; null from an older server, then only the low count is shown.
    @SerialName("out_of_stock_count") val outOfStockCount: Int? = null,
    @SerialName("running_low_count") val runningLowCount: Int? = null,
    @SerialName("active_shipments_count") val activeShipmentsCount: Int = 0,
    @SerialName("late_count") val lateCount: Int = 0,
    @SerialName("port_overdue_count") val portOverdueCount: Int = 0,
    @SerialName("port_free_days") val portFreeDays: Int = 4,
    @SerialName("money_in_imports") val moneyInImports: List<MoneyAmount> = emptyList(),
    @SerialName("can_imports") val canImports: Boolean = false,
    @SerialName("can_create_purchase") val canCreatePurchase: Boolean = false,
    @SerialName("can_lc") val canLc: Boolean = false,
    @SerialName("can_create_lc") val canCreateLc: Boolean = false,
    @SerialName("can_landed_cost") val canLandedCost: Boolean = false,
    @SerialName("can_shipments") val canShipments: Boolean = false,
    @SerialName("can_stock") val canStock: Boolean = false,
    @SerialName("can_suppliers") val canSuppliers: Boolean = false,
    val companies: List<WarehouseCompanySummary> = emptyList(),
    @SerialName("active_imports") val activeImports: List<WarehouseImportRow> = emptyList(),
)

@Serializable
data class WarehouseImportList(
    @SerialName("selected_company_id") val selectedCompanyId: Long? = null,
    @SerialName("can_create") val canCreate: Boolean = false,
    @SerialName("total_count") val totalCount: Int = 0,
    @SerialName("in_transit_count") val inTransitCount: Int = 0,
    @SerialName("at_port_count") val atPortCount: Int = 0,
    @SerialName("received_count") val receivedCount: Int = 0,
    val companies: List<WarehouseCompanySummary> = emptyList(),
    val items: List<WarehouseImportRow> = emptyList(),
)

@Serializable
data class WarehouseImportRow(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val currency: String = "BDT",
    val id: Long,
    @SerialName("purchase_number") val purchaseNumber: String = "",
    @SerialName("supplier_name") val supplierName: String = "",
    @SerialName("purchase_date") val purchaseDate: String? = null,
    val status: String = "",
    @SerialName("status_label") val statusLabel: String = "",
    @SerialName("step_index") val stepIndex: Int = 0,
    @SerialName("total_steps") val totalSteps: Int = 8,
    @SerialName("progress_percent") val progressPercent: Int = 0,
    @SerialName("in_transit") val inTransit: Boolean = false,
    @SerialName("at_port") val atPort: Boolean = false,
    @SerialName("port_of_loading") val portOfLoading: String? = null,
    @SerialName("port_of_discharge") val portOfDischarge: String? = null,
    @SerialName("lc_number") val lcNumber: String? = null,
    @SerialName("lc_file_id") val lcFileId: Long? = null,
    @SerialName("lc_stage") val lcStage: String? = null,
    @SerialName("lc_stage_label") val lcStageLabel: String? = null,
    @SerialName("items_count") val itemsCount: Int = 0,
    @SerialName("total_amount") val totalAmount: String = "0.00",
    @SerialName("due_amount") val dueAmount: String = "0.00",
    val eta: String? = null,
    val late: Boolean = false,
    @SerialName("days_late") val daysLate: Int = 0,
    @SerialName("at_port_since") val atPortSince: String? = null,
    @SerialName("days_at_port") val daysAtPort: Int = 0,
    @SerialName("port_overdue") val portOverdue: Boolean = false,
)

@Serializable
data class WarehouseFlowStep(
    @SerialName("step_number") val stepNumber: Int = 1,
    val key: String = "",
    val label: String = "",
    val done: Boolean = false,
    val current: Boolean = false,
    @SerialName("changed_by") val changedBy: String? = null,
    @SerialName("changed_at") val changedAt: String? = null,
    val note: String? = null,
    /** Papers that belong to this step (owner 2026-12-10): pi, payment, lc_copy, tt_copy, factory_documents, pl. */
    val papers: List<String> = emptyList(),
)

/** One paper of an import's journey: the bank's LC / TT copy, factory documents, other. */
@Serializable
data class WarehouseImportPaper(
    val id: Long = 0,
    val kind: String = "",
    @SerialName("kind_label") val kindLabel: String = "",
    val label: String? = null,
    val filename: String = "",
    val mime: String = "",
    val size: Long = 0,
    @SerialName("from_email") val fromEmail: Boolean = false,
    @SerialName("uploaded_by") val uploadedBy: String? = null,
    @SerialName("created_at") val createdAt: String? = null,
)

@Serializable
data class WarehouseHistoryRow(
    val id: Long = 0,
    @SerialName("from_status") val fromStatus: String? = null,
    @SerialName("from_label") val fromLabel: String? = null,
    @SerialName("to_status") val toStatus: String = "",
    @SerialName("to_label") val toLabel: String = "",
    val note: String? = null,
    @SerialName("changed_by") val changedBy: String? = null,
    @SerialName("created_at") val createdAt: String? = null,
)

@Serializable
data class WarehousePurchaseDoc(
    val type: String = "",
    val title: String = "",
    val number: String? = null,
    val ready: Boolean = false,
    @SerialName("missing_reason") val missingReason: String? = null,
)

@Serializable
data class WarehouseImportItem(
    val id: Long = 0,
    val name: String = "",
    val sku: String? = null,
    val quantity: Int = 0,
    @SerialName("unit_cost") val unitCost: String = "0.00",
    @SerialName("landed_unit_cost") val landedUnitCost: String = "0.00",
    @SerialName("fob_unit_price_usd") val fobUnitPriceUsd: String? = null,
    @SerialName("hs_code") val hsCode: String? = null,
)

/** Ready e-mail text for a paper; the phone's own mail app opens with it. */
@Serializable
data class EmailDraft(val subject: String = "", val body: String = "")

/** One bank for the request letter, with what was used with it last time. */
@Serializable
data class BankLetterBank(
    val key: String = "",
    val name: String = "",
    val address: String = "",
    val recipient: String = "",
    @SerialName("account_name") val accountName: String = "",
    @SerialName("account_number") val accountNumber: String = "",
    @SerialName("margin_percent") val marginPercent: String = "",
    val remembered: Boolean = false,
)

@Serializable
data class BankLetterDefaults(
    val bank: String = "al_arafah",
    val remember: Boolean = true,
    @SerialName("letter_date") val letterDate: String = "",
    val goods: String = "",
    @SerialName("hs_codes") val hsCodes: String = "",
    @SerialName("shipment_from") val shipmentFrom: String = "",
    @SerialName("country_of_origin") val countryOfOrigin: String = "",
    @SerialName("part_shipment") val partShipment: String = "Allowed",
    val transshipment: String = "Allowed",
)

@Serializable
data class BankLetterInfo(
    val route: String = "lc",
    val banks: List<BankLetterBank> = emptyList(),
    @SerialName("amount_usd") val amountUsd: String = "0.00",
    val ready: Boolean = false,
    val made: Boolean = false,
    @SerialName("missing_reason") val missingReason: String? = null,
    val defaults: BankLetterDefaults = BankLetterDefaults(),
)

@Serializable
data class BankLetterRequest(
    val route: String,
    val bank: String,
    @SerialName("bank_name") val bankName: String? = null,
    @SerialName("bank_address") val bankAddress: String? = null,
    val recipient: String? = null,
    @SerialName("letter_date") val letterDate: String? = null,
    @SerialName("margin_percent") val marginPercent: String? = null,
    @SerialName("account_name") val accountName: String? = null,
    @SerialName("account_number") val accountNumber: String? = null,
    val goods: String? = null,
    @SerialName("hs_codes") val hsCodes: String? = null,
    @SerialName("shipment_from") val shipmentFrom: String? = null,
    @SerialName("country_of_origin") val countryOfOrigin: String? = null,
    @SerialName("part_shipment") val partShipment: String? = null,
    val transshipment: String? = null,
    val format: String = "pdf",
    val remember: Boolean = true,
)

@Serializable
data class PiDetailsItem(
    val id: Long,
    @SerialName("fob_unit_price_usd") val fobUnitPriceUsd: String? = null,
    @SerialName("hs_code") val hsCode: String? = null,
)

@Serializable
data class PiDetailsRequest(
    @SerialName("pi_number") val piNumber: String? = null,
    @SerialName("pi_date") val piDate: String? = null,
    @SerialName("freight_usd") val freightUsd: String? = null,
    @SerialName("country_of_origin") val countryOfOrigin: String? = null,
    val items: List<PiDetailsItem> = emptyList(),
)

@Serializable
data class WarehouseImportShipment(
    val id: Long = 0,
    @SerialName("tracking_number") val trackingNumber: String = "",
    val carrier: String? = null,
    @SerialName("transport_mode") val transportMode: String? = null,
    @SerialName("container_id") val containerId: Long? = null,
    @SerialName("container_number") val containerNumber: String? = null,
    val status: String = "",
    @SerialName("status_label") val statusLabel: String = "",
    @SerialName("shipped_at") val shippedAt: String? = null,
    @SerialName("estimated_arrival") val estimatedArrival: String? = null,
    @SerialName("received_at") val receivedAt: String? = null,
    val notes: String? = null,
)

@Serializable
data class WarehouseLcSummary(
    val id: Long = 0,
    @SerialName("lc_number") val lcNumber: String? = null,
    val stage: String = "",
    @SerialName("stage_label") val stageLabel: String = "",
    @SerialName("doc_status") val docStatus: String = "",
    @SerialName("doc_status_label") val docStatusLabel: String = "",
    @SerialName("lc_bank") val lcBank: String? = null,
    @SerialName("lc_value_usd") val lcValueUsd: String = "0.00",
    val carrier: String? = null,
    @SerialName("vessel_name") val vesselName: String? = null,
    @SerialName("bl_number") val blNumber: String? = null,
    @SerialName("bl_date") val blDate: String? = null,
    @SerialName("container_number") val containerNumber: String? = null,
    val etd: String? = null,
    val eta: String? = null,
    @SerialName("can_landed_cost") val canLandedCost: Boolean = false,
)

@Serializable
data class WarehouseImportDetail(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val currency: String = "BDT",
    val id: Long,
    @SerialName("purchase_number") val purchaseNumber: String = "",
    @SerialName("purchase_date") val purchaseDate: String? = null,
    @SerialName("supplier_name") val supplierName: String = "",
    @SerialName("supplier_phone") val supplierPhone: String? = null,
    @SerialName("warehouse_name") val warehouseName: String? = null,
    val eta: String? = null,
    val late: Boolean = false,
    @SerialName("days_late") val daysLate: Int = 0,
    @SerialName("at_port_since") val atPortSince: String? = null,
    @SerialName("days_at_port") val daysAtPort: Int = 0,
    @SerialName("port_overdue") val portOverdue: Boolean = false,
    val status: String = "",
    @SerialName("status_label") val statusLabel: String = "",
    @SerialName("step_index") val stepIndex: Int = 0,
    @SerialName("total_steps") val totalSteps: Int = 8,
    @SerialName("progress_percent") val progressPercent: Int = 0,
    @SerialName("transport_mode") val transportMode: String = "sea",
    @SerialName("transport_mode_label") val transportModeLabel: String = "",
    @SerialName("transport_modes") val transportModes: List<Choice> = emptyList(),
    @SerialName("can_change_mode") val canChangeMode: Boolean = false,
    @SerialName("payment_method_summary") val paymentMethodSummary: String? = null,
    /** "lc", "tt" or null when not chosen yet. */
    @SerialName("payment_route") val paymentRoute: String? = null,
    val attachments: List<WarehouseImportPaper> = emptyList(),
    @SerialName("country_of_origin") val countryOfOrigin: String? = null,
    @SerialName("port_of_loading") val portOfLoading: String? = null,
    @SerialName("port_of_discharge") val portOfDischarge: String? = null,
    @SerialName("delivery_terms") val deliveryTerms: String? = null,
    @SerialName("lc_number") val lcNumber: String? = null,
    val note: String? = null,
    val subtotal: String = "0.00",
    @SerialName("china_to_bd_costs") val chinaToBdCosts: String = "0.00",
    @SerialName("total_amount") val totalAmount: String = "0.00",
    @SerialName("paid_amount") val paidAmount: String = "0.00",
    @SerialName("due_amount") val dueAmount: String = "0.00",
    @SerialName("can_update") val canUpdate: Boolean = false,
    @SerialName("can_edit_logistics") val canEditLogistics: Boolean = false,
    @SerialName("can_edit_lc") val canEditLc: Boolean = false,
    @SerialName("can_create_lc") val canCreateLc: Boolean = false,
    @SerialName("can_cancel") val canCancel: Boolean = false,
    @SerialName("next_status") val nextStatus: Choice? = null,
    @SerialName("allowed_transitions") val allowedTransitions: List<Choice> = emptyList(),
    @SerialName("shipment_statuses") val shipmentStatuses: List<Choice> = emptyList(),
    val flow: List<WarehouseFlowStep> = emptyList(),
    val history: List<WarehouseHistoryRow> = emptyList(),
    val documents: List<WarehousePurchaseDoc> = emptyList(),
    val items: List<WarehouseImportItem> = emptyList(),
    val shipments: List<WarehouseImportShipment> = emptyList(),
    @SerialName("lc_file") val lcFile: WarehouseLcSummary? = null,
    /** At factory pickup with no LC / TT copy yet: the next step waits for it (owner 2026-12-13). */
    @SerialName("needs_bank_copy") val needsBankCopy: Boolean = false,
    @SerialName("bank_letter") val bankLetter: BankLetterInfo? = null,
    @SerialName("pi_number") val piNumber: String? = null,
    @SerialName("pi_date") val piDate: String? = null,
    @SerialName("freight_usd") val freightUsd: String? = null,
    @SerialName("pi_total_usd") val piTotalUsd: String = "0.00",
    @SerialName("email_drafts") val emailDrafts: Map<String, EmailDraft> = emptyMap(),
    /** Set on a save's answer, e.g. "Paper checked and saved. Found on it: …". */
    val message: String? = null,
    val checked: List<String> = emptyList(),
)

@Serializable
data class WarehouseLcList(
    @SerialName("selected_company_id") val selectedCompanyId: Long? = null,
    @SerialName("can_create") val canCreate: Boolean = false,
    @SerialName("total_count") val totalCount: Int = 0,
    @SerialName("open_count") val openCount: Int = 0,
    @SerialName("cleared_count") val clearedCount: Int = 0,
    @SerialName("discrepancy_count") val discrepancyCount: Int = 0,
    val companies: List<WarehouseCompanySummary> = emptyList(),
    val items: List<WarehouseLcRow> = emptyList(),
)

@Serializable
data class WarehouseLcRow(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val currency: String = "BDT",
    val id: Long,
    @SerialName("purchase_id") val purchaseId: Long = 0,
    @SerialName("purchase_number") val purchaseNumber: String = "",
    @SerialName("lc_number") val lcNumber: String? = null,
    @SerialName("supplier_name") val supplierName: String = "",
    val stage: String = "",
    @SerialName("stage_label") val stageLabel: String = "",
    @SerialName("step_index") val stepIndex: Int = 1,
    @SerialName("total_steps") val totalSteps: Int = 6,
    @SerialName("doc_status") val docStatus: String = "",
    @SerialName("doc_status_label") val docStatusLabel: String = "",
    @SerialName("lc_bank") val lcBank: String? = null,
    @SerialName("lc_value_usd") val lcValueUsd: String = "0.00",
    @SerialName("vessel_name") val vesselName: String? = null,
    val eta: String? = null,
)

@Serializable
data class WarehouseLcPaper(
    val key: String = "",
    val title: String = "",
    val ready: Boolean = false,
    val missing: List<String> = emptyList(),
)

@Serializable
data class WarehouseLcAttachment(
    val id: Long = 0,
    val label: String? = null,
    val filename: String = "",
    val mime: String = "",
    val size: Long = 0,
    @SerialName("uploaded_by") val uploadedBy: String? = null,
    @SerialName("created_at") val createdAt: String? = null,
)

@Serializable
data class WarehouseLcDetail(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val currency: String = "BDT",
    val id: Long,
    @SerialName("purchase_id") val purchaseId: Long = 0,
    @SerialName("purchase_number") val purchaseNumber: String = "",
    @SerialName("lc_number") val lcNumber: String? = null,
    @SerialName("lc_date") val lcDate: String? = null,
    @SerialName("pi_number") val piNumber: String? = null,
    @SerialName("supplier_name") val supplierName: String = "",
    val stage: String = "",
    @SerialName("stage_label") val stageLabel: String = "",
    @SerialName("doc_status") val docStatus: String = "",
    @SerialName("doc_status_label") val docStatusLabel: String = "",
    @SerialName("next_stage") val nextStage: Choice? = null,
    val stages: List<WarehouseFlowStep> = emptyList(),
    @SerialName("lc_bank") val lcBank: String? = null,
    @SerialName("lc_value_usd") val lcValueUsd: String = "0.00",
    @SerialName("margin_percent") val marginPercent: String? = null,
    @SerialName("margin_amount_bdt") val marginAmountBdt: String? = null,
    @SerialName("insurer_name") val insurerName: String? = null,
    @SerialName("cover_note_number") val coverNoteNumber: String? = null,
    @SerialName("psi_agency") val psiAgency: String? = null,
    val carrier: String? = null,
    @SerialName("vessel_name") val vesselName: String? = null,
    @SerialName("port_of_shipment") val portOfShipment: String? = null,
    @SerialName("port_of_discharge") val portOfDischarge: String? = null,
    @SerialName("bl_number") val blNumber: String? = null,
    @SerialName("bl_date") val blDate: String? = null,
    @SerialName("container_number") val containerNumber: String? = null,
    val etd: String? = null,
    val eta: String? = null,
    val note: String? = null,
    @SerialName("can_edit") val canEdit: Boolean = false,
    @SerialName("can_landed_cost") val canLandedCost: Boolean = false,
    @SerialName("landed_cost_applied_at") val landedCostAppliedAt: String? = null,
    @SerialName("stage_options") val stageOptions: List<Choice> = emptyList(),
    @SerialName("doc_status_options") val docStatusOptions: List<Choice> = emptyList(),
    val papers: List<WarehouseLcPaper> = emptyList(),
    val attachments: List<WarehouseLcAttachment> = emptyList(),
)

@Serializable
data class WarehouseCompanyOption(
    val id: Long,
    val name: String = "",
    val currency: String = "BDT",
)

@Serializable
data class WarehouseSupplierOption(
    val id: Long,
    val name: String = "",
    @SerialName("company_name") val companyName: String? = null,
    val phone: String? = null,
)

@Serializable
data class WarehouseOptionItem(
    val id: Long,
    val name: String = "",
    @SerialName("is_default") val isDefault: Boolean = false,
)

@Serializable
data class WarehouseProductOption(
    val id: Long,
    val name: String = "",
    val sku: String? = null,
    @SerialName("cost_price") val costPrice: String = "0.00",
    val unit: String = "pcs",
)

@Serializable
data class WarehousePurchaseCreateOptions(
    @SerialName("company_id") val companyId: Long = 0,
    @SerialName("company_name") val companyName: String = "",
    val currency: String = "BDT",
    @SerialName("default_warehouse_id") val defaultWarehouseId: Long? = null,
    @SerialName("default_purchase_date") val defaultPurchaseDate: String = "",
    val companies: List<WarehouseCompanyOption> = emptyList(),
    val suppliers: List<WarehouseSupplierOption> = emptyList(),
    val warehouses: List<WarehouseOptionItem> = emptyList(),
    val products: List<WarehouseProductOption> = emptyList(),
    val statuses: List<Choice> = emptyList(),
    val categories: List<WarehouseOptionItem> = emptyList(),
    @SerialName("transport_modes") val transportModes: List<Choice> = emptyList(),
)

/** "+ New supplier" inside the new-purchase form (same fields as the web pop-up). */
@Serializable
data class CreateQuickSupplierRequest(
    val name: String,
    @SerialName("company_name") val companyName: String? = null,
    val phone: String? = null,
    val email: String? = null,
    @SerialName("opening_balance") val openingBalance: String = "0",
    val address: String? = null,
)

@Serializable
data class QuickSupplierResponse(val message: String? = null, val supplier: WarehouseSupplierOption)

/** "+ New item" inside the new-purchase form (same fields as the web pop-up). */
@Serializable
data class CreateQuickProductRequest(
    val name: String,
    @SerialName("category_id") val categoryId: Long,
    val sku: String,
    val barcode: String? = null,
    val unit: String = "pcs",
    @SerialName("cost_price") val costPrice: String,
    @SerialName("sale_price") val salePrice: String,
    val stock: Int = 0,
)

@Serializable
data class QuickProductResponse(val message: String? = null, val product: WarehouseProductOption)

@Serializable
data class TransportModeRequest(@SerialName("transport_mode") val transportMode: String)

@Serializable
data class PaymentTermsRequest(val route: String, val text: String? = null)

@Serializable
data class PaperFromEmailRequest(
    @SerialName("email_attachment_id") val emailAttachmentId: Long,
    val kind: String? = null,
)

@Serializable
data class CreateWarehousePurchaseItemRequest(
    @SerialName("product_id") val productId: Long,
    val quantity: Int,
    @SerialName("unit_cost") val unitCost: String,
    @SerialName("fob_unit_price_usd") val fobUnitPriceUsd: String? = null,
    @SerialName("hs_code") val hsCode: String? = null,
)

@Serializable
data class CreateWarehousePurchaseRequest(
    @SerialName("supplier_id") val supplierId: Long,
    @SerialName("warehouse_id") val warehouseId: Long? = null,
    @SerialName("purchase_date") val purchaseDate: String,
    val status: String,
    val discount: String? = null,
    val vat: String? = null,
    @SerialName("paid_amount") val paidAmount: String? = null,
    @SerialName("delivery_terms") val deliveryTerms: String? = null,
    @SerialName("country_of_origin") val countryOfOrigin: String? = null,
    @SerialName("port_of_loading") val portOfLoading: String? = null,
    @SerialName("port_of_discharge") val portOfDischarge: String? = null,
    @SerialName("lc_number") val lcNumber: String? = null,
    @SerialName("pi_number") val piNumber: String? = null,
    @SerialName("pi_date") val piDate: String? = null,
    @SerialName("freight_usd") val freightUsd: String? = null,
    val note: String? = null,
    @SerialName("transport_mode") val transportMode: String? = null,
    val items: List<CreateWarehousePurchaseItemRequest>,
)

@Serializable
data class UpdateImportLogisticsRequest(
    @SerialName("port_of_loading") val portOfLoading: String? = null,
    @SerialName("port_of_discharge") val portOfDischarge: String? = null,
    @SerialName("delivery_terms") val deliveryTerms: String? = null,
    val carrier: String? = null,
    @SerialName("vessel_name") val vesselName: String? = null,
    @SerialName("bl_number") val blNumber: String? = null,
    @SerialName("container_number") val containerNumber: String? = null,
    val eta: String? = null,
    val etd: String? = null,
    val note: String? = null,
)

@Serializable
data class WarehouseLcPurchaseOption(
    val id: Long,
    @SerialName("purchase_number") val purchaseNumber: String = "",
    @SerialName("supplier_name") val supplierName: String = "",
    @SerialName("purchase_date") val purchaseDate: String? = null,
    @SerialName("lc_number") val lcNumber: String? = null,
    @SerialName("pi_number") val piNumber: String? = null,
    @SerialName("total_amount") val totalAmount: String = "0.00",
)

@Serializable
data class WarehouseLcCreateOptions(
    @SerialName("company_id") val companyId: Long? = null,
    @SerialName("company_name") val companyName: String = "",
    val currency: String = "BDT",
    val companies: List<WarehouseCompanyOption> = emptyList(),
    val purchases: List<WarehouseLcPurchaseOption> = emptyList(),
    val stages: List<Choice> = emptyList(),
    @SerialName("doc_statuses") val docStatuses: List<Choice> = emptyList(),
)

@Serializable
data class CreateWarehouseLcRequest(
    @SerialName("purchase_id") val purchaseId: Long,
    val stage: String = "pi_received",
    @SerialName("doc_status") val docStatus: String = "awaiting_docs",
    @SerialName("lc_number") val lcNumber: String? = null,
    @SerialName("lc_bank") val lcBank: String? = null,
    @SerialName("lc_value_usd") val lcValueUsd: String? = null,
    @SerialName("vessel_name") val vesselName: String? = null,
    @SerialName("bl_number") val blNumber: String? = null,
    val eta: String? = null,
    val note: String? = null,
)

@Serializable
data class UpdateWarehouseLcRequest(
    @SerialName("lc_bank") val lcBank: String? = null,
    @SerialName("lc_number") val lcNumber: String? = null,
    @SerialName("lc_date") val lcDate: String? = null,
    @SerialName("lc_value_usd") val lcValueUsd: String? = null,
    @SerialName("margin_percent") val marginPercent: String? = null,
    @SerialName("vessel_name") val vesselName: String? = null,
    val carrier: String? = null,
    @SerialName("bl_number") val blNumber: String? = null,
    @SerialName("container_number") val containerNumber: String? = null,
    val etd: String? = null,
    val eta: String? = null,
    @SerialName("doc_status") val docStatus: String? = null,
    val note: String? = null,
)

@Serializable
data class LandedCostKindOption(
    val key: String = "",
    val label: String = "",
    @SerialName("default_source") val defaultSource: String = "other",
)

@Serializable
data class WarehouseLandedCostLine(
    val id: Long = 0,
    val kind: String = "",
    val label: String = "",
    val source: String = "",
    @SerialName("source_label") val sourceLabel: String = "",
    val amount: String = "0.00",
    @SerialName("paid_on") val paidOn: String? = null,
    val note: String? = null,
)

@Serializable
data class WarehouseLandedCostItem(
    val product: String = "",
    val quantity: Int = 0,
    val share: String = "0.00",
    @SerialName("landed_total") val landedTotal: String = "0.00",
    @SerialName("landed_unit") val landedUnit: String = "0.00",
    @SerialName("current_cost") val currentCost: String = "0.00",
)

@Serializable
data class WarehouseLandedCost(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val currency: String = "BDT",
    @SerialName("lc_file_id") val lcFileId: Long = 0,
    @SerialName("purchase_number") val purchaseNumber: String = "",
    @SerialName("lc_number") val lcNumber: String? = null,
    @SerialName("supplier_name") val supplierName: String = "",
    val rate: String? = null,
    @SerialName("goods_usd") val goodsUsd: String = "0.00",
    @SerialName("goods_bdt") val goodsBdt: String = "0.00",
    @SerialName("goods_from") val goodsFrom: String = "lines",
    val costs: String = "0.00",
    val total: String = "0.00",
    val quantity: Int = 0,
    @SerialName("per_unit") val perUnit: String = "0.00",
    @SerialName("applied_at") val appliedAt: String? = null,
    @SerialName("can_apply") val canApply: Boolean = false,
    val message: String? = null,
    val lines: List<WarehouseLandedCostLine> = emptyList(),
    val items: List<WarehouseLandedCostItem> = emptyList(),
    @SerialName("kind_options") val kindOptions: List<LandedCostKindOption> = emptyList(),
    @SerialName("source_options") val sourceOptions: List<Choice> = emptyList(),
)

@Serializable
data class AddLandedCostLineRequest(
    val kind: String,
    val label: String? = null,
    val source: String,
    val amount: String,
    @SerialName("paid_on") val paidOn: String? = null,
    val note: String? = null,
)

@Serializable
data class WarehouseShipmentRow(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val currency: String = "BDT",
    val id: Long,
    @SerialName("tracking_number") val trackingNumber: String = "",
    val carrier: String? = null,
    @SerialName("transport_mode") val transportMode: String = "sea",
    val status: String = "",
    @SerialName("status_label") val statusLabel: String = "",
    @SerialName("purchase_id") val purchaseId: Long? = null,
    @SerialName("purchase_number") val purchaseNumber: String? = null,
    @SerialName("container_number") val containerNumber: String? = null,
    @SerialName("shipped_at") val shippedAt: String? = null,
    @SerialName("estimated_arrival") val estimatedArrival: String? = null,
    @SerialName("received_at") val receivedAt: String? = null,
)

@Serializable
data class WarehouseContainerRow(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val currency: String = "BDT",
    val id: Long,
    @SerialName("container_number") val containerNumber: String = "",
    @SerialName("shipping_line") val shippingLine: String? = null,
    val origin: String? = null,
    val destination: String? = null,
    val status: String = "",
    @SerialName("status_label") val statusLabel: String = "",
    @SerialName("shipments_count") val shipmentsCount: Int = 0,
    @SerialName("estimated_departure") val estimatedDeparture: String? = null,
    @SerialName("estimated_arrival") val estimatedArrival: String? = null,
    @SerialName("actual_arrival") val actualArrival: String? = null,
)

@Serializable
data class WarehouseShipmentsResponse(
    @SerialName("can_update") val canUpdate: Boolean = false,
    @SerialName("active_shipments_count") val activeShipmentsCount: Int = 0,
    @SerialName("active_containers_count") val activeContainersCount: Int = 0,
    @SerialName("shipment_statuses") val shipmentStatuses: List<Choice> = emptyList(),
    @SerialName("container_statuses") val containerStatuses: List<Choice> = emptyList(),
    val shipments: List<WarehouseShipmentRow> = emptyList(),
    val containers: List<WarehouseContainerRow> = emptyList(),
)

@Serializable
data class StatusUpdateRequest(val status: String)

@Serializable
data class ShipmentStatusResponse(val ok: Boolean = true, val shipment: WarehouseShipmentRow? = null)

@Serializable
data class ContainerStatusResponse(val ok: Boolean = true, val container: WarehouseContainerRow? = null)

@Serializable
data class WarehouseSupplierPaymentRow(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val currency: String = "BDT",
    val id: Long,
    @SerialName("payment_number") val paymentNumber: String = "",
    @SerialName("supplier_name") val supplierName: String = "",
    val amount: String = "0.00",
    @SerialName("payment_date") val paymentDate: String? = null,
    val method: String = "",
    val reference: String? = null,
)

@Serializable
data class WarehouseSuppliersResponse(
    @SerialName("total_payable") val totalPayable: String = "0.00",
    @SerialName("supplier_count") val supplierCount: Int = 0,
    val suppliers: List<SupplierRow> = emptyList(),
    val payments: List<WarehouseSupplierPaymentRow> = emptyList(),
)
