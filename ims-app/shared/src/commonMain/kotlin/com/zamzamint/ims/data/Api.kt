package com.zamzamint.ims.data

import com.zamzamint.ims.platform.*

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
import kotlinx.serialization.json.Json
import kotlinx.serialization.json.JsonObject
import com.zamzamint.ims.data.net.ApiHttp
import com.zamzamint.ims.data.net.MultipartBody
import com.zamzamint.ims.data.net.RequestBody
import com.zamzamint.ims.data.net.Response
import com.zamzamint.ims.data.net.ResponseBody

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
    /** Companies whose quotations this person may open (Noor Solar quotations, NOOR-SOLAR-PORTAL-PLAN.md §2). */
    @SerialName("quotation_companies") val quotationCompanies: List<CompanyRef> = emptyList(),
) {
    /** The one quotation list of the Staff side: a company of the person and the portal's or the web CRM's permission. */
    // One quotation list (owner 2026-12-27): the person's own companies, with the portal's or the web CRM's permission.
    val canOpenQuotations: Boolean get() = role == AppRole.Office && !isManager && quotationCompanies.isNotEmpty() &&
        (hasPermission("quotations.access") || hasPermission("crm.view"))
    val canManageQuotations: Boolean get() = hasPermission("quotations.manage") || hasPermission("crm.manage")

    /** The Manager portal (MANAGER-PORTAL-PLAN.md): a Trade-only role; [companies] are its Trade Portal companies. */
    val isManager: Boolean get() = role == AppRole.Office && portal == "manager"

    /** Whether this account may open the 3D Executive Command Center and IMS office screens. */
    val canOpenExecutive: Boolean get() = role == AppRole.Office && !isManager && (isOwner || hasImsAccess)

    fun hasPermission(permission: String): Boolean =
        isOwner || permissions.contains("*") || permissions.contains(permission)
}

// ---------------------------------------------------------------- Quotations (Noor Solar, NOOR-SOLAR-PORTAL-PLAN.md §4)

@Serializable
data class QuoteChoice(val value: String, val label: String)

@Serializable
data class QuoteCompany(
    @SerialName("company_id") val companyId: Long = 0,
    @SerialName("company_name") val companyName: String = "",
    val currency: String = "BDT",
)

@Serializable
data class PortalQuoteRow(
    val id: Long,
    @SerialName("quotation_number") val number: String = "",
    val status: String = "draft",
    @SerialName("status_label") val statusLabel: String = "",
    @SerialName("price_type") val priceType: String = "retail",
    @SerialName("price_type_label") val priceTypeLabel: String = "",
    @SerialName("customer_name") val customerName: String = "",
    @SerialName("customer_phone") val customerPhone: String? = null,
    @SerialName("referred_by") val referredBy: String? = null,
    @SerialName("total_amount") val total: String = "0.00",
    @SerialName("valid_until") val validUntil: String? = null,
    @SerialName("created_at") val createdAt: String? = null,
    @SerialName("items_count") val itemsCount: Int = 0,
)

@Serializable
data class PortalQuoteList(
    val company: QuoteCompany = QuoteCompany(),
    val companies: List<CompanyRef> = emptyList(),
    @SerialName("can_manage") val canManage: Boolean = false,
    val counts: Map<String, Int> = emptyMap(),
    val items: List<PortalQuoteRow> = emptyList(),
)

@Serializable
data class QuoteTier(@SerialName("min_qty") val minQty: Int, val price: String)

@Serializable
data class QuoteVariant(val id: Long, val label: String, @SerialName("retail_price") val retailPrice: String = "0.00")

@Serializable
data class QuoteProduct(
    val id: Long,
    val name: String,
    val model: String? = null,
    val unit: String = "pcs",
    @SerialName("retail_price") val retailPrice: String = "0.00",
    @SerialName("wholesale_tiers") val wholesaleTiers: List<QuoteTier> = emptyList(),
    val variants: List<QuoteVariant> = emptyList(),
    /** A lithium battery: the form offers a QR scan per unit (server UnitSerials). */
    @SerialName("needs_serial") val needsSerial: Boolean = false,
)

@Serializable
data class QuoteOptions(
    val company: QuoteCompany = QuoteCompany(),
    val statuses: List<QuoteChoice> = emptyList(),
    @SerialName("form_statuses") val formStatuses: List<QuoteChoice> = emptyList(),
    @SerialName("price_types") val priceTypes: List<QuoteChoice> = emptyList(),
    @SerialName("customer_sources") val customerSources: List<QuoteChoice> = emptyList(),
    val units: List<String> = listOf("pcs"),
    @SerialName("payment_terms") val paymentTerms: List<QuoteChoice> = emptyList(),
    @SerialName("delivery_terms") val deliveryTerms: List<QuoteChoice> = emptyList(),
    @SerialName("required_by") val requiredBy: List<QuoteChoice> = emptyList(),
    @SerialName("valid_days") val validDays: Int = 15,
    val products: List<QuoteProduct> = emptyList(),
)

@Serializable
data class QuoteCustomer(
    val id: Long,
    val name: String,
    val phone: String? = null,
    val email: String? = null,
    val address: String? = null,
    @SerialName("customer_type") val customerType: String? = null,
    @SerialName("customer_source") val customerSource: String? = null,
)

@Serializable
data class QuoteCustomerList(val items: List<QuoteCustomer> = emptyList())

@Serializable
data class QuotePrice(@SerialName("unit_price") val unitPrice: String = "0.00")

@Serializable
data class PortalQuoteLine(
    val id: Long = 0,
    @SerialName("product_id") val productId: Long? = null,
    @SerialName("product_variant_id") val variantId: Long? = null,
    val name: String = "",
    val model: String? = null,
    val unit: String = "pcs",
    val quantity: Int = 1,
    @SerialName("unit_price") val unitPrice: String = "0.00",
    val amount: String = "0.00",
    /** Each lithium battery's scanned code (the "+" form's QR scan). */
    @SerialName("serial_numbers") val serialNumbers: List<String> = emptyList(),
)

@Serializable
data class QuoteLetterhead(val name: String = "", val address: String? = null, val phone: String? = null, val email: String? = null, val website: String? = null)

@Serializable
data class PortalQuoteDetail(
    val id: Long,
    @SerialName("company_id") val companyId: Long = 0,
    @SerialName("company_name") val companyName: String = "",
    val currency: String = "BDT",
    @SerialName("quotation_number") val number: String = "",
    val status: String = "draft",
    @SerialName("status_label") val statusLabel: String = "",
    @SerialName("price_type") val priceType: String = "retail",
    @SerialName("price_type_label") val priceTypeLabel: String = "",
    @SerialName("customer_id") val customerId: Long? = null,
    @SerialName("customer_name") val customerName: String = "",
    @SerialName("customer_phone") val customerPhone: String? = null,
    @SerialName("customer_email") val customerEmail: String? = null,
    @SerialName("customer_company") val customerCompany: String? = null,
    @SerialName("customer_address") val customerAddress: String? = null,
    @SerialName("customer_source") val customerSource: String? = null,
    @SerialName("customer_source_label") val customerSourceLabel: String? = null,
    @SerialName("referred_by") val referredBy: String? = null,
    @SerialName("valid_until") val validUntil: String? = null,
    @SerialName("created_at") val createdAt: String? = null,
    @SerialName("required_by") val requiredBy: String? = null,
    @SerialName("payment_terms") val paymentTerms: String? = null,
    @SerialName("delivery_terms") val deliveryTerms: String? = null,
    val notes: String? = null,
    @SerialName("prepared_by") val preparedBy: String? = null,
    @SerialName("is_editable") val isEditable: Boolean = false,
    @SerialName("is_converted") val isConverted: Boolean = false,
    /** The sale this quotation became, and whether "make it a sale" shows (OfficeQuotationPortalController). */
    @SerialName("order_id") val orderId: Long? = null,
    @SerialName("can_convert") val canConvert: Boolean = false,
    val items: List<PortalQuoteLine> = emptyList(),
    val subtotal: String = "0.00",
    @SerialName("discount_amount") val discount: String = "0.00",
    @SerialName("total_amount") val total: String = "0.00",
    @SerialName("total_in_words") val totalInWords: String = "",
    val letterhead: QuoteLetterhead = QuoteLetterhead(),
)

@Serializable
data class QuoteResponse(val quotation: PortalQuoteDetail)

@Serializable
data class QuoteCustomerBody(
    val name: String,
    val phone: String,
    val email: String? = null,
    val company: String? = null,
    val address: String? = null,
)

@Serializable
data class QuoteLineBody(
    @SerialName("product_id") val productId: Long? = null,
    @SerialName("product_variant_id") val variantId: Long? = null,
    val name: String? = null,
    val model: String? = null,
    val unit: String? = null,
    val quantity: Int,
    @SerialName("unit_price") val unitPrice: String? = null,
    @SerialName("serial_numbers") val serialNumbers: List<String>? = null,
)

@Serializable
data class QuoteBody(
    @SerialName("customer_id") val customerId: Long? = null,
    val customer: QuoteCustomerBody? = null,
    @SerialName("customer_source") val customerSource: String? = null,
    @SerialName("price_type") val priceType: String,
    @SerialName("referred_by") val referredBy: String? = null,
    @SerialName("valid_until") val validUntil: String? = null,
    @SerialName("required_by") val requiredBy: String? = null,
    @SerialName("payment_terms") val paymentTerms: String? = null,
    @SerialName("delivery_terms") val deliveryTerms: String? = null,
    val notes: String? = null,
    @SerialName("discount_amount") val discount: String? = null,
    val status: String? = null,
    val items: List<QuoteLineBody>,
)

@Serializable
data class QuoteStatusBody(val status: String)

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
    /** The Quotations card under the four tiles (owner 2026-12-26); null without crm.view or from older servers. */
    val quotations: CeoQuotationsHome? = null,
    val health: BusinessHealth? = null,
    @SerialName("sales_today") val salesToday: List<SalesToday> = emptyList(),
    val companies: Int = 1,
    // C11 company picker: every company this person may open, and the one the figures are narrowed to (null = all).
    @SerialName("company_options") val companyOptions: List<CompanyOption> = emptyList(),
    @SerialName("selected_company") val selectedCompany: Long? = null,
    // The Accounts card under the four tiles (owner 2026-12-26); null when this person may not see accounts.
    val accounts: AccountsCard? = null,
    // The "ক্রয় সামারি" card (owner 2027-01-02); null without Import money and "See product cost price".
    val purchases: PurchaseHomeCard? = null,
)

/** CEO home's Accounts card: money in every bank / cash / mobile account now, and today's in and out. */
@Serializable
data class AccountsCard(
    val companies: Int = 0,
    val total: String = "0.00",
    @SerialName("in_today") val inToday: String = "0.00",
    @SerialName("out_today") val outToday: String = "0.00",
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
    /** The investor's own WhatsApp number, apart from the phone (owner 2026-12-17); null = not given. */
    @SerialName("whatsapp_number") val whatsappNumber: String? = null,
    /** Joined through an invite made for this group or project and not in it yet (owner 2026-12-17). */
    @SerialName("invited_for") val invitedFor: InvitedFor? = null,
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
    /** Optional: the investor's WhatsApp number when it is not the phone (owner 2026-12-17). */
    val whatsappNumber: String = "",
    val tradeLicencePictures: List<Photo> = emptyList(),
    val tinPictures: List<Photo> = emptyList(),
    val representativeNidPictures: List<Photo> = emptyList(),
    val nominees: List<NomineeInput> = emptyList(),
    /** The nominees' NID pictures (owner 2026-12-15), each with a label saying whose it is ("Rahima — NID front"). */
    val nomineeNidPictures: List<Photo> = emptyList(),
    val nomineeNidLabels: List<String> = emptyList(),
    /** The group or project and the money; a must (owner 2026-12-17). */
    val place: PlaceMoney? = null,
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
    /** Owner 2026-12-17: the open groups and projects of each company; a new investor joins one of them. */
    val places: List<PlaceChoice> = emptyList(),
    @SerialName("payment_methods") val paymentMethods: List<Choice> = emptyList(),
)

/** An open group ("group:12") or project ("project:5") that takes new money now (InvestorPlacementService). */
@Serializable
data class PlaceChoice(
    @SerialName("company_id") val companyId: Long = 0,
    val key: String,
    val kind: String = "group",
    val label: String = "",
)

/** The group or project and the money, as the web's Add member / New investment (owner 2026-12-17). */
@Serializable
data class PlaceMoney(
    val place: String,
    val amount: String,
    @SerialName("invested_at") val investedAt: String,
    @SerialName("payment_method") val paymentMethod: String,
    @SerialName("payment_reference") val paymentReference: String? = null,
    /** "The money has not arrived yet": it waits on Money to confirm. */
    val pending: Boolean = false,
)

/** The group or project of the invite an investor joined through, not paid in yet. */
@Serializable
data class InvitedFor(val key: String, val label: String = "")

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
    /** A project made by mistake or for testing may go to Trash (owner 2026-12-17); the server decides. */
    @SerialName("can_trash") val canTrash: Boolean = false,
)

@Serializable
data class TrashRequest(val name: String)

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
    // The investor's choice for this payout; profit can stay in the group (owner 2026-12-15).
    val election: String? = null,
    @SerialName("election_label") val electionLabel: String? = null,
    @SerialName("kept_in_group") val keptInGroup: String = "0",
    /** What is paid out after the profit kept in the group (an older server sends none: the total payout). */
    val payable: String? = null,
    @SerialName("can_keep") val canKeep: Boolean = false,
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
    /** "Change the account" (owner 2026-12-15): the account form again, until someone is paid. */
    @SerialName("can_change_account") val canChangeAccount: Boolean = false,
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
    /** "Make the account" (owner 2026-12-15): the two-step account form. */
    @SerialName("can_account") val canAccount: Boolean = false,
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
    /** The account form may be opened (owner 2026-12-15): no account yet, or one nobody has been paid from. */
    @SerialName("can_account") val canAccount: Boolean = false,
    /** The project's account, when made. */
    val account: AccountInfo? = null,
    /** The day the account form starts on (the account's own day, else the project's end). */
    @SerialName("account_day") val accountDay: String? = null,
)

/** A project's account (its settlement): draft until it is shown to the investors ("confirmed"). */
@Serializable
data class AccountInfo(
    val id: Long = 0,
    val status: String = "draft",
    @SerialName("settled_on") val settledOn: String? = null,
    @SerialName("has_paid") val hasPaid: Boolean = false,
)

/** What "Save the account" answers: the account made or changed, and whether the investors see it. */
@Serializable
data class AccountReply(
    val ok: Boolean = true,
    val message: String? = null,
    @SerialName("settlement_id") val settlementId: Long? = null,
    val status: String = "draft",
)

/** "Keep the profit in the group" on one payout: all of it, or the amount typed. */
@Serializable
data class KeepProfitRequest(val full: Boolean, val amount: String? = null)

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
    @SerialName("project_id") val projectId: Long = 0,
    val group: String? = null,
    /** The first photos (all of them on the one-update page), as app addresses that need the sign-in. */
    @SerialName("photo_urls") val photoUrls: List<String> = emptyList(),
    @SerialName("written_at") val writtenAt: String? = null,
    @SerialName("can_delete") val canDelete: Boolean = false,
    /** The project's investors: the people told when it is shown. */
    val investors: Int = 0,
    @SerialName("written_by") val writtenBy: String? = null,
)

