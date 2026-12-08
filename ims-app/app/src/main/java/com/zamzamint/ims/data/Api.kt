package com.zamzamint.ims.data

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
import kotlinx.serialization.json.Json
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.OkHttpClient
import okhttp3.ResponseBody
import retrofit2.Response
import retrofit2.Retrofit
import retrofit2.converter.kotlinx.serialization.asConverterFactory
import retrofit2.http.Body
import retrofit2.http.GET
import retrofit2.http.POST
import retrofit2.http.Path
import retrofit2.http.Query
import retrofit2.http.Streaming
import java.util.concurrent.TimeUnit

/*
 * The app's contract with the ERP: routes/api.php, prefix api/v1/app
 * (docs/mobile-app/TRD.md §2). Every figure comes from the ERP's own services,
 * never computed here. Money travels as decimal strings so no rounding happens in the app.
 */

@Serializable
enum class AppRole {
    @SerialName("office") Office,     // CEO and office staff: same side (owner, 2026-12-06)
    @SerialName("investor") Investor,
}

@Serializable
data class CompanyRef(val id: Long, val name: String)

@Serializable
data class AppUser(val id: Long, val name: String, val role: AppRole, val companies: List<CompanyRef> = emptyList())

@Serializable
data class LoginRequest(
    val login: String,
    val password: String,
    val code: String? = null,
    @SerialName("device_name") val deviceName: String,
)

@Serializable
data class AuthResponse(val token: String, val user: AppUser, val message: String? = null)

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
data class ProfileInfo(val name: String, val role: AppRole, val phone: String? = null, val email: String? = null)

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

@Serializable
data class ApiErrorBody(val error: String? = null, val message: String? = null, @SerialName("retry_after") val retryAfter: Int? = null)

@Serializable
data class TodoItem(val key: String, val label: String, val count: Int, val tone: String = "info")

@Serializable
data class CeoHome(
    val currency: String = "BDT",
    @SerialName("investment_pool") val investmentPool: String,
    @SerialName("office_pending") val officePending: Int,
    val todo: List<TodoItem> = emptyList(),
    // null until phase 3 (Warehouse / Website): the tile shows "soon".
    @SerialName("warehouse_in_stock") val warehouseInStock: Boolean? = null,
    @SerialName("warehouse_in_transit") val warehouseInTransit: Boolean? = null,
    @SerialName("website_online") val websiteOnline: Boolean? = null,
    val companies: Int = 1,
)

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
data class InvestmentCenter(val totals: List<CurrencyTotals>, val companies: List<CompanyFigures>)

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
)

@Serializable
data class ItemList<T>(val items: List<T> = emptyList())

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
)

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
    val investors: List<ProjectInvestor> = emptyList(),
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

@Serializable
data class NotificationRow(val id: String, val title: String = "", val body: String = "", val read: Boolean = false, @SerialName("created_at") val createdAt: String? = null)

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
    @SerialName("profit_share_amount") val profitShare: String,
    @SerialName("principal_returned") val principalReturned: String = "0",
    @SerialName("total_payout") val totalPayout: String,
    @SerialName("payment_status") val paymentStatus: String,
    @SerialName("paid_at") val paidAt: String? = null,
)

@Serializable
data class StatementLine(val date: String, val type: String, val label: String, val project: String? = null, val company: String = "", val currency: String = "BDT", val amount: String)

@Serializable
data class DocumentRow(@SerialName("company_id") val companyId: Long, val id: Long, val company: String = "", val label: String, val about: String = "", @SerialName("created_at") val createdAt: String? = null)

interface ImsApi {
    @POST("api/v1/app/auth/login")
    suspend fun login(@Body body: LoginRequest): AuthResponse

    @POST("api/v1/app/auth/logout")
    suspend fun logout()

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

    @POST("api/v1/app/profile/password")
    suspend fun changePassword(@Body body: ChangePasswordRequest): TokenResponse

    @GET("api/v1/app/office/home")
    suspend fun ceoHome(): CeoHome

    @GET("api/v1/app/office/investment")
    suspend fun investmentCenter(): InvestmentCenter

    @GET("api/v1/app/investor/home")
    suspend fun investorHome(): InvestorHome

    // Office
    @GET("api/v1/app/office/investors")
    suspend fun investors(@Query("q") q: String?): ItemList<InvestorRow>

    @GET("api/v1/app/office/investors/{company}/{id}")
    suspend fun investor(@Path("company") company: Long, @Path("id") id: Long): InvestorDetail

    @GET("api/v1/app/office/projects")
    suspend fun projects(): ItemList<ProjectRow>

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
}

object ApiFactory {
    val json = Json { ignoreUnknownKeys = true; explicitNulls = false; coerceInputValues = true }

    fun create(baseUrl: String, token: () -> String?): ImsApi {
        val client = OkHttpClient.Builder()
            .connectTimeout(15, TimeUnit.SECONDS)
            .readTimeout(30, TimeUnit.SECONDS)
            .addInterceptor { chain ->
                val b = chain.request().newBuilder()
                    .header("Accept", "application/json")
                    .header("Accept-Language", java.util.Locale.getDefault().language)
                token()?.let { b.header("Authorization", "Bearer $it") }
                chain.proceed(b.build())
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