@Serializable
data class ProjectChoice(
    @SerialName("company_id") val companyId: Long,
    val id: Long,
    val name: String,
    val company: String = "",
    val code: String = "",
    val group: String? = null,
    val investors: Int = 0,
)

@Serializable
data class UpdateTrashRequest(val title: String)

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

/** One comment on a post, with the investor who wrote it (the office sees names; investors do not). */
@Serializable
data class FeedPostComment(
    val id: Long,
    val author: String = "",
    val body: String = "",
    val hidden: Boolean = false,
    @SerialName("created_at") val createdAt: String? = null,
)

/** One post opened from the office's Feed (owner 2026-12-17): the whole post and its comments. */
@Serializable
data class FeedPostDetail(
    @SerialName("company_id") val companyId: Long,
    val company: String = "",
    val id: Long,
    val kind: String = "post",
    @SerialName("kind_label") val kindLabel: String? = null,
    val title: String? = null,
    val body: String = "",
    @SerialName("link_url") val linkUrl: String? = null,
    val pinned: Boolean = false,
    @SerialName("comments_enabled") val commentsEnabled: Boolean = true,
    @SerialName("published_at") val publishedAt: String? = null,
    val seen: Int = 0,
    val likes: Int = 0,
    @SerialName("comments_count") val commentsCount: Int = 0,
    @SerialName("can_hide") val canHide: Boolean = false,
    val images: List<String> = emptyList(),
    val comments: List<FeedPostComment> = emptyList(),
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
    /** The group or project the person is invited to (owner 2026-12-17). */
    val place: String? = null,
)

@Serializable
data class InviteCompany(
    @SerialName("company_id") val companyId: Long,
    val company: String = "",
    @SerialName("ims_live") val imsLive: Boolean = false,
    @SerialName("joining_on") val joiningOn: Boolean = false,
    val places: List<PlaceChoice> = emptyList(),
)

@Serializable
data class InviteList(
    val items: List<InviteRow> = emptyList(),
    val companies: List<InviteCompany> = emptyList(),
    @SerialName("valid_days") val validDays: Int = 14,
)

@Serializable
data class InviteRequest(val contact: String, val name: String? = null, val place: String? = null)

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
    /** withdraw, reinvest, partial_reinvest, keep or partial_keep (InvestorCycleElection::ELECTIONS), or none. */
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

class ImsApi internal constructor(private val http: ApiHttp) {
    suspend fun login(body: LoginRequest): AuthResponse =
        http.call<AuthResponse>("POST", "api/v1/app/auth/login", body = http.json(body))

    suspend fun pushToken(body: PushTokenRequest): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/push/token", body = http.json(body))

    suspend fun logout(): Unit =
        http.call<Unit>("POST", "api/v1/app/auth/logout")

    suspend fun joinInfo(body: JoinTokenRequest): JoinInfo =
        http.call<JoinInfo>("POST", "api/v1/app/join/info", body = http.json(body))

    suspend fun joinSendCode(body: JoinTokenRequest): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/join/code/send", body = http.json(body))

    suspend fun joinVerify(body: JoinVerifyRequest): JoinProof =
        http.call<JoinProof>("POST", "api/v1/app/join/code/verify", body = http.json(body))

    suspend fun joinComplete(body: JoinCompleteRequest): AuthResponse =
        http.call<AuthResponse>("POST", "api/v1/app/join/complete", body = http.json(body))

    suspend fun codeOptions(): CodeOptions =
        http.call<CodeOptions>("GET", "api/v1/app/auth/code-options")

    suspend fun sendSignInCode(body: SendSignInCodeRequest): CodeSent =
        http.call<CodeSent>("POST", "api/v1/app/auth/code/send", body = http.json(body))

    suspend fun signInWithCode(body: SignInWithCodeRequest): AuthResponse =
        http.call<AuthResponse>("POST", "api/v1/app/auth/code/verify", body = http.json(body))

    suspend fun sendResetCode(body: SendResetCodeRequest): CodeSent =
        http.call<CodeSent>("POST", "api/v1/app/auth/password/send", body = http.json(body))

    suspend fun resetPassword(body: ResetPasswordRequest): AuthResponse =
        http.call<AuthResponse>("POST", "api/v1/app/auth/password/reset", body = http.json(body))

    suspend fun profile(): ProfileResponse =
        http.call<ProfileResponse>("GET", "api/v1/app/profile")

    suspend fun profilePhoto(): ResponseBody =
        http.call<ResponseBody>("GET", "api/v1/app/profile/photo")

    suspend fun setProfilePhoto(photo: MultipartBody.Part): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/profile/photo", body = http.multipart(parts = listOfNotNull(photo)))

    suspend fun removeProfilePhoto(): OkMessage =
        http.call<OkMessage>("DELETE", "api/v1/app/profile/photo")

    suspend fun setUsername(body: SetUsernameRequest): UsernameResponse =
        http.call<UsernameResponse>("POST", "api/v1/app/profile/username", body = http.json(body))

    suspend fun changePassword(body: ChangePasswordRequest): TokenResponse =
        http.call<TokenResponse>("POST", "api/v1/app/profile/password", body = http.json(body))

    suspend fun ceoHome(company: Long? = null): CeoHome =
        http.call<CeoHome>("GET", "api/v1/app/office/home", query = listOf("company" to company))

    suspend fun investmentCenter(company: Long? = null): InvestmentCenter =
        http.call<InvestmentCenter>("GET", "api/v1/app/office/investment", query = listOf("company" to company))

    suspend fun investorHome(): InvestorHome =
        http.call<InvestorHome>("GET", "api/v1/app/investor/home")

    // Office
    suspend fun investors(q: String?): ItemList<InvestorRow> =
        http.call<ItemList<InvestorRow>>("GET", "api/v1/app/office/investors", query = listOf("q" to q))

    suspend fun investor(company: Long, id: Long): InvestorDetail =
        http.call<InvestorDetail>("GET", "api/v1/app/office/investors/${http.path(company)}/${http.path(id)}")

    // Add an investor by the office, and the investment papers (investments.manage)
    suspend fun newInvestorOptions(): CompanyChoices =
        http.call<CompanyChoices>("GET", "api/v1/app/office/investors/new-options")

    suspend fun addInvestor(company: Long, fields: Map<String, RequestBody>, files: List<MultipartBody.Part>): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/investors/${http.path(company)}", body = http.multipart(fields = fields, parts = files))

    suspend fun placeInvestor(company: Long, id: Long, body: PlaceMoney): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/investors/${http.path(company)}/${http.path(id)}/place", body = http.json(body))

    suspend fun saveNominees(company: Long, id: Long, body: NomineesRequest): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/investors/${http.path(company)}/${http.path(id)}/nominees", body = http.json(body))

    suspend fun addProject(company: Long, body: NewProject): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/projects/${http.path(company)}", body = http.json(body))

    suspend fun trashProject(company: Long, id: Long, body: TrashRequest): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/projects/${http.path(company)}/${http.path(id)}/trash", body = http.json(body))

    suspend fun officeDocuments(): ItemList<DocumentRow> =
        http.call<ItemList<DocumentRow>>("GET", "api/v1/app/office/documents")

    suspend fun downloadOfficeDocument(company: Long, id: Long): Response<ResponseBody> =
        http.response<ResponseBody>("GET", "api/v1/app/office/documents/${http.path(company)}/${http.path(id)}/download")

    suspend fun projects(): ItemList<ProjectRow> =
        http.call<ItemList<ProjectRow>>("GET", "api/v1/app/office/projects")

    suspend fun groups(): ItemList<GroupRow> =
        http.call<ItemList<GroupRow>>("GET", "api/v1/app/office/groups")

    suspend fun group(company: Long, id: Long): GroupDetail =
        http.call<GroupDetail>("GET", "api/v1/app/office/groups/${http.path(company)}/${http.path(id)}")

    suspend fun project(company: Long, id: Long): ProjectDetail =
        http.call<ProjectDetail>("GET", "api/v1/app/office/projects/${http.path(company)}/${http.path(id)}")

    suspend fun money(): ItemList<MoneyRow> =
        http.call<ItemList<MoneyRow>>("GET", "api/v1/app/office/money")

    suspend fun confirmMoney(company: Long, kind: String, id: Long): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/money/${http.path(company)}/${http.path(kind)}/${http.path(id)}/confirm")

    suspend fun removeMoney(company: Long, kind: String, id: Long, body: RemoveRequest): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/money/${http.path(company)}/${http.path(kind)}/${http.path(id)}/remove", body = http.json(body))

    suspend fun officeNotifications(): ItemList<NotificationRow> =
        http.call<ItemList<NotificationRow>>("GET", "api/v1/app/office/notifications")

    // CEO-030: a tap marks one read; "Mark all read" marks them all.
    suspend fun readNotification(id: String): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/notifications/${http.path(id)}/read")

    suspend fun readAllNotifications(): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/notifications/read-all")

    // Office phase 2
    suspend fun kycList(): ItemList<KycRow> =
        http.call<ItemList<KycRow>>("GET", "api/v1/app/office/kyc")

    suspend fun kyc(company: Long, id: Long): KycDetail =
        http.call<KycDetail>("GET", "api/v1/app/office/kyc/${http.path(company)}/${http.path(id)}")

    suspend fun kycPicture(company: Long, document: Long): Response<ResponseBody> =
        http.response<ResponseBody>("GET", "api/v1/app/office/kyc/${http.path(company)}/pictures/${http.path(document)}")

    suspend fun approveKyc(company: Long, id: Long): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/kyc/${http.path(company)}/${http.path(id)}/approve")

    suspend fun rejectKyc(company: Long, id: Long, body: ReasonRequest): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/kyc/${http.path(company)}/${http.path(id)}/reject", body = http.json(body))

    suspend fun requests(): ItemList<RequestRow> =
        http.call<ItemList<RequestRow>>("GET", "api/v1/app/office/requests")

    suspend fun approveRequest(company: Long, id: Long, body: NoteRequest): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/requests/${http.path(company)}/${http.path(id)}/approve", body = http.json(body))

    suspend fun rejectRequest(company: Long, id: Long, body: NoteRequest): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/requests/${http.path(company)}/${http.path(id)}/reject", body = http.json(body))

    suspend fun drafts(): ItemList<DraftRow> =
        http.call<ItemList<DraftRow>>("GET", "api/v1/app/office/drafts")

    suspend fun confirmDraft(company: Long, id: Long): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/drafts/${http.path(company)}/${http.path(id)}/confirm")

    suspend fun rejectDraft(company: Long, id: Long, body: ReasonRequest): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/drafts/${http.path(company)}/${http.path(id)}/reject", body = http.json(body))

    suspend fun proposals(): ProposalList =
        http.call<ProposalList>("GET", "api/v1/app/office/proposals")

    suspend fun acceptProposal(company: Long, id: Long, body: AcceptRequest): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/proposals/${http.path(company)}/${http.path(id)}/accept", body = http.json(body))

    suspend fun proposalByHand(company: Long, id: Long, body: ByHandRequest): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/proposals/${http.path(company)}/${http.path(id)}/by-hand", body = http.json(body))

    suspend fun dismissProposal(company: Long, id: Long, body: ReasonRequest): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/proposals/${http.path(company)}/${http.path(id)}/dismiss", body = http.json(body))

    suspend fun support(): ItemList<ThreadRow> =
        http.call<ItemList<ThreadRow>>("GET", "api/v1/app/office/support")

    suspend fun supportThread(company: Long, id: Long): ThreadDetail =
        http.call<ThreadDetail>("GET", "api/v1/app/office/support/${http.path(company)}/${http.path(id)}")

    suspend fun replySupport(company: Long, id: Long, body: ReplyRequest): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/support/${http.path(company)}/${http.path(id)}/reply", body = http.json(body))

    suspend fun closeSupport(company: Long, id: Long): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/support/${http.path(company)}/${http.path(id)}/close")

    suspend fun settlements(): ItemList<SettlementRow> =
        http.call<ItemList<SettlementRow>>("GET", "api/v1/app/office/settlements")

    suspend fun settlement(company: Long, id: Long): SettlementDetail =
        http.call<SettlementDetail>("GET", "api/v1/app/office/settlements/${http.path(company)}/${http.path(id)}")

    suspend fun confirmSettlement(company: Long, id: Long): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/settlements/${http.path(company)}/${http.path(id)}/confirm")

    suspend fun finishedProjects(): FinishedProjects =
        http.call<FinishedProjects>("GET", "api/v1/app/office/settle")

    suspend fun profitReport(company: Long, id: Long): ProfitReportDetail =
        http.call<ProfitReportDetail>("GET", "api/v1/app/office/settle/${http.path(company)}/${http.path(id)}/report")

    suspend fun previewProfitReport(company: Long, id: Long, body: ProfitReportInput): FiguresReply =
        http.call<FiguresReply>("POST", "api/v1/app/office/settle/${http.path(company)}/${http.path(id)}/report/preview", body = http.json(body))

    suspend fun saveProfitReport(company: Long, id: Long, body: ProfitReportInput): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/settle/${http.path(company)}/${http.path(id)}/report", body = http.json(body))

    suspend fun shareProfit(company: Long, id: Long, body: ShareRequest): ShareReply =
        http.call<ShareReply>("POST", "api/v1/app/office/settle/${http.path(company)}/${http.path(id)}/share", body = http.json(body))

    suspend fun shareProfitWithReport(company: Long, id: Long, body: ShareWithReportRequest): ShareReply =
        http.call<ShareReply>("POST", "api/v1/app/office/settle/${http.path(company)}/${http.path(id)}/share", body = http.json(body))

    suspend fun confirmDraftWithReport(company: Long, id: Long, body: ProfitReportInput): ShareReply =
        http.call<ShareReply>("POST", "api/v1/app/office/settle/${http.path(company)}/settlements/${http.path(id)}/confirm", body = http.json(body))

    suspend fun settleMany(company: Long, body: SettleManyRequest): SettleManyReply =
        http.call<SettleManyReply>("POST", "api/v1/app/office/settle/${http.path(company)}/many", body = http.json(body))

    suspend fun payoutPaid(company: Long, id: Long, payout: Long): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/settlements/${http.path(company)}/${http.path(id)}/payouts/${http.path(payout)}/paid")

    suspend fun payoutKeep(company: Long, id: Long, payout: Long, body: KeepProfitRequest): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/settlements/${http.path(company)}/${http.path(id)}/payouts/${http.path(payout)}/keep", body = http.json(body))

    /** The account form's "Save the account" (owner 2026-12-15): the report as typed and the account date. */
    suspend fun saveAccount(company: Long, id: Long, body: ShareWithReportRequest): AccountReply =
        http.call<AccountReply>("POST", "api/v1/app/office/settle/${http.path(company)}/${http.path(id)}/account", body = http.json(body))

    suspend fun capitalReturns(): CapitalReturns =
        http.call<CapitalReturns>("GET", "api/v1/app/office/capital-returns")

    suspend fun payCapital(company: Long, fields: Map<String, RequestBody>, proof: MultipartBody.Part?): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/capital-returns/${http.path(company)}/pay", body = http.multipart(fields = fields, parts = listOfNotNull(proof)))

    suspend fun voidCapitalReturn(company: Long, id: Long, body: ReasonRequest): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/capital-returns/${http.path(company)}/${http.path(id)}/void", body = http.json(body))

    suspend fun batches(): ItemList<BatchRow> =
        http.call<ItemList<BatchRow>>("GET", "api/v1/app/office/payout-batches")

    suspend fun batch(company: Long, id: Long): BatchDetail =
        http.call<BatchDetail>("GET", "api/v1/app/office/payout-batches/${http.path(company)}/${http.path(id)}")

    suspend fun approveBatch(company: Long, id: Long): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/payout-batches/${http.path(company)}/${http.path(id)}/approve")

    suspend fun completeBatch(company: Long, id: Long, body: CompleteBatchRequest): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/payout-batches/${http.path(company)}/${http.path(id)}/complete", body = http.json(body))

    suspend fun cancelBatch(company: Long, id: Long, body: ReasonRequest): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/payout-batches/${http.path(company)}/${http.path(id)}/cancel", body = http.json(body))

    suspend fun batchItemFailed(company: Long, id: Long, item: Long, body: ReasonRequest): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/payout-batches/${http.path(company)}/${http.path(id)}/items/${http.path(item)}/failed", body = http.json(body))

    suspend fun updates(): UpdateList =
        http.call<UpdateList>("GET", "api/v1/app/office/project-updates")

    suspend fun update(company: Long, id: Long): UpdateRow =
        http.call<UpdateRow>("GET", "api/v1/app/office/project-updates/${http.path(company)}/${http.path(id)}")

    suspend fun trashUpdate(company: Long, id: Long, body: UpdateTrashRequest): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/project-updates/${http.path(company)}/${http.path(id)}/trash", body = http.json(body))

    suspend fun writeUpdate(company: Long, fields: Map<String, RequestBody>, photos: List<MultipartBody.Part>): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/project-updates/${http.path(company)}", body = http.multipart(fields = fields, parts = photos))

    suspend fun showUpdate(company: Long, id: Long): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/project-updates/${http.path(company)}/${http.path(id)}/show")

    suspend fun feed(): FeedList =
        http.call<FeedList>("GET", "api/v1/app/office/feed")

    suspend fun writePost(company: Long, fields: Map<String, RequestBody>, images: List<MultipartBody.Part>): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/feed/${http.path(company)}", body = http.multipart(fields = fields, parts = images))

    suspend fun feedPost(company: Long, id: Long): FeedPostDetail =
        http.call<FeedPostDetail>("GET", "api/v1/app/office/feed/${http.path(company)}/${http.path(id)}")

    suspend fun hideFeedComment(company: Long, comment: Long): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/feed/${http.path(company)}/comments/${http.path(comment)}/hide")

    suspend fun invites(): InviteList =
        http.call<InviteList>("GET", "api/v1/app/office/invites")

    suspend fun invite(company: Long, body: InviteRequest): InviteMade =
        http.call<InviteMade>("POST", "api/v1/app/office/invites/${http.path(company)}", body = http.json(body))

    suspend fun cancelInvite(company: Long, id: Long): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/invites/${http.path(company)}/${http.path(id)}/cancel")

    suspend fun companies(): ItemList<CompanyBoard> =
        http.call<ItemList<CompanyBoard>>("GET", "api/v1/app/office/companies")

    // ERP Orders & Customers
    suspend fun orders(status: String? = null, q: String? = null, filter: OrderFilter? = null): OrderList =
        http.call<OrderList>(
            "GET", "api/v1/app/office/orders",
            query = listOf<Pair<String, Any?>>("status" to status, "q" to q) + (filter?.let { f ->
                listOf<Pair<String, Any?>>(
                    "company_id" to f.companyId,
                    "source" to f.source,
                    "site" to f.site,
                    "counted" to (if (f.counted) 1 else null),
                ) + periodQuery(f.period)
            } ?: emptyList()),
        )

    /** A period as the server reads it: "range:from:to" goes as period=range&from=…&to=…. */
    private fun periodQuery(period: String?): List<Pair<String, Any?>> = when {
        period == null -> emptyList()
        else -> com.zamzamint.ims.platform.rangeOf(period)?.let { (from, to) -> listOf("period" to "range", "from" to from.toString(), "to" to to.toString()) }
            ?: listOf("period" to period)
    }

    // Warehouse → Selling (W7, owner 2026-12-24)
    suspend fun warehouseSelling(companyId: Long, period: String = "today"): SellingCenter =
        http.call<SellingCenter>("GET", "api/v1/app/office/warehouse/selling", query = listOf<Pair<String, Any?>>("company_id" to companyId) + periodQuery(period))

    suspend fun warehouseSellingProducts(companyId: Long, period: String, q: String?, sort: String = "quantity"): SellingProductList =
        http.call<SellingProductList>("GET", "api/v1/app/office/warehouse/selling/products", query = listOf<Pair<String, Any?>>("company_id" to companyId, "q" to q, "sort" to sort) + periodQuery(period))

    suspend fun warehouseSellingProduct(companyId: Long, productId: Long, period: String): SellingProductDetail =
        http.call<SellingProductDetail>("GET", "api/v1/app/office/warehouse/selling/products/${http.path(productId)}", query = listOf<Pair<String, Any?>>("company_id" to companyId) + periodQuery(period))

    suspend fun warehouseSellingDues(companyId: Long): SellingDues =
        http.call<SellingDues>("GET", "api/v1/app/office/warehouse/selling/dues", query = listOf("company_id" to companyId))

    /** The ERP's own report file: type "sales", "profit" or "customer-dues"; format "pdf" or "xlsx". */
    suspend fun warehouseSellingReport(companyId: Long, type: String, period: String, format: String): Response<ResponseBody> =
        http.response<ResponseBody>("GET", "api/v1/app/office/warehouse/selling/report/${http.path(type)}", query = listOf<Pair<String, Any?>>("company_id" to companyId, "format" to format) + periodQuery(period))

    suspend fun orderCreateOptions(companyId: Long? = null, q: String? = null): OrderCreateOptions =
        http.call<OrderCreateOptions>("GET", "api/v1/app/office/orders/create-options", query = listOf("company_id" to companyId, "q" to q))

    suspend fun createOrder(company: Long, body: CreateOrderRequest): OrderDetail =
        http.call<OrderDetail>("POST", "api/v1/app/office/orders/${http.path(company)}", body = http.json(body))

    // Quick sale & quotation (owner 2026-12-27)
    suspend fun quoteCreateOptions(companyId: Long? = null, q: String? = null): QuoteCreateOptions =
        http.call<QuoteCreateOptions>("GET", "api/v1/app/office/quotations/create-options", query = listOf("company_id" to companyId, "q" to q))

    suspend fun convertQuotation(company: Long, id: Long): QuoteDetail =
        http.call<QuoteDetail>("POST", "api/v1/app/office/quotations/${http.path(company)}/${http.path(id)}/convert")

    suspend fun order(company: Long, id: Long): OrderDetail =
        http.call<OrderDetail>("GET", "api/v1/app/office/orders/${http.path(company)}/${http.path(id)}")

    suspend fun orderSummaryPdf(company: Long, id: Long): Response<ResponseBody> =
        http.response<ResponseBody>("GET", "api/v1/app/office/orders/${http.path(company)}/${http.path(id)}/summary-pdf")

    suspend fun transitionOrderStage(company: Long, id: Long, body: OrderStageRequest): OrderDetail =
        http.call<OrderDetail>("POST", "api/v1/app/office/orders/${http.path(company)}/${http.path(id)}/stage", body = http.json(body))

    suspend fun recordOrderPayment(company: Long, id: Long, body: OrderPaymentRequest): OrderDetail =
        http.call<OrderDetail>("POST", "api/v1/app/office/orders/${http.path(company)}/${http.path(id)}/payment", body = http.json(body))

    suspend fun bookCourier(company: Long, id: Long, body: BookCourierRequest): OrderDetail =
        http.call<OrderDetail>("POST", "api/v1/app/office/orders/${http.path(company)}/${http.path(id)}/book-courier", body = http.json(body))

    suspend fun handoverOrder(company: Long, id: Long, body: HandoverRequest): OrderDetail =
        http.call<OrderDetail>("POST", "api/v1/app/office/orders/${http.path(company)}/${http.path(id)}/handover", body = http.json(body))

    suspend fun customers(q: String? = null, companyId: Long? = null): ItemList<CustomerRow> =
        http.call<ItemList<CustomerRow>>("GET", "api/v1/app/office/customers", query = listOf("q" to q, "company_id" to companyId))

    suspend fun customer(company: Long, id: Long): CustomerDetail =
        http.call<CustomerDetail>("GET", "api/v1/app/office/customers/${http.path(company)}/${http.path(id)}")

    suspend fun recordCustomerPayment(company: Long, id: Long, body: CustomerPaymentRequest): CustomerDetail =
        http.call<CustomerDetail>("POST", "api/v1/app/office/customers/${http.path(company)}/${http.path(id)}/payments", body = http.json(body))

    // ERP Inventory, Purchases & Suppliers
    suspend fun inventoryStock(warehouseId: Long? = null, lowStock: Int? = null, q: String? = null, companyId: Long? = null, categoryId: Long? = null): StockList =
        http.call<StockList>("GET", "api/v1/app/office/inventory/stock", query = listOf("warehouse_id" to warehouseId, "low_stock" to lowStock, "q" to q, "company_id" to companyId, "category_id" to categoryId))

    suspend fun adjustStock(company: Long, body: AdjustStockRequest): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/inventory/${http.path(company)}/adjust", body = http.json(body))

    suspend fun transferStock(company: Long, body: TransferStockRequest): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/inventory/${http.path(company)}/transfer", body = http.json(body))

    suspend fun purchases(inTransit: Int? = null, q: String? = null): ItemList<PurchaseRow> =
        http.call<ItemList<PurchaseRow>>("GET", "api/v1/app/office/purchases", query = listOf("in_transit" to inTransit, "q" to q))

    suspend fun purchase(company: Long, id: Long): PurchaseDetail =
        http.call<PurchaseDetail>("GET", "api/v1/app/office/purchases/${http.path(company)}/${http.path(id)}")

    suspend fun advancePurchase(company: Long, id: Long, body: AdvancePurchaseRequest): PurchaseDetail =
        http.call<PurchaseDetail>("POST", "api/v1/app/office/purchases/${http.path(company)}/${http.path(id)}/advance", body = http.json(body))

    suspend fun correctPurchaseStep(company: Long, id: Long, body: AdvancePurchaseRequest): PurchaseDetail =
        http.call<PurchaseDetail>("POST", "api/v1/app/office/purchases/${http.path(company)}/${http.path(id)}/step-date", body = http.json(body))

    suspend fun suppliers(q: String? = null): ItemList<SupplierRow> =
        http.call<ItemList<SupplierRow>>("GET", "api/v1/app/office/suppliers", query = listOf("q" to q))

    // ERP Products
    suspend fun products(q: String? = null, status: String? = null, lowStock: Int? = null, company: Long? = null, category: Long? = null): ProductList =
        http.call<ProductList>("GET", "api/v1/app/office/products", query = listOf("q" to q, "status" to status, "low_stock" to lowStock, "company" to company, "category" to category))

    suspend fun productCategories(): ProductCategoriesResponse =
        http.call<ProductCategoriesResponse>("GET", "api/v1/app/office/products/categories")

    suspend fun product(company: Long, id: Long): ProductDetail =
        http.call<ProductDetail>("GET", "api/v1/app/office/products/${http.path(company)}/${http.path(id)}")

    suspend fun stockCard(company: Long, id: Long, warehouseId: Long? = null): StockCard =
        http.call<StockCard>("GET", "api/v1/app/office/inventory/${http.path(company)}/products/${http.path(id)}/card", query = listOf("warehouse_id" to warehouseId))

    suspend fun createProduct(company: Long, fields: Map<String, RequestBody>, image: MultipartBody.Part?): ProductDetail =
        http.call<ProductDetail>("POST", "api/v1/app/office/products/${http.path(company)}", body = http.multipart(fields = fields, parts = listOfNotNull(image)))

    suspend fun updateProduct(company: Long, id: Long, body: UpdateProductRequest): ProductDetail =
        http.call<ProductDetail>("PATCH", "api/v1/app/office/products/${http.path(company)}/${http.path(id)}", body = http.json(body))

    suspend fun uploadProductImage(company: Long, id: Long, image: MultipartBody.Part): ProductDetail =
        http.call<ProductDetail>("POST", "api/v1/app/office/products/${http.path(company)}/${http.path(id)}/image", body = http.multipart(parts = listOfNotNull(image)))

    // ERP Sales Reports
    suspend fun salesReport(period: String = "today"): SalesReportResponse =
        http.call<SalesReportResponse>(
            "GET", "api/v1/app/office/reports/sales",
            // A calendar range ("range:2026-12-01:2026-12-10") goes as period=range&from=…&to=….
            query = com.zamzamint.ims.platform.rangeOf(period)?.let { (from, to) -> listOf("period" to "range", "from" to from.toString(), "to" to to.toString()) }
                ?: listOf("period" to period),
        )

    // O21 Website (read only)
    suspend fun website(): WebsiteResponse =
        http.call<WebsiteResponse>("GET", "api/v1/app/office/website")

    // Website-admin move step 4: the website staff's work and the website content (docs/website-admin-move/PLAN.md).
    suspend fun webLeads(filter: String? = null, q: String? = null, company: Long? = null): WebLeadList =
        http.call<WebLeadList>("GET", "api/v1/app/office/websites/leads", query = listOf("filter" to filter, "q" to q, "company" to company))

    suspend fun webLead(company: Long, id: Long): WebLeadResponse =
        http.call<WebLeadResponse>("GET", "api/v1/app/office/websites/leads/${http.path(company)}/${http.path(id)}")

    suspend fun webLeadContact(company: Long, id: Long, body: WebContactRequest): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/websites/leads/${http.path(company)}/${http.path(id)}/contact", body = http.json(body))

    suspend fun webLeadFollowUp(company: Long, id: Long, body: WebFollowUpRequest): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/websites/leads/${http.path(company)}/${http.path(id)}/follow-up", body = http.json(body))

    suspend fun webLeadStatus(company: Long, id: Long, body: WebStatusRequest): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/websites/leads/${http.path(company)}/${http.path(id)}/status", body = http.json(body))

    suspend fun webForms(status: String? = null, company: Long? = null): WebFormList =
        http.call<WebFormList>("GET", "api/v1/app/office/websites/forms", query = listOf("status" to status, "company" to company))

    suspend fun webFormStatus(company: Long, id: Long, body: WebStatusRequest): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/websites/forms/${http.path(company)}/${http.path(id)}/status", body = http.json(body))

    suspend fun webFormConvert(company: Long, id: Long): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/websites/forms/${http.path(company)}/${http.path(id)}/convert")

    suspend fun webStock(company: Long? = null): WebStockResponse =
        http.call<WebStockResponse>("GET", "api/v1/app/office/websites/stock", query = listOf("company" to company))

    suspend fun webStockRecord(company: Long, body: WebStockRequest): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/websites/stock/${http.path(company)}", body = http.json(body))

    suspend fun webComments(status: String? = null, company: Long? = null): WebCommentList =
        http.call<WebCommentList>("GET", "api/v1/app/office/websites/comments", query = listOf("status" to status, "company" to company))

    suspend fun webCommentStatus(company: Long, id: Long, body: WebStatusRequest): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/websites/comments/${http.path(company)}/${http.path(id)}/status", body = http.json(body))

    suspend fun webContentTypes(): WebContentTypes =
        http.call<WebContentTypes>("GET", "api/v1/app/office/websites/content")

    suspend fun webContent(type: String, q: String? = null, company: Long? = null): WebContentList =
        http.call<WebContentList>("GET", "api/v1/app/office/websites/content/${http.path(type)}", query = listOf("q" to q, "company" to company))

    suspend fun webContentItem(type: String, company: Long, id: Long): WebContentItemResponse =
        http.call<WebContentItemResponse>("GET", "api/v1/app/office/websites/content/${http.path(type)}/${http.path(company)}/${http.path(id)}")

    suspend fun webContentCreate(type: String, company: Long, body: JsonObject): WebContentItemResponse =
        http.call<WebContentItemResponse>("POST", "api/v1/app/office/websites/content/${http.path(type)}/${http.path(company)}", body = http.json(body))

    suspend fun webContentUpdate(type: String, company: Long, id: Long, body: JsonObject): WebContentItemResponse =
        http.call<WebContentItemResponse>("PATCH", "api/v1/app/office/websites/content/${http.path(type)}/${http.path(company)}/${http.path(id)}", body = http.json(body))

    suspend fun webContentPicture(type: String, company: Long, id: Long, fields: Map<String, RequestBody>, picture: MultipartBody.Part?): WebContentItemResponse =
        http.call<WebContentItemResponse>("POST", "api/v1/app/office/websites/content/${http.path(type)}/${http.path(company)}/${http.path(id)}/picture", body = http.multipart(fields = fields, parts = listOfNotNull(picture)))

    suspend fun webInlinePicture(type: String, company: Long, id: Long, picture: MultipartBody.Part): WebInlinePicture =
        http.call<WebInlinePicture>("POST", "api/v1/app/office/websites/content/${http.path(type)}/${http.path(company)}/${http.path(id)}/inline-picture", body = http.multipart(parts = listOfNotNull(picture)))

    suspend fun webProduct(company: Long, id: Long): WebProduct =
        http.call<WebProduct>("GET", "api/v1/app/office/websites/products/${http.path(company)}/${http.path(id)}")

    suspend fun webProductUpdate(company: Long, id: Long, body: JsonObject): WebProduct =
        http.call<WebProduct>("PATCH", "api/v1/app/office/websites/products/${http.path(company)}/${http.path(id)}", body = http.json(body))

    suspend fun webProductGallery(company: Long, id: Long, fields: Map<String, RequestBody>, picture: MultipartBody.Part?): WebProduct =
        http.call<WebProduct>("POST", "api/v1/app/office/websites/products/${http.path(company)}/${http.path(id)}/gallery", body = http.multipart(fields = fields, parts = listOfNotNull(picture)))

    suspend fun webContentDelete(type: String, company: Long, id: Long, body: WebConfirmRequest): OkMessage =
        http.call<OkMessage>("DELETE", "api/v1/app/office/websites/content/${http.path(type)}/${http.path(company)}/${http.path(id)}", body = http.json(body))

    suspend fun webSettings(company: Long): WebSettingsResponse =
        http.call<WebSettingsResponse>("GET", "api/v1/app/office/websites/settings/${http.path(company)}")

    suspend fun webSettingsUpdate(company: Long, body: JsonObject): WebSettingsResponse =
        http.call<WebSettingsResponse>("PATCH", "api/v1/app/office/websites/settings/${http.path(company)}", body = http.json(body))

    suspend fun webSheets(company: Long? = null): WebSheetList =
        http.call<WebSheetList>("GET", "api/v1/app/office/websites/sheets", query = listOf("company" to company))

    suspend fun webSheet(company: Long, id: Long): WebSheetResponse =
        http.call<WebSheetResponse>("GET", "api/v1/app/office/websites/sheets/${http.path(company)}/${http.path(id)}")

    suspend fun webSheetCreate(company: Long, body: WebNewSheetRequest): WebSheetResponse =
        http.call<WebSheetResponse>("POST", "api/v1/app/office/websites/sheets/${http.path(company)}", body = http.json(body))

    suspend fun webSheetUpdate(company: Long, id: Long, body: JsonObject): WebSheetResponse =
        http.call<WebSheetResponse>("PATCH", "api/v1/app/office/websites/sheets/${http.path(company)}/${http.path(id)}", body = http.json(body))

    suspend fun webSheetDelete(company: Long, id: Long, body: WebConfirmRequest): OkMessage =
        http.call<OkMessage>("DELETE", "api/v1/app/office/websites/sheets/${http.path(company)}/${http.path(id)}", body = http.json(body))

    // ERP Courier & Fraud Check
    suspend fun courierBookings(status: String? = null, q: String? = null): ItemList<CourierBookingRow> =
        http.call<ItemList<CourierBookingRow>>("GET", "api/v1/app/office/courier/bookings", query = listOf("status" to status, "q" to q))

    suspend fun syncCourierBooking(company: Long, id: Long): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/courier/${http.path(company)}/bookings/${http.path(id)}/sync")

    suspend fun fraudCheck(phone: String): FraudCheckResponse =
        http.call<FraudCheckResponse>("GET", "api/v1/app/office/courier/fraud-check", query = listOf("phone" to phone))

    suspend fun courierReturns(): ItemList<CourierReturnRow> =
        http.call<ItemList<CourierReturnRow>>("GET", "api/v1/app/office/courier/returns")

    suspend fun completeCourierReturn(company: Long, id: Long): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/courier/${http.path(company)}/returns/${http.path(id)}/complete")

    // ERP Email & SMS
    suspend fun emailThreads(folder: String = "inbox", q: String? = null): EmailThreadList =
        http.call<EmailThreadList>("GET", "api/v1/app/office/email/threads", query = listOf("folder" to folder, "q" to q))

    suspend fun emailThread(company: Long, id: Long): EmailThreadDetail =
        http.call<EmailThreadDetail>("GET", "api/v1/app/office/email/threads/${http.path(company)}/${http.path(id)}")

    suspend fun replyEmail(company: Long, id: Long, body: EmailReplyRequest): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/email/threads/${http.path(company)}/${http.path(id)}/reply", body = http.json(body))

    suspend fun composeEmail(company: Long, body: ComposeEmailRequest): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/email/${http.path(company)}/compose", body = http.json(body))

    // Rich text + files (owner 2026-12-10): the same two routes as multipart.
    suspend fun replyEmailRich(company: Long, id: Long, fields: Map<String, RequestBody>, files: List<MultipartBody.Part>): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/email/threads/${http.path(company)}/${http.path(id)}/reply", body = http.multipart(fields = fields, parts = files))

    suspend fun composeEmailRich(company: Long, fields: Map<String, RequestBody>, files: List<MultipartBody.Part>): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/email/${http.path(company)}/compose", body = http.multipart(fields = fields, parts = files))

    suspend fun emailAttachment(company: Long, id: Long): Response<ResponseBody> =
        http.response<ResponseBody>("GET", "api/v1/app/office/email/attachments/${http.path(company)}/${http.path(id)}")

    suspend fun setMailboxNotify(company: Long, id: Long, body: MailboxNotifyRequest): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/email/mailboxes/${http.path(company)}/${http.path(id)}/notify", body = http.json(body))

    suspend fun smsSummary(): SmsSummaryResponse =
        http.call<SmsSummaryResponse>("GET", "api/v1/app/office/sms/summary")

    // ERP Resellers & Withdrawals
    suspend fun resellers(status: String? = null, q: String? = null): ItemList<ResellerRow> =
        http.call<ItemList<ResellerRow>>("GET", "api/v1/app/office/resellers", query = listOf("status" to status, "q" to q))

    suspend fun approveReseller(company: Long, id: Long): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/resellers/${http.path(company)}/${http.path(id)}/approve")

    suspend fun rejectReseller(company: Long, id: Long, body: NoteRequest): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/resellers/${http.path(company)}/${http.path(id)}/reject", body = http.json(body))

    suspend fun resellerPayouts(status: String? = null): ItemList<ResellerPayoutRow> =
        http.call<ItemList<ResellerPayoutRow>>("GET", "api/v1/app/office/resellers/payout-requests", query = listOf("status" to status))

    suspend fun approveResellerPayout(company: Long, id: Long): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/resellers/payout-requests/${http.path(company)}/${http.path(id)}/approve")

    suspend fun rejectResellerPayout(company: Long, id: Long, body: NoteRequest): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/office/resellers/payout-requests/${http.path(company)}/${http.path(id)}/reject", body = http.json(body))

    // Manager portal (MANAGER-PORTAL-PLAN.md): the web Trade Portal under office/trade/....
    // ---- Quotations (Noor Solar, NOOR-SOLAR-PORTAL-PLAN.md §4)
    suspend fun portalQuotations(companyId: Long?, status: String?, priceType: String?, q: String?): PortalQuoteList =
        http.call<PortalQuoteList>("GET", "api/v1/app/office/quotation-portal", query = listOf("company" to companyId, "status" to status, "price_type" to priceType, "q" to q))

    suspend fun quotationOptions(companyId: Long?, q: String?): QuoteOptions =
        http.call<QuoteOptions>("GET", "api/v1/app/office/quotation-portal/options", query = listOf("company" to companyId, "q" to q))

    suspend fun quotationCustomers(companyId: Long, q: String?): QuoteCustomerList =
        http.call<QuoteCustomerList>("GET", "api/v1/app/office/quotation-portal/customers", query = listOf("company" to companyId, "q" to q))

    suspend fun quotationPrice(companyId: Long, product: Long, variant: Long?, quantity: Int, priceType: String): QuotePrice =
        http.call<QuotePrice>("GET", "api/v1/app/office/quotation-portal/price", query = listOf("company" to companyId, "product" to product, "variant" to variant, "quantity" to quantity, "price_type" to priceType))

    suspend fun quotationStore(company: Long, body: QuoteBody): QuoteResponse =
        http.call<QuoteResponse>("POST", "api/v1/app/office/quotation-portal/${http.path(company)}", body = http.json(body))

    suspend fun portalQuotation(company: Long, id: Long): QuoteResponse =
        http.call<QuoteResponse>("GET", "api/v1/app/office/quotation-portal/${http.path(company)}/${http.path(id)}")

    suspend fun quotationUpdate(company: Long, id: Long, body: QuoteBody): QuoteResponse =
        http.call<QuoteResponse>("PUT", "api/v1/app/office/quotation-portal/${http.path(company)}/${http.path(id)}", body = http.json(body))

    suspend fun quotationStatus(company: Long, id: Long, body: QuoteStatusBody): QuoteResponse =
        http.call<QuoteResponse>("POST", "api/v1/app/office/quotation-portal/${http.path(company)}/${http.path(id)}/status", body = http.json(body))

    suspend fun portalQuotationPdf(company: Long, id: Long): Response<ResponseBody> =
        http.response<ResponseBody>("GET", "api/v1/app/office/quotation-portal/${http.path(company)}/${http.path(id)}/pdf")

    suspend fun tradeHome(companyId: Long? = null): TradeHome =
        http.call<TradeHome>("GET", "api/v1/app/office/trade/home", query = listOf("company" to companyId))

    // Manager portal M2: Sales (challans), Dues, Stock.
    suspend fun tradeChallans(companyId: Long?, status: String?, withDue: Int?, q: String?, page: Int): TradeChallanList =
        http.call<TradeChallanList>("GET", "api/v1/app/office/trade/challans", query = listOf("company" to companyId, "status" to status, "with_due" to withDue, "q" to q, "page" to page))

    suspend fun tradeChallanForm(companyId: Long?): TradeChallanForm =
        http.call<TradeChallanForm>("GET", "api/v1/app/office/trade/challans/new", query = listOf("company" to companyId))

    suspend fun tradeChallanPreview(companyId: Long, body: TradeChallanBody): TradeChallanPreview =
        http.call<TradeChallanPreview>("POST", "api/v1/app/office/trade/challans/preview", query = listOf("company" to companyId), body = http.json(body))

    suspend fun tradeChallanStore(company: Long, body: TradeChallanBody): TradeChallanResponse =
        http.call<TradeChallanResponse>("POST", "api/v1/app/office/trade/challans/${http.path(company)}", body = http.json(body))

    suspend fun tradeChallan(company: Long, id: Long): TradeChallanResponse =
        http.call<TradeChallanResponse>("GET", "api/v1/app/office/trade/challans/${http.path(company)}/${http.path(id)}")

    suspend fun tradeChallanReceive(company: Long, id: Long, body: TradeReceiveBody): TradeChallanResponse =
        http.call<TradeChallanResponse>("POST", "api/v1/app/office/trade/challans/${http.path(company)}/${http.path(id)}/receive", body = http.json(body))

    suspend fun tradeChallanSerials(company: Long, id: Long, body: TradeSerialsBody): TradeChallanResponse =
        http.call<TradeChallanResponse>("POST", "api/v1/app/office/trade/challans/${http.path(company)}/${http.path(id)}/serials", body = http.json(body))

    suspend fun tradeChallanCancel(company: Long, id: Long, body: TradeCancelBody): TradeChallanResponse =
        http.call<TradeChallanResponse>("POST", "api/v1/app/office/trade/challans/${http.path(company)}/${http.path(id)}/cancel", body = http.json(body))

    suspend fun tradeChallanPdf(company: Long, id: Long): Response<ResponseBody> =
        http.response<ResponseBody>("GET", "api/v1/app/office/trade/challans/${http.path(company)}/${http.path(id)}/pdf")

    suspend fun tradeDues(companyId: Long?, q: String?, page: Int): TradeDueList =
        http.call<TradeDueList>("GET", "api/v1/app/office/trade/dues", query = listOf("company" to companyId, "q" to q, "page" to page))

    suspend fun tradeDueOptions(company: Long, customer: Long): TradeDueOptions =
        http.call<TradeDueOptions>("GET", "api/v1/app/office/trade/dues/${http.path(company)}/${http.path(customer)}")

    suspend fun tradeDueReceive(company: Long, customer: Long, body: TradeReceiveBody): TradeDueReceived =
        http.call<TradeDueReceived>("POST", "api/v1/app/office/trade/dues/${http.path(company)}/${http.path(customer)}/receive", body = http.json(body))

    suspend fun tradeStock(companyId: Long?, low: Int?, q: String?, page: Int): TradeStockList =
        http.call<TradeStockList>("GET", "api/v1/app/office/trade/stock", query = listOf("company" to companyId, "low" to low, "q" to q, "page" to page))

    suspend fun tradeStockStore(company: Long, body: TradeItemBody): TradeStockSaved =
        http.call<TradeStockSaved>("POST", "api/v1/app/office/trade/stock/${http.path(company)}", body = http.json(body))

    suspend fun tradeStockUpdate(company: Long, id: Long, body: TradeItemBody): TradeStockSaved =
        http.call<TradeStockSaved>("POST", "api/v1/app/office/trade/stock/${http.path(company)}/${http.path(id)}/update", body = http.json(body))

    suspend fun tradeStockCorrect(company: Long, id: Long, body: TradeCorrectBody): TradeStockSaved =
        http.call<TradeStockSaved>("POST", "api/v1/app/office/trade/stock/${http.path(company)}/${http.path(id)}/correct", body = http.json(body))

    // Manager portal M3: Imports (Goods in + journey), LC files, Landed cost, Serial numbers.
    // The detail answers come as JSON objects: Repository reads the shared Warehouse payload and the Trade extras from each.
    suspend fun tradeImports(companyId: Long?, filter: String?, q: String?, page: Int): TradeImportList =
        http.call<TradeImportList>("GET", "api/v1/app/office/trade/imports", query = listOf("company" to companyId, "filter" to filter, "q" to q, "page" to page))

    suspend fun tradeGoodsInForm(companyId: Long?): TradeGoodsInForm =
        http.call<TradeGoodsInForm>("GET", "api/v1/app/office/trade/imports/new", query = listOf("company" to companyId))

    suspend fun tradeGoodsInStore(company: Long, body: TradeGoodsInBody): JsonObject =
        http.call<JsonObject>("POST", "api/v1/app/office/trade/imports/${http.path(company)}", body = http.json(body))

    suspend fun tradeSupplierStore(company: Long, body: TradeNameBody): TradeSupplierAdded =
        http.call<TradeSupplierAdded>("POST", "api/v1/app/office/trade/imports/${http.path(company)}/suppliers", body = http.json(body))

    suspend fun tradeImport(company: Long, id: Long): JsonObject =
        http.call<JsonObject>("GET", "api/v1/app/office/trade/imports/${http.path(company)}/${http.path(id)}")

    suspend fun tradeImportAdvance(company: Long, id: Long, body: AdvancePurchaseRequest): JsonObject =
        http.call<JsonObject>("POST", "api/v1/app/office/trade/imports/${http.path(company)}/${http.path(id)}/advance", body = http.json(body))

    suspend fun tradeImportStepDate(company: Long, id: Long, body: AdvancePurchaseRequest): JsonObject =
        http.call<JsonObject>("POST", "api/v1/app/office/trade/imports/${http.path(company)}/${http.path(id)}/step-date", body = http.json(body))

    suspend fun tradeImportArrived(company: Long, id: Long): JsonObject =
        http.call<JsonObject>("POST", "api/v1/app/office/trade/imports/${http.path(company)}/${http.path(id)}/arrived")

    suspend fun tradeImportLogistics(company: Long, id: Long, body: UpdateImportLogisticsRequest): JsonObject =
        http.call<JsonObject>("POST", "api/v1/app/office/trade/imports/${http.path(company)}/${http.path(id)}/logistics", body = http.json(body))

    suspend fun tradeImportTransportMode(company: Long, id: Long, body: TransportModeRequest): JsonObject =
        http.call<JsonObject>("POST", "api/v1/app/office/trade/imports/${http.path(company)}/${http.path(id)}/transport-mode", body = http.json(body))

    suspend fun tradeImportPaymentTerms(company: Long, id: Long, body: PaymentTermsRequest): JsonObject =
        http.call<JsonObject>("POST", "api/v1/app/office/trade/imports/${http.path(company)}/${http.path(id)}/payment-terms", body = http.json(body))

    suspend fun tradeImportPaperUpload(company: Long, id: Long, file: MultipartBody.Part, kind: RequestBody, label: RequestBody? = null): JsonObject =
        http.call<JsonObject>("POST", "api/v1/app/office/trade/imports/${http.path(company)}/${http.path(id)}/attachments", body = http.multipart(named = listOf("kind" to kind, "label" to label), parts = listOfNotNull(file)))

    suspend fun tradeImportPaper(company: Long, id: Long, attachment: Long): Response<ResponseBody> =
        http.response<ResponseBody>("GET", "api/v1/app/office/trade/imports/${http.path(company)}/${http.path(id)}/attachments/${http.path(attachment)}")

    suspend fun tradeImportDocument(company: Long, id: Long, type: String, format: String? = null): Response<ResponseBody> =
        http.response<ResponseBody>("GET", "api/v1/app/office/trade/imports/${http.path(company)}/${http.path(id)}/documents/${http.path(type)}", query = listOf("format" to format))

    suspend fun tradeImportPiDetails(company: Long, id: Long, body: PiDetailsRequest): JsonObject =
        http.call<JsonObject>("POST", "api/v1/app/office/trade/imports/${http.path(company)}/${http.path(id)}/pi-details", body = http.json(body))

    suspend fun tradeImportBankLetter(company: Long, id: Long, body: BankLetterRequest): Response<ResponseBody> =
        http.response<ResponseBody>("POST", "api/v1/app/office/trade/imports/${http.path(company)}/${http.path(id)}/bank-letter", body = http.json(body))

    suspend fun tradeLcFiles(companyId: Long?, stage: String?, q: String?, page: Int): TradeLcList =
        http.call<TradeLcList>("GET", "api/v1/app/office/trade/lc-files", query = listOf("company" to companyId, "stage" to stage, "q" to q, "page" to page))

    suspend fun tradeLcForm(companyId: Long?): TradeLcForm =
        http.call<TradeLcForm>("GET", "api/v1/app/office/trade/lc-files/new", query = listOf("company" to companyId))

    suspend fun tradeLcStore(company: Long, body: JsonObject): JsonObject =
        http.call<JsonObject>("POST", "api/v1/app/office/trade/lc-files/${http.path(company)}", body = http.json(body))

    suspend fun tradeLc(company: Long, id: Long): JsonObject =
        http.call<JsonObject>("GET", "api/v1/app/office/trade/lc-files/${http.path(company)}/${http.path(id)}")

    suspend fun tradeLcUpdate(company: Long, id: Long, body: JsonObject): JsonObject =
        http.call<JsonObject>("POST", "api/v1/app/office/trade/lc-files/${http.path(company)}/${http.path(id)}/update", body = http.json(body))

    suspend fun tradeLcNextStage(company: Long, id: Long): JsonObject =
        http.call<JsonObject>("POST", "api/v1/app/office/trade/lc-files/${http.path(company)}/${http.path(id)}/next-stage")

    suspend fun tradeLcSerials(company: Long, id: Long, body: TradeSerialsAddBody): JsonObject =
        http.call<JsonObject>("POST", "api/v1/app/office/trade/lc-files/${http.path(company)}/${http.path(id)}/serials", body = http.json(body))

    suspend fun tradeLcScanUpload(company: Long, id: Long, file: MultipartBody.Part, label: RequestBody? = null): JsonObject =
        http.call<JsonObject>("POST", "api/v1/app/office/trade/lc-files/${http.path(company)}/${http.path(id)}/scans", body = http.multipart(named = listOf("label" to label), parts = listOfNotNull(file)))

    suspend fun tradeLcScan(company: Long, id: Long, attachment: Long): Response<ResponseBody> =
        http.response<ResponseBody>("GET", "api/v1/app/office/trade/lc-files/${http.path(company)}/${http.path(id)}/scans/${http.path(attachment)}")

    suspend fun tradeLcPurchasePaper(company: Long, id: Long, attachment: Long): Response<ResponseBody> =
        http.response<ResponseBody>("GET", "api/v1/app/office/trade/lc-files/${http.path(company)}/${http.path(id)}/purchase-papers/${http.path(attachment)}")

    suspend fun tradeLcPaper(company: Long, id: Long, document: String): Response<ResponseBody> =
        http.response<ResponseBody>("GET", "api/v1/app/office/trade/lc-files/${http.path(company)}/${http.path(id)}/papers/${http.path(document)}")

    suspend fun tradeLandedCost(company: Long, id: Long): JsonObject =
        http.call<JsonObject>("GET", "api/v1/app/office/trade/lc-files/${http.path(company)}/${http.path(id)}/landed-cost")

    suspend fun tradeLandedCostAdd(company: Long, id: Long, body: AddLandedCostLineRequest): JsonObject =
        http.call<JsonObject>("POST", "api/v1/app/office/trade/lc-files/${http.path(company)}/${http.path(id)}/landed-cost/lines", body = http.json(body))

    suspend fun tradeLandedCostRemove(company: Long, id: Long, line: Long): JsonObject =
        http.call<JsonObject>("DELETE", "api/v1/app/office/trade/lc-files/${http.path(company)}/${http.path(id)}/landed-cost/lines/${http.path(line)}")

    suspend fun tradeLandedCostRate(company: Long, id: Long, body: TradeRateBody): JsonObject =
        http.call<JsonObject>("POST", "api/v1/app/office/trade/lc-files/${http.path(company)}/${http.path(id)}/landed-cost/rate", body = http.json(body))

    suspend fun tradeLandedCostApply(company: Long, id: Long): JsonObject =
        http.call<JsonObject>("POST", "api/v1/app/office/trade/lc-files/${http.path(company)}/${http.path(id)}/landed-cost/apply")

    suspend fun tradeSerials(companyId: Long?, sold: String?, q: String?, page: Int): TradeSerialList =
        http.call<TradeSerialList>("GET", "api/v1/app/office/trade/serials", query = listOf("company" to companyId, "sold" to sold, "q" to q, "page" to page))

    // Manager portal M4: Cash and bank accounts, Cash book, Balance sheet, Reports.
    suspend fun tradeAccounts(companyId: Long?): TradeMoneyAccountList =
        http.call<TradeMoneyAccountList>("GET", "api/v1/app/office/trade/accounts", query = listOf("company" to companyId))

    suspend fun tradeAccountStore(company: Long, body: TradeMoneyAccountBody): TradeMoneyAccountSaved =
        http.call<TradeMoneyAccountSaved>("POST", "api/v1/app/office/trade/accounts/${http.path(company)}", body = http.json(body))

    suspend fun tradeAccountUpdate(company: Long, id: Long, body: TradeMoneyAccountBody): TradeMoneyAccountSaved =
        http.call<TradeMoneyAccountSaved>("POST", "api/v1/app/office/trade/accounts/${http.path(company)}/${http.path(id)}/update", body = http.json(body))

    suspend fun tradeCashBook(companyId: Long?, mode: String, date: String?): TradeCashBook =
        http.call<TradeCashBook>("GET", "api/v1/app/office/trade/cash-book", query = listOf("company" to companyId, "mode" to mode, "date" to date))

    suspend fun tradeMoveMoney(company: Long, body: TradeMoveMoneyBody): TradeDone =
        http.call<TradeDone>("POST", "api/v1/app/office/trade/cash-book/${http.path(company)}/move-money", body = http.json(body))

    suspend fun tradePaySupplier(company: Long, body: TradePaySupplierBody): TradeDone =
        http.call<TradeDone>("POST", "api/v1/app/office/trade/cash-book/${http.path(company)}/pay-supplier", body = http.json(body))

    suspend fun tradeRecordCost(company: Long, body: TradeCostBody): TradeDone =
        http.call<TradeDone>("POST", "api/v1/app/office/trade/cash-book/${http.path(company)}/cost", body = http.json(body))

    suspend fun tradeBalanceSheet(companyId: Long?): TradeBalanceSheet =
        http.call<TradeBalanceSheet>("GET", "api/v1/app/office/trade/balance-sheet", query = listOf("company" to companyId))

    suspend fun tradeReports(companyId: Long?): TradeReportList =
        http.call<TradeReportList>("GET", "api/v1/app/office/trade/reports", query = listOf("company" to companyId))

    suspend fun tradeReport(report: String, companyId: Long?, from: String?, to: String?): TradeReport =
        http.call<TradeReport>("GET", "api/v1/app/office/trade/reports/${http.path(report)}", query = listOf("company" to companyId, "from" to from, "to" to to))

    suspend fun tradeReportFile(company: Long, report: String, format: String, from: String?, to: String?): Response<ResponseBody> =
        http.response<ResponseBody>("GET", "api/v1/app/office/trade/reports/${http.path(company)}/${http.path(report)}/${http.path(format)}", query = listOf("from" to from, "to" to to))

    // Manager portal M5: Bring in old data, Business profile.
    suspend fun tradeImportPage(companyId: Long?): TradeImportPage =
        http.call<TradeImportPage>("GET", "api/v1/app/office/trade/import", query = listOf("company" to companyId))

    suspend fun tradeImportSample(company: Long, kind: String): Response<ResponseBody> =
        http.response<ResponseBody>("GET", "api/v1/app/office/trade/import/${http.path(company)}/sample/${http.path(kind)}")

    suspend fun tradeImportUpload(company: Long, kind: String, file: MultipartBody.Part): TradeImportDone =
        http.call<TradeImportDone>("POST", "api/v1/app/office/trade/import/${http.path(company)}/${http.path(kind)}", body = http.multipart(parts = listOfNotNull(file)))

    suspend fun tradeProfile(companyId: Long?): TradeProfile =
        http.call<TradeProfile>("GET", "api/v1/app/office/trade/profile", query = listOf("company" to companyId))

    suspend fun tradeProfileSave(company: Long, body: TradeProfileBody): TradeProfile =
        http.call<TradeProfile>("POST", "api/v1/app/office/trade/profile/${http.path(company)}", body = http.json(body))

    suspend fun tradeLetterhead(company: Long): ResponseBody =
        http.call<ResponseBody>("GET", "api/v1/app/office/trade/profile/${http.path(company)}/letterhead")

    suspend fun tradeLetterheadUpload(company: Long, letterhead: MultipartBody.Part): TradeProfile =
        http.call<TradeProfile>("POST", "api/v1/app/office/trade/profile/${http.path(company)}/letterhead", body = http.multipart(parts = listOfNotNull(letterhead)))

    suspend fun tradeLetterheadRemove(company: Long): TradeProfile =
        http.call<TradeProfile>("DELETE", "api/v1/app/office/trade/profile/${http.path(company)}/letterhead")

    // Warehouse (W1–W6)
    // CEO Accounts Center (owner 2026-12-26): one company, the account picked from a list.
    private fun accountsPeriod(period: String): List<Pair<String, Any?>> =
        com.zamzamint.ims.platform.rangeOf(period)?.let { (from, to) -> listOf("period" to "range", "from" to from.toString(), "to" to to.toString()) }
            ?: listOf("period" to period)

    suspend fun accountsCenter(companyId: Long?, period: String): AccountsCenter =
        http.call<AccountsCenter>("GET", "api/v1/app/office/accounts", query = listOf<Pair<String, Any?>>("company_id" to companyId) + accountsPeriod(period))

    suspend fun accountPage(company: Long, account: Long, period: String): AccountPage =
        http.call<AccountPage>("GET", "api/v1/app/office/accounts/${http.path(company)}/accounts/${http.path(account)}", query = accountsPeriod(period))

    // Accounts phase 2: import money (OfficeAccountsImportsController), read only.
    suspend fun accountsImports(companyId: Long?, filter: String): ImportMoneyList =
        http.call<ImportMoneyList>("GET", "api/v1/app/office/accounts/imports", query = listOf("company_id" to companyId, "filter" to filter))

    // "ক্রয় সামারি" (owner 2027-01-02): one month's buying in the owner's report style.
    suspend fun purchaseSummary(companyId: Long?, month: String?): PurchaseSummary =
        http.call<PurchaseSummary>("GET", "api/v1/app/office/accounts/purchase-summary", query = listOf("company_id" to companyId, "month" to month))

    suspend fun accountsImport(company: Long, purchase: Long): ImportMoneyDetail =
        http.call<ImportMoneyDetail>("GET", "api/v1/app/office/accounts/imports/${http.path(company)}/${http.path(purchase)}")

    suspend fun accountsOptions(company: Long): AccountsOptions =
        http.call<AccountsOptions>("GET", "api/v1/app/office/accounts/${http.path(company)}/options")

    suspend fun accountsMove(company: Long, body: TradeMoveMoneyBody): TradeDone =
        http.call<TradeDone>("POST", "api/v1/app/office/accounts/${http.path(company)}/move", body = http.json(body))

    suspend fun accountsPaySupplier(company: Long, body: TradePaySupplierBody): TradeDone =
        http.call<TradeDone>("POST", "api/v1/app/office/accounts/${http.path(company)}/pay-supplier", body = http.json(body))

    suspend fun accountsCost(company: Long, body: TradeCostBody): TradeDone =
        http.call<TradeDone>("POST", "api/v1/app/office/accounts/${http.path(company)}/cost", body = http.json(body))

    // Scan parcels (ERP audit A5): the website's lookup and batch move.
    suspend fun scanParcelFind(company: Long, code: String?): ScanParcelsFind =
        http.call<ScanParcelsFind>("GET", "api/v1/app/office/orders/${http.path(company)}/scan", query = listOf("code" to code))

    suspend fun scanParcelsMove(company: Long, body: ScanParcelsMove): ScanParcelsMoved =
        http.call<ScanParcelsMoved>("POST", "api/v1/app/office/orders/${http.path(company)}/scan/move", body = http.json(body))

    // Scan returns (ERP audit A5, part 2): the website's count of what came back.
    suspend fun returnScanFind(company: Long, code: String): ReturnScan =
        http.call<ReturnScan>("GET", "api/v1/app/office/orders/${http.path(company)}/returns-scan", query = listOf("code" to code))

    suspend fun returnScanMark(company: Long, order: Long, body: ReturnScanMark): ReturnScan =
        http.call<ReturnScan>("POST", "api/v1/app/office/orders/${http.path(company)}/returns-scan/${http.path(order)}/mark", body = http.json(body))

    suspend fun returnScanCount(company: Long, order: Long, body: ReturnScanCount): ReturnScan =
        http.call<ReturnScan>("POST", "api/v1/app/office/orders/${http.path(company)}/returns-scan/${http.path(order)}/count", body = http.json(body))

    suspend fun returnScanParcel(company: Long, order: Long): ReturnScan =
        http.call<ReturnScan>("POST", "api/v1/app/office/orders/${http.path(company)}/returns-scan/${http.path(order)}/parcel")

    // "Record a cost" read from a receipt photo (ERP audit A4): the web's Smart Scan and its Publish.
    suspend fun costScanRead(company: Long, photo: MultipartBody.Part): CostScan =
        http.call<CostScan>("POST", "api/v1/app/office/accounts/${http.path(company)}/cost/scan", body = http.multipart(parts = listOf(photo)))

    suspend fun costScan(company: Long, id: Long): CostScan =
        http.call<CostScan>("GET", "api/v1/app/office/accounts/${http.path(company)}/cost/scan/${http.path(id)}")

    suspend fun costScanSave(company: Long, id: Long, body: CostScanSave): TradeDone =
        http.call<TradeDone>("POST", "api/v1/app/office/accounts/${http.path(company)}/cost/scan/${http.path(id)}/save", body = http.json(body))

    // Accounts Center phase 3: the waiting vouchers and the web's Verify / Approve / Reject (AccountsVouchers.kt).
    suspend fun accountsVouchers(company: Long): WaitingVouchers =
        http.call<WaitingVouchers>("GET", "api/v1/app/office/accounts/${http.path(company)}/vouchers")

    suspend fun accountsVoucherVerify(company: Long, id: Long): VoucherDone =
        http.call<VoucherDone>("POST", "api/v1/app/office/accounts/${http.path(company)}/vouchers/${http.path(id)}/verify")

    suspend fun accountsVoucherApprove(company: Long, id: Long): VoucherDone =
        http.call<VoucherDone>("POST", "api/v1/app/office/accounts/${http.path(company)}/vouchers/${http.path(id)}/approve")

    suspend fun accountsVoucherReject(company: Long, id: Long, body: VoucherRejectBody): VoucherDone =
        http.call<VoucherDone>("POST", "api/v1/app/office/accounts/${http.path(company)}/vouchers/${http.path(id)}/reject", body = http.json(body))

    // "Money came in" (ERP audit A3): the web's credit voucher, waiting for Verify and Approve.
    suspend fun moneyInCustomers(company: Long, q: String): MoneyInCustomers =
        http.call<MoneyInCustomers>("GET", "api/v1/app/office/accounts/${http.path(company)}/money-in/customers", query = listOf("q" to q))

    suspend fun moneyInInvoices(company: Long, customer: Long): MoneyInInvoices =
        http.call<MoneyInInvoices>("GET", "api/v1/app/office/accounts/${http.path(company)}/money-in/customers/${http.path(customer)}/invoices")

    suspend fun moneyIn(company: Long, body: MoneyInBody): VoucherDone =
        http.call<VoucherDone>("POST", "api/v1/app/office/accounts/${http.path(company)}/money-in", body = http.json(body))

    /** type: expenses / ledger / customer-dues / supplier-dues / profit; format: pdf / xlsx. */
    suspend fun accountsReport(company: Long, type: String, period: String, format: String): Response<ResponseBody> =
        http.response<ResponseBody>("GET", "api/v1/app/office/accounts/${http.path(company)}/report/${http.path(type)}", query = accountsPeriod(period) + listOf("format" to format))

    // CEO Quotations (docs/mobile-app/CEO-QUOTATIONS-PLAN.md): read only, one company at a time.
    suspend fun ceoQuotations(companyId: Long?, period: String, status: String, q: String): CeoQuotations =
        http.call<CeoQuotations>(
            "GET", "api/v1/app/office/ceo-quotations",
            query = listOf("company_id" to companyId, "status" to status, "q" to q.ifBlank { null }) + quotationPeriodQuery(period),
        )

    suspend fun ceoQuotation(company: Long, id: Long): CeoQuotationDetail =
        http.call<CeoQuotationDetail>("GET", "api/v1/app/office/ceo-quotations/${http.path(company)}/${http.path(id)}")

    suspend fun warehouseHome(companyId: Long? = null): WarehouseHome =
        http.call<WarehouseHome>("GET", "api/v1/app/office/warehouse/home", query = listOf("company_id" to companyId))

    suspend fun warehouseImports(filter: String = "in_transit", q: String? = null, companyId: Long? = null): WarehouseImportList =
        http.call<WarehouseImportList>("GET", "api/v1/app/office/warehouse/imports", query = listOf("filter" to filter, "q" to q, "company_id" to companyId))

    suspend fun warehouseImportCreateOptions(companyId: Long? = null, q: String? = null): WarehousePurchaseCreateOptions =
        http.call<WarehousePurchaseCreateOptions>("GET", "api/v1/app/office/warehouse/imports/create-options", query = listOf("company_id" to companyId, "q" to q))

    suspend fun createWarehouseImport(company: Long, body: CreateWarehousePurchaseRequest): WarehouseImportDetail =
        http.call<WarehouseImportDetail>("POST", "api/v1/app/office/warehouse/imports/${http.path(company)}", body = http.json(body))

    suspend fun warehouseImport(company: Long, id: Long): WarehouseImportDetail =
        http.call<WarehouseImportDetail>("GET", "api/v1/app/office/warehouse/imports/${http.path(company)}/${http.path(id)}")

    suspend fun advanceWarehouseImport(company: Long, id: Long, body: AdvancePurchaseRequest): WarehouseImportDetail =
        http.call<WarehouseImportDetail>("POST", "api/v1/app/office/warehouse/imports/${http.path(company)}/${http.path(id)}/advance", body = http.json(body))

    suspend fun correctWarehouseImportStep(company: Long, id: Long, body: AdvancePurchaseRequest): WarehouseImportDetail =
        http.call<WarehouseImportDetail>("POST", "api/v1/app/office/warehouse/imports/${http.path(company)}/${http.path(id)}/step-date", body = http.json(body))

    suspend fun updateWarehouseImportLogistics(company: Long, id: Long, body: UpdateImportLogisticsRequest): WarehouseImportDetail =
        http.call<WarehouseImportDetail>("POST", "api/v1/app/office/warehouse/imports/${http.path(company)}/${http.path(id)}/logistics", body = http.json(body))

    suspend fun downloadImportDocument(company: Long, id: Long, type: String, format: String = "pdf"): Response<ResponseBody> =
        http.response<ResponseBody>("GET", "api/v1/app/office/warehouse/imports/${http.path(company)}/${http.path(id)}/documents/${http.path(type)}", query = listOf("format" to format))

    /** The PI's own details (owner 2026-12-13): PI no./date, USD price and HS code per item. */
    suspend fun saveImportPiDetails(company: Long, id: Long, body: PiDetailsRequest): WarehouseImportDetail =
        http.call<WarehouseImportDetail>("POST", "api/v1/app/office/warehouse/imports/${http.path(company)}/${http.path(id)}/pi-details", body = http.json(body))

    /** The bank request letter (LC opening / TT payment) as PDF or Word. */
    suspend fun downloadBankLetter(company: Long, id: Long, body: BankLetterRequest): Response<ResponseBody> =
        http.response<ResponseBody>("POST", "api/v1/app/office/warehouse/imports/${http.path(company)}/${http.path(id)}/bank-letter", body = http.json(body))

    suspend fun changeImportTransportMode(company: Long, id: Long, body: TransportModeRequest): WarehouseImportDetail =
        http.call<WarehouseImportDetail>("POST", "api/v1/app/office/warehouse/imports/${http.path(company)}/${http.path(id)}/transport-mode", body = http.json(body))

    suspend fun setImportPaymentTerms(company: Long, id: Long, body: PaymentTermsRequest): WarehouseImportDetail =
        http.call<WarehouseImportDetail>("POST", "api/v1/app/office/warehouse/imports/${http.path(company)}/${http.path(id)}/payment-terms", body = http.json(body))

    suspend fun uploadImportPaper(company: Long, id: Long, file: MultipartBody.Part, kind: RequestBody, label: RequestBody? = null): WarehouseImportDetail =
        http.call<WarehouseImportDetail>("POST", "api/v1/app/office/warehouse/imports/${http.path(company)}/${http.path(id)}/attachments", body = http.multipart(named = listOf("kind" to kind, "label" to label), parts = listOfNotNull(file)))

    suspend fun saveImportPaperFromEmail(company: Long, id: Long, body: PaperFromEmailRequest): WarehouseImportDetail =
        http.call<WarehouseImportDetail>("POST", "api/v1/app/office/warehouse/imports/${http.path(company)}/${http.path(id)}/attachments/from-email", body = http.json(body))

    suspend fun downloadImportPaper(company: Long, id: Long, attachment: Long): Response<ResponseBody> =
        http.response<ResponseBody>("GET", "api/v1/app/office/warehouse/imports/${http.path(company)}/${http.path(id)}/attachments/${http.path(attachment)}")

    suspend fun createQuickSupplier(company: Long, body: CreateQuickSupplierRequest): QuickSupplierResponse =
        http.call<QuickSupplierResponse>("POST", "api/v1/app/office/warehouse/suppliers/${http.path(company)}", body = http.json(body))

    suspend fun createQuickProduct(company: Long, body: CreateQuickProductRequest): QuickProductResponse =
        http.call<QuickProductResponse>("POST", "api/v1/app/office/warehouse/products/${http.path(company)}", body = http.json(body))

    suspend fun warehouseLcFiles(stage: String? = null, q: String? = null, companyId: Long? = null): WarehouseLcList =
        http.call<WarehouseLcList>("GET", "api/v1/app/office/warehouse/lc-files", query = listOf("stage" to stage, "q" to q, "company_id" to companyId))

    suspend fun warehouseLcCreateOptions(companyId: Long? = null): WarehouseLcCreateOptions =
        http.call<WarehouseLcCreateOptions>("GET", "api/v1/app/office/warehouse/lc-files/create-options", query = listOf("company_id" to companyId))

    suspend fun createWarehouseLc(company: Long, body: CreateWarehouseLcRequest): WarehouseLcDetail =
        http.call<WarehouseLcDetail>("POST", "api/v1/app/office/warehouse/lc-files/${http.path(company)}", body = http.json(body))

    suspend fun warehouseLc(company: Long, id: Long): WarehouseLcDetail =
        http.call<WarehouseLcDetail>("GET", "api/v1/app/office/warehouse/lc-files/${http.path(company)}/${http.path(id)}")

    suspend fun updateWarehouseLc(company: Long, id: Long, body: UpdateWarehouseLcRequest): WarehouseLcDetail =
        http.call<WarehouseLcDetail>("POST", "api/v1/app/office/warehouse/lc-files/${http.path(company)}/${http.path(id)}/update", body = http.json(body))

    suspend fun nextWarehouseLcStage(company: Long, id: Long): WarehouseLcDetail =
        http.call<WarehouseLcDetail>("POST", "api/v1/app/office/warehouse/lc-files/${http.path(company)}/${http.path(id)}/next-stage")

    suspend fun uploadLcAttachment(company: Long, id: Long, file: MultipartBody.Part, label: RequestBody? = null): WarehouseLcDetail =
        http.call<WarehouseLcDetail>("POST", "api/v1/app/office/warehouse/lc-files/${http.path(company)}/${http.path(id)}/attachments", body = http.multipart(named = listOf("label" to label), parts = listOfNotNull(file)))

    suspend fun downloadLcAttachment(company: Long, id: Long, attachment: Long): Response<ResponseBody> =
        http.response<ResponseBody>("GET", "api/v1/app/office/warehouse/lc-files/${http.path(company)}/${http.path(id)}/attachments/${http.path(attachment)}")

    suspend fun downloadLcPaper(company: Long, id: Long, document: String): Response<ResponseBody> =
        http.response<ResponseBody>("GET", "api/v1/app/office/warehouse/lc-files/${http.path(company)}/${http.path(id)}/papers/${http.path(document)}")

    suspend fun warehouseLandedCost(company: Long, id: Long): WarehouseLandedCost =
        http.call<WarehouseLandedCost>("GET", "api/v1/app/office/warehouse/lc-files/${http.path(company)}/${http.path(id)}/landed-cost")

    suspend fun addLandedCostLine(company: Long, id: Long, body: AddLandedCostLineRequest): WarehouseLandedCost =
        http.call<WarehouseLandedCost>("POST", "api/v1/app/office/warehouse/lc-files/${http.path(company)}/${http.path(id)}/landed-cost/lines", body = http.json(body))

    suspend fun deleteLandedCostLine(company: Long, id: Long, line: Long): WarehouseLandedCost =
        http.call<WarehouseLandedCost>("DELETE", "api/v1/app/office/warehouse/lc-files/${http.path(company)}/${http.path(id)}/landed-cost/lines/${http.path(line)}")

    suspend fun applyLandedCost(company: Long, id: Long): WarehouseLandedCost =
        http.call<WarehouseLandedCost>("POST", "api/v1/app/office/warehouse/lc-files/${http.path(company)}/${http.path(id)}/landed-cost/apply")

    suspend fun warehouseShipments(q: String? = null, companyId: Long? = null): WarehouseShipmentsResponse =
        http.call<WarehouseShipmentsResponse>("GET", "api/v1/app/office/warehouse/shipments", query = listOf("q" to q, "company_id" to companyId))

    suspend fun updateShipmentStatus(company: Long, id: Long, body: StatusUpdateRequest): ShipmentStatusResponse =
        http.call<ShipmentStatusResponse>("POST", "api/v1/app/office/warehouse/shipments/${http.path(company)}/${http.path(id)}/status", body = http.json(body))

    suspend fun updateContainerStatus(company: Long, id: Long, body: StatusUpdateRequest): ContainerStatusResponse =
        http.call<ContainerStatusResponse>("POST", "api/v1/app/office/warehouse/containers/${http.path(company)}/${http.path(id)}/status", body = http.json(body))

    suspend fun warehouseSuppliers(q: String? = null, companyId: Long? = null): WarehouseSuppliersResponse =
        http.call<WarehouseSuppliersResponse>("GET", "api/v1/app/office/warehouse/suppliers", query = listOf("q" to q, "company_id" to companyId))

    /** One supplier: the web's Supplier Account, the goods receipts (GRN) and the payments (ERP audit A6 + A9). */
    suspend fun warehouseSupplierAccount(company: Long, supplier: Long): SupplierAccount =
        http.call<SupplierAccount>("GET", "api/v1/app/office/warehouse/suppliers/${http.path(company)}/${http.path(supplier)}")

    // Investor
    suspend fun myProjects(): ItemList<MyProject> =
        http.call<ItemList<MyProject>>("GET", "api/v1/app/investor/projects")

    suspend fun myProject(company: Long, id: Long): MyProjectDetail =
        http.call<MyProjectDetail>("GET", "api/v1/app/investor/projects/${http.path(company)}/${http.path(id)}")

    suspend fun payouts(): ItemList<PayoutRow> =
        http.call<ItemList<PayoutRow>>("GET", "api/v1/app/investor/payouts")

    suspend fun statement(): ItemList<StatementLine> =
        http.call<ItemList<StatementLine>>("GET", "api/v1/app/investor/statement")

    suspend fun documents(): ItemList<DocumentRow> =
        http.call<ItemList<DocumentRow>>("GET", "api/v1/app/investor/documents")

    suspend fun downloadDocument(company: Long, id: Long): Response<ResponseBody> =
        http.response<ResponseBody>("GET", "api/v1/app/investor/documents/${http.path(company)}/${http.path(id)}/download")

    suspend fun investorNotifications(): ItemList<NotificationRow> =
        http.call<ItemList<NotificationRow>>("GET", "api/v1/app/investor/notifications")

    // Investor Portal phase 2: I12 My businesses, I7 Requests
    suspend fun myBusinesses(): ItemList<BusinessRow> =
        http.call<ItemList<BusinessRow>>("GET", "api/v1/app/investor/businesses")

    suspend fun myRequests(): ItemList<MyRequestRow> =
        http.call<ItemList<MyRequestRow>>("GET", "api/v1/app/investor/requests")

    suspend fun requestOptions(): RequestOptions =
        http.call<RequestOptions>("GET", "api/v1/app/investor/requests/options")

    suspend fun sendRequest(body: NewInvestorRequest): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/investor/requests", body = http.json(body))

    suspend fun cancelRequest(company: Long, id: Long): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/investor/requests/${http.path(company)}/${http.path(id)}/cancel")

    // I9 Support, I10 Profile / payment accounts / nominees
    suspend fun mySupport(): InvestorSupportList =
        http.call<InvestorSupportList>("GET", "api/v1/app/investor/support")

    suspend fun mySupportThread(company: Long, id: Long): ThreadDetail =
        http.call<ThreadDetail>("GET", "api/v1/app/investor/support/${http.path(company)}/${http.path(id)}")

    suspend fun askSupport(body: NewSupportQuestion): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/investor/support", body = http.json(body))

    suspend fun replyMySupport(company: Long, id: Long, body: ReplyRequest): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/investor/support/${http.path(company)}/${http.path(id)}/reply", body = http.json(body))

    suspend fun myAccount(): InvestorAccountDetails =
        http.call<InvestorAccountDetails>("GET", "api/v1/app/investor/account")

    suspend fun addPaymentAccount(body: NewPaymentAccount): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/investor/account/payment-accounts", body = http.json(body))

    // I11 KYC and I6 Agreements
    suspend fun myKyc(): KycList =
        http.call<KycList>("GET", "api/v1/app/investor/kyc")

    suspend fun sendKyc(fields: Map<String, RequestBody>, pictures: List<MultipartBody.Part>): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/investor/kyc", body = http.multipart(fields = fields, parts = pictures))

    suspend fun myAgreements(): AgreementList =
        http.call<AgreementList>("GET", "api/v1/app/investor/agreements")

    suspend fun acceptAgreement(company: Long, id: Long): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/investor/agreements/${http.path(company)}/${http.path(id)}/accept")

    // I8 Feed
    suspend fun investorFeed(): InvestorFeedList =
        http.call<InvestorFeedList>("GET", "api/v1/app/investor/feed")

    suspend fun toggleFeedLike(company: Long, post: Long): FeedLikeResponse =
        http.call<FeedLikeResponse>("POST", "api/v1/app/investor/feed/${http.path(company)}/${http.path(post)}/like")

    suspend fun addFeedComment(company: Long, post: Long, body: FeedCommentRequest): FeedCommentResponse =
        http.call<FeedCommentResponse>("POST", "api/v1/app/investor/feed/${http.path(company)}/${http.path(post)}/comments", body = http.json(body))

    suspend fun deleteFeedComment(company: Long, comment: Long): OkMessage =
        http.call<OkMessage>("POST", "api/v1/app/investor/feed/${http.path(company)}/comments/${http.path(comment)}/delete")

    suspend fun feedImage(url: String): Response<ResponseBody> =
        http.response<ResponseBody>("GET", url)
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
    /** Orders still in Draft, not confirmed yet (Warehouse → Selling, 2026-12-24). */
    val waiting: Int = 0,
    val confirmed: Int = 0,
    val processing: Int = 0,
    val shipping: Int = 0,
    val completed: Int = 0,
    val cancelled: Int = 0,
    /** Returned and refunded. */
    val returned: Int = 0,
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
    /** What Warehouse → Selling narrowed the list to; null for the full list. */
    val narrowed: OrderNarrowed? = null,
)

@Serializable
data class OrderNarrowed(
    val source: String? = null,
    @SerialName("source_label") val sourceLabel: String? = null,
    val site: String? = null,
    val from: String? = null,
    val to: String? = null,
    val counted: Boolean = false,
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
    /** Each unit's scanned QR code (lithium batteries, owner 2026-12-27). */
    @SerialName("serial_numbers") val serialNumbers: List<String>? = null,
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

// ---- Quick sale & quotation (Staff home "+", owner 2026-12-27; OfficeQuotationsController) ----

@Serializable
data class QuoteBrand(
    val name: String = "",
    @SerialName("logo_url") val logoUrl: String? = null,
    val phone: String? = null,
    val email: String? = null,
    val website: String? = null,
    val address: String? = null,
    val color: String? = null,
)

@Serializable
data class QuoteProductOption(
    val id: Long,
    val name: String,
    val sku: String? = null,
    val category: String? = null,
    val price: String = "0.00",
    val stock: Int = 0,
    /** A lithium battery: every unit gets a QR scan button. */
    @SerialName("needs_serial") val needsSerial: Boolean = false,
    val variants: List<ProductVariantOption> = emptyList(),
)

@Serializable
data class QuoteCreateOptions(
    @SerialName("company_id") val companyId: Long = 0,
    @SerialName("company_name") val companyName: String = "",
    val currency: String = "BDT",
    val brand: QuoteBrand = QuoteBrand(),
    val companies: List<OrderCompanyOption> = emptyList(),
    val products: List<QuoteProductOption> = emptyList(),
    val customers: List<OrderCustomerOption> = emptyList(),
    @SerialName("can_quote") val canQuote: Boolean = false,
    @SerialName("can_sell") val canSell: Boolean = false,
    @SerialName("default_valid_until") val defaultValidUntil: String? = null,
    @SerialName("delivery_methods") val deliveryMethods: List<Choice> = emptyList(),
    @SerialName("payment_methods") val paymentMethods: List<Choice> = emptyList(),
)

@Serializable
data class QuoteLine(
    val id: Long,
    @SerialName("product_id") val productId: Long = 0,
    val name: String = "",
    val variant: String? = null,
    val quantity: Int = 0,
    @SerialName("unit_price") val unitPrice: String = "0.00",
    val subtotal: String = "0.00",
    @SerialName("serial_numbers") val serialNumbers: List<String> = emptyList(),
)

@Serializable
data class QuoteDetail(
    val id: Long,
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val currency: String = "BDT",
    val number: String = "",
    val status: String = "draft",
    @SerialName("status_label") val statusLabel: String = "",
    @SerialName("customer_name") val customerName: String = "",
    @SerialName("customer_phone") val customerPhone: String? = null,
    @SerialName("customer_address") val customerAddress: String? = null,
    val subtotal: String = "0.00",
    val discount: String = "0.00",
    val total: String = "0.00",
    val note: String? = null,
    @SerialName("created_on") val createdOn: String = "",
    @SerialName("valid_until") val validUntil: String = "",
    @SerialName("created_by") val createdBy: String? = null,
    @SerialName("converted_order_id") val convertedOrderId: Long? = null,
    @SerialName("converted_order_number") val convertedOrderNumber: String? = null,
    @SerialName("share_url") val shareUrl: String? = null,
    @SerialName("pdf_name") val pdfName: String? = null,
    val brand: QuoteBrand = QuoteBrand(),
    @SerialName("can_convert") val canConvert: Boolean = false,
    @SerialName("order_id") val orderId: Long? = null,
    val items: List<QuoteLine> = emptyList(),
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
    /** damage / adjustment (+ or − [quantity]) / count (ERP audit A7: [counted] is what was on the shelf). */
    val type: String,
    val quantity: Int? = null,
    val counted: Int? = null,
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
data class PurchaseFlowStep(
    val key: String,
    val label: String,
    val done: Boolean = false,
    val date: String? = null,
    val note: String? = null,
    @SerialName("can_edit") val canEdit: Boolean = false,
)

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
    @SerialName("needs_bank_copy") val needsBankCopy: Boolean = false,
    @SerialName("allowed_transitions") val allowedTransitions: List<Choice> = emptyList(),
    val flow: List<PurchaseFlowStep> = emptyList(),
    val items: List<PurchaseItemRow> = emptyList(),
    val shipments: List<PurchaseShipmentRow> = emptyList(),
)

@Serializable
data class AdvancePurchaseRequest(
    val status: String,
    val note: String? = null,
    val date: String? = null,
    /** Move past factory pickup although no LC or TT copy is saved (owner 2026-12-26). */
    @SerialName("without_bank_copy") val withoutBankCopy: Boolean? = null,
)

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
    /** The buying price; null for someone without "Inventory: See product cost price" (the line is hidden). */
    @SerialName("cost_price") val costPrice: String? = null,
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
    /** The new-product form asks for the buying price only when true (an older server leaves it out: asked). */
    @SerialName("can_see_cost_price") val canSeeCostPrice: Boolean = true,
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
    /** The buying price; null for someone without "Inventory: See product cost price" (the line and the edit field are hidden). */
    @SerialName("cost_price") val costPrice: String? = null,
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

/** GET office/inventory/{company}/products/{product}/card: one product's stock card (the ERP's item ledger). */
@Serializable
data class StockCard(
    @SerialName("company_id") val companyId: Long = 0,
    val currency: String = "BDT",
    val product: StockCardProduct = StockCardProduct(),
    /** A stock-pool product shares one total with other companies: no warehouse split. */
    val pooled: Boolean = false,
    /** False for a pooled product or one with variants: the rows carry no "left" figure. */
    @SerialName("has_balance") val hasBalance: Boolean = false,
    @SerialName("warehouse_id") val warehouseId: Long? = null,
    val warehouses: List<StockCardWarehouse> = emptyList(),
    val movements: List<StockCardMove> = emptyList(),
    /** Older movements not sent (they stay on the web's Stock Movements). */
    val more: Int = 0,
)

@Serializable
data class StockCardProduct(
    val id: Long = 0,
    val name: String = "",
    val sku: String? = null,
    val unit: String = "pcs",
    val stock: Int = 0,
    @SerialName("reorder_level") val reorderLevel: Int = 0,
    @SerialName("is_low_stock") val isLowStock: Boolean = false,
)

@Serializable
data class StockCardWarehouse(val id: Long, val name: String = "", val stock: Int = 0)

@Serializable
data class StockCardMove(
    val id: Long,
    /** The day in the app's time zone, "2026-12-30". */
    val date: String = "",
    val time: String = "",
    val type: String = "",
    @SerialName("type_label") val typeLabel: String = "",
    /** Signed: + came in, − went out. */
    val quantity: Int = 0,
    @SerialName("balance_after") val balanceAfter: Int? = null,
    val warehouse: String? = null,
    val variant: String? = null,
    val reason: String? = null,
    val note: String? = null,
    @SerialName("damage_source") val damageSource: String? = null,
    val reference: String? = null,
    val by: String? = null,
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
     * The HTTP work (headers, timeouts, errors) is in net/ApiHttp.kt, the same on Android and the web.
     */
    fun create(baseUrl: String, device: DeviceIdentity? = null, token: () -> String?): ImsApi =
        ImsApi(ApiHttp(if (baseUrl.endsWith("/")) baseUrl else "$baseUrl/", json, device, token))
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

// ================================================================ CEO Accounts Center (owner 2026-12-26, ACCOUNTS-PLAN.md)

/** GET office/accounts: one company's money for the days picked. Amounts are "1234.50". */
@Serializable
data class AccountsCenter(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val currency: String = "BDT",
    val period: String = "today",
    val from: String = "",
    val to: String = "",
    val money: AccountsMoney = AccountsMoney(),
    val position: AccountsPosition = AccountsPosition(),
    val profit: String = "0.00",
    val kinds: List<AccountsKind> = emptyList(),
    val costs: List<AccountsCost> = emptyList(),
    val accounts: List<MoneyAccountRow> = emptyList(),
    val attention: AccountsAttention = AccountsAttention(),
    val can: AccountsCan = AccountsCan(),
    val companies: List<AccountsCompany> = emptyList(),
)

@Serializable
data class AccountsMoney(
    val total: String = "0.00",
    val cash: String = "0.00",
    val bank: String = "0.00",
    @SerialName("in") val moneyIn: String = "0.00",
    @SerialName("out") val moneyOut: String = "0.00",
)

/** What the business has and owes today (the Cash Book's balance sheet). */
@Serializable
data class AccountsPosition(
    val receivable: String = "0.00",
    val payable: String = "0.00",
    val stock: String = "0.00",
    val net: String = "0.00",
)

/** Money in and out by the Cash Book's kinds (sale, old due, supplier, cost, other). */
@Serializable
data class AccountsKind(val key: String, val label: String, @SerialName("in") val moneyIn: String = "0.00", @SerialName("out") val moneyOut: String = "0.00")

@Serializable
data class AccountsCost(val label: String, val amount: String = "0.00", @SerialName("share_percent") val sharePercent: Double = 0.0)

/** One bank / cash / mobile-banking account; type "cash" / "bank" / "mobile_banking". */
@Serializable
data class MoneyAccountRow(
    val id: Long,
    val name: String,
    val type: String = "cash",
    @SerialName("type_label") val typeLabel: String = "",
    val balance: String = "0.00",
)

@Serializable
data class AccountsAttention(
    @SerialName("below_zero") val belowZero: List<MoneyAccountRow> = emptyList(),
    val vouchers: AccountsVouchers = AccountsVouchers(),
    val suppliers: AccountsCount = AccountsCount(),
    val customers: AccountsCount = AccountsCount(),
)

@Serializable
data class AccountsVouchers(val count: Int = 0, val amount: String = "0.00", @SerialName("oldest_days") val oldestDays: Int? = null)

@Serializable
data class AccountsCount(val count: Int = 0, val amount: String = "0.00")

@Serializable
data class AccountsCan(
    val move: Boolean = false,
    @SerialName("pay_supplier") val paySupplier: Boolean = false,
    val cost: Boolean = false,
    val export: Boolean = false,
    /** May see cost figures: profit, stock value, net worth and the Profit report (User::canSeeCostPrice()). */
    @SerialName("cost_price") val costPrice: Boolean = false,
    /** "Money came in": the web's credit voucher (User::canCreateVoucher()); it waits for Verify and Approve. */
    @SerialName("money_in") val moneyIn: Boolean = false,
)

@Serializable
data class AccountsCompany(val id: Long, val name: String = "", val currency: String = "BDT", @SerialName("logo_url") val logoUrl: String? = null)

/** GET office/accounts/{company}/accounts/{account}: one account for the days picked, lines newest first. */
@Serializable
data class AccountPage(
    @SerialName("company_id") val companyId: Long,
    val currency: String = "BDT",
    val period: String = "today",
    val from: String = "",
    val to: String = "",
    val account: MoneyAccountRow,
    val opening: String = "0.00",
    val closing: String = "0.00",
    @SerialName("in") val moneyIn: String = "0.00",
    @SerialName("out") val moneyOut: String = "0.00",
    val lines: List<CashLine> = emptyList(),
    val more: Int = 0,
)

/** One line of the cash book: kind "sale" / "old_due" / "supplier" / "cost" / "move" / "other"; direction "in" / "out". */
@Serializable
data class CashLine(
    val kind: String = "other",
    val label: String = "",
    val detail: String? = null,
    val account: String = "",
    val direction: String = "in",
    val amount: String = "0.00",
    val date: String = "",
)

/** GET office/accounts/{company}/options: the lists behind the forms' dropdowns. */
@Serializable
data class AccountsOptions(
    @SerialName("company_id") val companyId: Long,
    val currency: String = "BDT",
    val today: String = "",
    val accounts: List<MoneyAccountRow> = emptyList(),
    val suppliers: List<TradeSupplierPick> = emptyList(),
    @SerialName("cost_categories") val costCategories: List<TradeCostKind> = emptyList(),
    /** "How did you find out?" for "Money came in" (the web credit voucher's "Confirmed Via"). */
    @SerialName("confirmation_sources") val confirmationSources: List<MoneyInSource> = emptyList(),
    val can: AccountsCan = AccountsCan(),
    /** "Record a cost" may be read from a receipt photo (ERP audit A4): Smart Scan allowed and set up. */
    @SerialName("can_scan") val canScan: Boolean = false,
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
    // Selling door (owner 2026-12-24): the orders, or the sales figures of the reports.
    @SerialName("can_selling") val canSelling: Boolean = false,
    @SerialName("can_orders") val canOrders: Boolean = false,
    /** The chosen company's sold today / orders today / waiting; null without a chosen company. */
    val selling: WarehouseSellingDoor? = null,
    val companies: List<WarehouseCompanySummary> = emptyList(),
    @SerialName("active_imports") val activeImports: List<WarehouseImportRow> = emptyList(),
)

@Serializable
data class WarehouseSellingDoor(
    val currency: String = "BDT",
    @SerialName("sales_today") val salesToday: String = "0.00",
    @SerialName("orders_today") val ordersToday: Int = 0,
    val waiting: Int = 0,
)

/** Warehouse → Selling (W7, docs/mobile-app/SELLING-PLAN.md): one company's sales; every figure is the server's. */
@Serializable
data class SellingCenter(
    @SerialName("company_id") val companyId: Long = 0,
    @SerialName("company_name") val companyName: String = "",
    val currency: String = "BDT",
    val period: String = "today",
    val from: String = "",
    val to: String = "",
    val totals: SellingTotals = SellingTotals(),
    val sources: List<SellingSource> = emptyList(),
    val trend: SellingTrend = SellingTrend(),
    val products: List<SellingProduct> = emptyList(),
    /** Orders in hand now; null for someone who may not open the orders. */
    val stages: SellingStages? = null,
    val can: SellingCan = SellingCan(),
    // Second part (owner 2026-12-24, SELLING-PLAN.md §7)
    val previous: SellingPrevious = SellingPrevious(),
    val cancelled: SellingLost = SellingLost(),
    val returned: SellingLost = SellingLost(),
    @SerialName("customer_due") val customerDue: SellingDueTotal = SellingDueTotal(),
    val customers: List<SellingCustomer> = emptyList(),
    /** Each reseller's selling; null for someone who may not see the reseller report. */
    val resellers: List<SellingReseller>? = null,
    /** Sold at a loss, and selling while stock is low (plan §8). */
    val attention: SellingAttention = SellingAttention(),
)

@Serializable
data class SellingAttention(
    val loss: List<SellingAttentionRow> = emptyList(),
    @SerialName("low_stock") val lowStock: List<SellingAttentionRow> = emptyList(),
)

@Serializable
data class SellingAttentionRow(
    @SerialName("product_id") val productId: Long,
    val name: String = "",
    val sku: String? = null,
    @SerialName("image_url") val imageUrl: String? = null,
    val quantity: Int = 0,
    val revenue: String = "0.00",
    val profit: String = "0.00",
    val stock: Int = 0,
    @SerialName("reorder_level") val reorderLevel: Int = 0,
)

/** The same number of days just before, and how much this range is up or down on them. */
@Serializable
data class SellingPrevious(
    val from: String = "",
    val to: String = "",
    val sales: String = "0.00",
    /** null when nothing was sold before. */
    @SerialName("change_percent") val changePercent: Double? = null,
)

@Serializable
data class SellingLost(val orders: Int = 0, val amount: String = "0.00")

@Serializable
data class SellingDueTotal(val total: String = "0.00", val count: Int = 0)

@Serializable
data class SellingCustomer(
    @SerialName("customer_id") val customerId: Long,
    val name: String = "",
    val phone: String? = null,
    val orders: Int = 0,
    val sales: String = "0.00",
    val due: String = "0.00",
)

@Serializable
data class SellingReseller(
    val id: Long,
    val name: String = "",
    val orders: Int = 0,
    val cancelled: Int = 0,
    val returned: Int = 0,
    val sales: String = "0.00",
    /** The reseller's own profit (commission), not the company's. */
    val profit: String = "0.00",
    val payable: String = "0.00",
)

/** Warehouse → Selling → all products: sold in the days picked, or found by name. */
@Serializable
data class SellingProductList(
    @SerialName("company_id") val companyId: Long = 0,
    val currency: String = "BDT",
    val period: String = "today",
    val from: String = "",
    val to: String = "",
    /** "quantity", "revenue" or "profit". */
    val sort: String = "quantity",
    val items: List<SellingProduct> = emptyList(),
    val can: SellingCan = SellingCan(),
)

/** Warehouse → Selling → one product. */
@Serializable
data class SellingProductDetail(
    @SerialName("company_id") val companyId: Long = 0,
    val currency: String = "BDT",
    val period: String = "today",
    val from: String = "",
    val to: String = "",
    val product: SellingProductInfo,
    val totals: SellingProductTotals = SellingProductTotals(),
    val previous: SellingProductPrevious = SellingProductPrevious(),
    val sources: List<SellingProductSource> = emptyList(),
    val trend: SellingTrend = SellingTrend(),
    val recent: List<SellingRecentOrder> = emptyList(),
    val can: SellingCan = SellingCan(),
)

@Serializable
data class SellingProductInfo(
    @SerialName("product_id") val productId: Long,
    val name: String = "",
    val sku: String? = null,
    @SerialName("image_url") val imageUrl: String? = null,
    val stock: Int = 0,
    @SerialName("reorder_level") val reorderLevel: Int = 0,
    /** At or below its low-stock level (the ERP's Low Stock report rule). */
    @SerialName("low_stock") val lowStock: Boolean = false,
    /** When it last sold at all (any day), Y-m-d. */
    @SerialName("last_sold") val lastSold: String? = null,
)

/** One product in the same number of days just before. */
@Serializable
data class SellingProductPrevious(
    val from: String = "",
    val to: String = "",
    val quantity: Int = 0,
    val revenue: String = "0.00",
    /** null when it did not sell before. */
    @SerialName("change_percent") val changePercent: Double? = null,
)

@Serializable
data class SellingProductTotals(
    val quantity: Int = 0,
    val orders: Int = 0,
    val revenue: String = "0.00",
    /** Null for someone who may not see cost prices. */
    val cost: String? = null,
    val profit: String? = null,
    @SerialName("average_price") val averagePrice: String = "0.00",
    @SerialName("lowest_price") val lowestPrice: String? = null,
    @SerialName("highest_price") val highestPrice: String? = null,
)

@Serializable
data class SellingProductSource(
    val key: String,
    val source: String,
    @SerialName("storefront_setting_id") val storefrontSettingId: Long? = null,
    val label: String = "",
    val site: String? = null,
    val quantity: Int = 0,
    val revenue: String = "0.00",
    @SerialName("share_percent") val sharePercent: Double = 0.0,
)

@Serializable
data class SellingRecentOrder(
    @SerialName("company_id") val companyId: Long,
    @SerialName("order_id") val orderId: Long,
    @SerialName("order_number") val orderNumber: String = "",
    @SerialName("order_date") val orderDate: String? = null,
    @SerialName("customer_name") val customerName: String = "",
    val quantity: Int = 0,
    @SerialName("unit_price") val unitPrice: String = "0.00",
    val total: String = "0.00",
)

/** Warehouse → Selling → what customers owe now (the ERP's Customer dues report). */
@Serializable
data class SellingDues(
    @SerialName("company_id") val companyId: Long = 0,
    val currency: String = "BDT",
    val total: String = "0.00",
    val count: Int = 0,
    val items: List<SellingDueRow> = emptyList(),
    val can: SellingCan = SellingCan(),
)

@Serializable
data class SellingDueRow(
    @SerialName("company_id") val companyId: Long,
    @SerialName("customer_id") val customerId: Long,
    val name: String = "",
    val phone: String? = null,
    val due: String = "0.00",
)

@Serializable
data class SellingTotals(
    val sales: String = "0.00",
    val orders: Int = 0,
    val paid: String = "0.00",
    val due: String = "0.00",
    val average: String = "0.00",
    /** As the ERP's Profit report adds it up; null for someone who may not see cost prices. */
    val profit: String? = null,
    @SerialName("margin_percent") val marginPercent: Double? = null,
    /** Money customers paid in these days. */
    val collected: String = "0.00",
)

@Serializable
data class SellingSource(
    val key: String,
    val source: String,
    @SerialName("storefront_setting_id") val storefrontSettingId: Long? = null,
    val label: String = "",
    val site: String? = null,
    val orders: Int = 0,
    val sales: String = "0.00",
    @SerialName("share_percent") val sharePercent: Double = 0.0,
)

@Serializable
data class SellingTrend(
    /** "day" or "month". */
    val unit: String = "day",
    val points: List<SellingPoint> = emptyList(),
)

@Serializable
data class SellingPoint(
    /** Y-m-d for a day, Y-m for a month. */
    val date: String,
    val sales: String = "0.00",
    val orders: Int = 0,
    /** Pieces, on one product's chart. */
    val quantity: Int = 0,
)

@Serializable
data class SellingProduct(
    @SerialName("product_id") val productId: Long? = null,
    val name: String = "",
    val sku: String? = null,
    @SerialName("image_url") val imageUrl: String? = null,
    val quantity: Int = 0,
    val orders: Int = 0,
    val revenue: String = "0.00",
    /** Null for someone who may not see cost prices. */
    val profit: String? = null,
    /** false: found by name but not sold in these days. */
    val sold: Boolean = true,
)

@Serializable
data class SellingStages(
    val waiting: Int = 0,
    val confirmed: Int = 0,
    val processing: Int = 0,
    val shipping: Int = 0,
)

@Serializable
data class SellingCan(
    val orders: Boolean = false,
    val customers: Boolean = false,
    @SerialName("create_order") val createOrder: Boolean = false,
    /** May download the ERP's report files (reports.export). */
    val export: Boolean = false,
    val resellers: Boolean = false,
    /** May see cost figures: profit, margin, "sold at a loss" and the Profit report (User::canSeeCostPrice()). */
    @SerialName("cost_price") val costPrice: Boolean = false,
)

/**
 * The orders list narrowed by Warehouse → Selling: one company, one source (a website order by
 * its site, 0 = no site), the days ("today" / "week" / "month" / "range:from:to"), and only the
 * orders the sales count.
 */
data class OrderFilter(
    val companyId: Long? = null,
    val source: String? = null,
    val site: Long? = null,
    val period: String? = null,
    val counted: Boolean = false,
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
    /** The day of a finished step, and whether it may be corrected (owner 2026-12-26). */
    val date: String? = null,
    @SerialName("can_edit") val canEdit: Boolean = false,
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
