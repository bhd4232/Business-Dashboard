package com.zamzamint.ims.data

import androidx.compose.runtime.getValue
import androidx.compose.runtime.setValue
import android.content.Context
import android.os.Build
import androidx.datastore.preferences.core.edit
import androidx.datastore.preferences.core.stringPreferencesKey
import androidx.datastore.preferences.preferencesDataStore
import com.zamzamint.ims.BuildConfig
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.suspendCancellableCoroutine
import kotlin.coroutines.resume
import kotlinx.coroutines.flow.first
import kotlinx.coroutines.withContext
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.MultipartBody
import okhttp3.RequestBody
import okhttp3.RequestBody.Companion.toRequestBody
import retrofit2.HttpException
import java.io.File
import java.io.IOException

private val Context.sessionStore by preferencesDataStore(name = "session")

/** Which workspace an office user is currently viewing (switchable in More Settings). */
enum class OfficeMode { Owner, Staff }

/** Sample preview roles for debug builds only. */
enum class SampleSide { Ceo, Staff, Investor }

/** Who is signed in. `sample` is true only for the debug-build sample preview. */
data class Session(val token: String, val user: AppUser, val sample: Boolean = false)

sealed interface AppError {
    data object NoServer : AppError
    data object Network : AppError
    data object BadCredentials : AppError
    data object TwoFactorRequired : AppError
    data object TwoFactorInvalid : AppError
    data object TwoFactorSetup : AppError
    data object NoOfficeAccess : AppError
    data class TooMany(val seconds: Int) : AppError
    data object SignedOut : AppError
    data object NoPermission : AppError
    /** The one-time code was wrong, used, or expired. */
    data object CodeInvalid : AppError

    /** C6: the invite link is wrong, used, expired or switched off. */
    data object InviteInvalid : AppError
    /** The ERP said no, with its own reason (e.g. "The investor's KYC is not verified yet"). */
    data class Refused(val message: String) : AppError
    data class Server(val code: Int) : AppError
}

class AppException(val error: AppError) : Exception(error.toString())

class Repository(private val context: Context) {
    // The token is stored encrypted with a key kept in the Android Keystore (TokenCipher, TRD.md §3).
    private val keyTokenEncrypted = stringPreferencesKey("token_enc")
    /** Plain token written by builds before 2026-12-07; moved to [keyTokenEncrypted] on the next start. */
    private val keyTokenLegacy = stringPreferencesKey("token")
    private val keyUser = stringPreferencesKey("user")

    @Volatile private var token: String? = null

    private val api: ImsApi? = BuildConfig.API_BASE_URL.takeIf { it.isNotBlank() }
        ?.let { ApiFactory.create(it) { token } }

    private val deviceName = "${Build.MANUFACTURER} ${Build.MODEL}".trim()

    suspend fun restore(): Session? {
        val prefs = context.sessionStore.data.first()
        val u = prefs[keyUser]?.let { runCatching { ApiFactory.json.decodeFromString<AppUser>(it) }.getOrNull() }
        val legacy = prefs[keyTokenLegacy]
        val t = prefs[keyTokenEncrypted]?.let { withContext(Dispatchers.IO) { TokenCipher.decrypt(it) } } ?: legacy
        if (t == null || u == null) {
            // Nothing saved, or the Keystore key is gone: start from the sign-in screen.
            if (prefs.asMap().isNotEmpty()) context.sessionStore.edit { it.clear() }
            return null
        }
        if (legacy != null) storeToken(t)
        token = t
        return Session(t, u)
    }

    private suspend fun storeToken(plain: String) {
        val sealed = withContext(Dispatchers.IO) { TokenCipher.encrypt(plain) }
        context.sessionStore.edit {
            it[keyTokenEncrypted] = sealed
            it.remove(keyTokenLegacy)
        }
    }

    // ---- Profile (C10) ----
    suspend fun profile(session: Session): ProfileInfo =
        if (session.sample) SampleData.profile(session.user) else call { it.profile() }.profile

    /** C10: the person's own picture, or null when there is none. */
    suspend fun profilePhoto(session: Session): android.graphics.Bitmap? {
        if (session.sample) return null
        val bytes = withContext(Dispatchers.IO) { call { it.profilePhoto() }.use { it.bytes() } }
        return withContext(Dispatchers.IO) { android.graphics.BitmapFactory.decodeByteArray(bytes, 0, bytes.size) }
    }

    suspend fun setProfilePhoto(session: Session, photo: Photo) {
        if (session.sample) throw AppException(AppError.NoServer)
        val part = MultipartBody.Part.createFormData("photo", "me.jpg", photo.bytes.toRequestBody(photo.type.toMediaType()))
        call { it.setProfilePhoto(part) }
    }

    suspend fun removeProfilePhoto(session: Session) {
        if (session.sample) throw AppException(AppError.NoServer)
        call { it.removeProfilePhoto() }
    }

    /** Sets (or, when blank, clears) the username used to sign in; the current password confirms it. */
    suspend fun setUsername(session: Session, username: String, password: String): String? {
        if (session.sample) throw AppException(AppError.NoServer)
        return call { it.setUsername(SetUsernameRequest(username.trim().ifBlank { null }, password)) }.username
    }

    /** Changes the password; every other phone is signed out and this one keeps going with the new token. */
    suspend fun changePassword(session: Session, current: String, new: String, confirm: String): Session {
        if (session.sample) throw AppException(AppError.NoServer)
        val r = call { it.changePassword(ChangePasswordRequest(current, new, confirm)) }
        token = r.token
        storeToken(r.token)
        return session.copy(token = r.token)
    }

    /** E-mail = office staff, phone = investor, a username = either one; [code] is the staff authenticator code when asked for. */
    suspend fun login(login: String, password: String, code: String?): Session =
        save(call { it.login(LoginRequest(login.trim(), password, code?.trim()?.ifBlank { null }, deviceName)) })

    // ---- Joining with an invite link (investors; ARCHITECTURE.md C6) ----
    suspend fun joinInfo(token: String): JoinInfo = call { it.joinInfo(JoinTokenRequest(token)) }

    suspend fun joinSendCode(token: String) { call { it.joinSendCode(JoinTokenRequest(token)) } }

    suspend fun joinVerify(token: String, code: String): String = call { it.joinVerify(JoinVerifyRequest(token, code.trim())) }.proof

    suspend fun joinComplete(request: JoinCompleteRequest): Session = save(call { it.joinComplete(request.copy(deviceName = deviceName)) })

    // ---- One-time codes (investors; ARCHITECTURE.md C4, C5) ----
    suspend fun codeOptions(): CodeOptions = call { it.codeOptions() }

    suspend fun sendSignInCode(phone: String): CodeSent = call { it.sendSignInCode(SendSignInCodeRequest(phone.trim())) }

    suspend fun signInWithCode(phone: String, code: String): Session =
        save(call { it.signInWithCode(SignInWithCodeRequest(phone.trim(), code.trim(), deviceName)) })

    suspend fun sendResetCode(by: String, contact: String): CodeSent = call { it.sendResetCode(SendResetCodeRequest(by, contact.trim())) }

    suspend fun resetPassword(by: String, contact: String, code: String, password: String, confirm: String): Session =
        save(call { it.resetPassword(ResetPasswordRequest(by, contact.trim(), code.trim(), password, confirm, deviceName)) })

    /** [narrowed] false = every company (the counters of the bar and the to-do list), whatever the picker says. */
    suspend fun ceoHome(session: Session, narrowed: Boolean = false): CeoHome {
        val company = if (narrowed) CompanyFilter.selected else null
        return if (session.sample) SampleData.ceoHome.copy(selectedCompany = company) else call { it.ceoHome(company) }
    }

    suspend fun investmentCenter(session: Session): InvestmentCenter {
        val company = CompanyFilter.selected
        if (!session.sample) return call { it.investmentCenter(company) }
        val all = SampleData.investmentCenter
        return all.copy(companies = all.companies.filter { company == null || it.id == company }, selectedCompany = company)
    }

    suspend fun investorHome(session: Session): InvestorHome =
        if (session.sample) SampleData.investorHome else call { it.investorHome() }

    // ---- ERP Orders & Customers ----
    suspend fun orders(session: Session, status: String?, q: String): OrderList =
        if (session.sample) SampleData.orders(status, q)
        else call { it.orders(status?.takeIf { it.isNotBlank() && it != "all" }, q.trim().ifBlank { null }) }

    suspend fun orderCreateOptions(session: Session, companyId: Long?, q: String): OrderCreateOptions =
        if (session.sample) SampleData.orderCreateOptions(q)
        else call { it.orderCreateOptions(companyId, q.trim().ifBlank { null }) }

    suspend fun createOrder(session: Session, company: Long, body: CreateOrderRequest): OrderDetail {
        if (session.sample) throw AppException(AppError.NoServer)
        return call { it.createOrder(company, body) }
    }

    suspend fun order(session: Session, company: Long, id: Long): OrderDetail =
        if (session.sample) SampleData.orderDetail else call { it.order(company, id) }

    suspend fun downloadOrderPdf(session: Session, company: Long, id: Long, orderNumber: String): File {
        if (session.sample) throw AppException(AppError.NoServer)
        val response = call { it.orderSummaryPdf(company, id) }
        if (!response.isSuccessful) {
            throw AppException(when (response.code()) {
                401 -> AppError.SignedOut
                403 -> AppError.NoPermission
                else -> AppError.Server(response.code())
            })
        }
        val body = response.body() ?: throw AppException(AppError.Server(response.code()))
        val safe = orderNumber.replace(Regex("[^A-Za-z0-9._-]"), "-").ifBlank { "order-$id" }
        return withContext(Dispatchers.IO) {
            val dir = File(context.cacheDir, "documents").apply { mkdirs() }
            val out = File(dir, "order-$safe.pdf")
            body.byteStream().use { input -> out.outputStream().use { input.copyTo(it) } }
            out
        }
    }

    suspend fun transitionOrderStage(session: Session, company: Long, id: Long, stage: String, reason: String?): OrderDetail {
        if (session.sample) throw AppException(AppError.NoServer)
        return call { it.transitionOrderStage(company, id, OrderStageRequest(stage, reason?.trim()?.ifBlank { null })) }
    }

    suspend fun recordOrderPayment(session: Session, company: Long, id: Long, amount: String, method: String, note: String?): OrderDetail {
        if (session.sample) throw AppException(AppError.NoServer)
        return call { it.recordOrderPayment(company, id, OrderPaymentRequest(amount.trim(), method, note?.trim()?.ifBlank { null })) }
    }

    suspend fun bookCourier(session: Session, company: Long, id: Long, providerId: Long, note: String?): OrderDetail {
        if (session.sample) throw AppException(AppError.NoServer)
        return call { it.bookCourier(company, id, BookCourierRequest(providerId, note?.trim()?.ifBlank { null })) }
    }

    suspend fun handoverOrder(session: Session, company: Long, id: Long, reference: String?): OrderDetail {
        if (session.sample) throw AppException(AppError.NoServer)
        return call { it.handoverOrder(company, id, HandoverRequest(reference?.trim()?.ifBlank { null })) }
    }

    suspend fun customers(session: Session, q: String): List<CustomerRow> =
        if (session.sample) SampleData.customers.filter { q.isBlank() || it.name.contains(q, true) || (it.phone?.contains(q, true) == true) }
        else call { it.customers(q.trim().ifBlank { null }) }.items

    suspend fun customer(session: Session, company: Long, id: Long): CustomerDetail =
        if (session.sample) SampleData.customerDetail else call { it.customer(company, id) }

    suspend fun recordCustomerPayment(session: Session, company: Long, id: Long, body: CustomerPaymentRequest): CustomerDetail {
        if (session.sample) throw AppException(AppError.NoServer)
        return call { it.recordCustomerPayment(company, id, body) }
    }

    // ---- ERP Inventory, Purchases & Suppliers ----
    suspend fun inventoryStock(session: Session, warehouseId: Long?, lowOnly: Boolean, q: String): StockList =
        if (session.sample) SampleData.stockList(lowOnly, q)
        else call { it.inventoryStock(warehouseId, if (lowOnly) 1 else null, q.trim().ifBlank { null }) }

    suspend fun adjustStock(session: Session, company: Long, body: AdjustStockRequest): String? =
        sampleGuard(session) { call { it.adjustStock(company, body) }.message }

    suspend fun transferStock(session: Session, company: Long, body: TransferStockRequest): String? =
        sampleGuard(session) { call { it.transferStock(company, body) }.message }

    suspend fun purchases(session: Session, inTransitOnly: Boolean, q: String): List<PurchaseRow> =
        if (session.sample) SampleData.purchases.filter { (!inTransitOnly || it.inTransit) && (q.isBlank() || it.purchaseNumber.contains(q, true) || it.supplierName.contains(q, true)) }
        else call { it.purchases(if (inTransitOnly) 1 else null, q.trim().ifBlank { null }) }.items

    suspend fun purchase(session: Session, company: Long, id: Long): PurchaseDetail =
        if (session.sample) SampleData.purchaseDetail else call { it.purchase(company, id) }

    suspend fun advancePurchase(session: Session, company: Long, id: Long, status: String, note: String?): PurchaseDetail {
        if (session.sample) throw AppException(AppError.NoServer)
        return call { it.advancePurchase(company, id, AdvancePurchaseRequest(status, note?.trim()?.ifBlank { null })) }
    }

    suspend fun suppliers(session: Session, q: String): List<SupplierRow> =
        if (session.sample) SampleData.suppliers.filter { q.isBlank() || it.name.contains(q, true) || (it.phone?.contains(q, true) == true) }
        else call { it.suppliers(q.trim().ifBlank { null }) }.items

    // ---- ERP Products ----
    suspend fun products(session: Session, q: String, status: String?, lowOnly: Boolean): ProductList =
        if (session.sample) SampleData.products(q, status, lowOnly)
        else call { it.products(q.trim().ifBlank { null }, status?.takeIf { it.isNotBlank() && it != "all" }, if (lowOnly) 1 else null) }

    suspend fun productCategories(session: Session): ProductCategoriesResponse =
        if (session.sample) SampleData.productCategories else call { it.productCategories() }

    suspend fun product(session: Session, company: Long, id: Long): ProductDetail =
        if (session.sample) SampleData.productDetail else call { it.product(company, id) }

    suspend fun createProduct(session: Session, company: Long, form: NewProductForm): ProductDetail {
        if (session.sample) throw AppException(AppError.NoServer)
        val text = "text/plain".toMediaType()
        val fields = buildMap<String, RequestBody> {
            put("name", form.name.trim().toRequestBody(text))
            if (form.nameBn.isNotBlank()) put("name_bn", form.nameBn.trim().toRequestBody(text))
            if (form.sku.isNotBlank()) put("sku", form.sku.trim().toRequestBody(text))
            form.categoryId?.let { put("category_id", it.toString().toRequestBody(text)) }
            put("cost_price", form.costPrice.trim().toRequestBody(text))
            put("sale_price", form.salePrice.trim().toRequestBody(text))
            if (form.openingStock.isNotBlank()) put("opening_stock", form.openingStock.trim().toRequestBody(text))
            if (form.reorderLevel.isNotBlank()) put("reorder_level", form.reorderLevel.trim().toRequestBody(text))
            put("status", form.status.toRequestBody(text))
            if (form.description.isNotBlank()) put("description", form.description.trim().toRequestBody(text))
        }
        val imagePart = form.photo?.let { p ->
            MultipartBody.Part.createFormData("image", "product.jpg", p.bytes.toRequestBody(p.type.toMediaType()))
        }
        return call { it.createProduct(company, fields, imagePart) }
    }

    suspend fun updateProduct(session: Session, company: Long, id: Long, body: UpdateProductRequest): ProductDetail {
        if (session.sample) throw AppException(AppError.NoServer)
        return call { it.updateProduct(company, id, body) }
    }

    suspend fun uploadProductImage(session: Session, company: Long, id: Long, photo: Photo): ProductDetail {
        if (session.sample) throw AppException(AppError.NoServer)
        val part = MultipartBody.Part.createFormData("image", "product.jpg", photo.bytes.toRequestBody(photo.type.toMediaType()))
        return call { it.uploadProductImage(company, id, part) }
    }

    // ---- ERP Reports, Courier, Email/SMS & Resellers ----
    suspend fun salesReport(session: Session, period: String): SalesReportResponse =
        if (session.sample) SampleData.salesReport(period) else call { it.salesReport(period) }

    suspend fun website(session: Session): WebsiteResponse =
        if (session.sample) SampleData.website else call { it.website() }

    suspend fun courierBookings(session: Session, status: String?, q: String): List<CourierBookingRow> =
        if (session.sample) SampleData.courierBookings.filter {
            (status.isNullOrBlank() || status == "all" || (status == "active" && it.canSync) || it.status == status) &&
                (q.isBlank() || it.orderNumber.contains(q, true) || it.recipientName.contains(q, true) || (it.trackingId?.contains(q, true) == true))
        } else call { it.courierBookings(status?.takeIf { it.isNotBlank() && it != "all" }, q.trim().ifBlank { null }) }.items

    suspend fun syncCourierBooking(session: Session, company: Long, id: Long): String? =
        sampleGuard(session) { call { it.syncCourierBooking(company, id) }.message }

    suspend fun fraudCheck(session: Session, phone: String): FraudCheckResponse =
        if (session.sample) SampleData.fraudCheck(phone) else call { it.fraudCheck(phone.trim()) }

    suspend fun courierReturns(session: Session): List<CourierReturnRow> =
        if (session.sample) SampleData.courierReturns else call { it.courierReturns() }.items

    suspend fun completeCourierReturn(session: Session, company: Long, id: Long): String? =
        sampleGuard(session) { call { it.completeCourierReturn(company, id) }.message }

    suspend fun emailThreads(session: Session, folder: String, q: String): EmailThreadList =
        if (session.sample) SampleData.emailThreads(q) else call { it.emailThreads(folder, q.trim().ifBlank { null }) }

    suspend fun emailThread(session: Session, company: Long, id: Long): EmailThreadDetail =
        if (session.sample) SampleData.emailThread else call { it.emailThread(company, id) }

    suspend fun replyEmail(session: Session, company: Long, id: Long, body: String): String? =
        sampleGuard(session) { call { it.replyEmail(company, id, EmailReplyRequest(body.trim())) }.message }

    suspend fun composeEmail(session: Session, company: Long, mailboxId: Long, to: String, subject: String, body: String): String? =
        sampleGuard(session) { call { it.composeEmail(company, ComposeEmailRequest(mailboxId, to.trim(), subject.trim(), body.trim())) }.message }

    suspend fun smsSummary(session: Session): SmsSummaryResponse =
        if (session.sample) SampleData.smsSummary else call { it.smsSummary() }

    suspend fun resellers(session: Session, q: String): List<ResellerRow> =
        if (session.sample) SampleData.resellers.filter { q.isBlank() || it.name.contains(q, true) || (it.businessName?.contains(q, true) == true) }
        else call { it.resellers(null, q.trim().ifBlank { null }) }.items

    suspend fun approveReseller(session: Session, company: Long, id: Long): String? =
        sampleGuard(session) { call { it.approveReseller(company, id) }.message }

    suspend fun rejectReseller(session: Session, company: Long, id: Long, note: String): String? =
        sampleGuard(session) { call { it.rejectReseller(company, id, NoteRequest(note.trim().ifBlank { null })) }.message }

    suspend fun resellerPayouts(session: Session): List<ResellerPayoutRow> =
        if (session.sample) SampleData.resellerPayouts else call { it.resellerPayouts() }.items

    suspend fun approveResellerPayout(session: Session, company: Long, id: Long): String? =
        sampleGuard(session) { call { it.approveResellerPayout(company, id) }.message }

    suspend fun rejectResellerPayout(session: Session, company: Long, id: Long, note: String): String? =
        sampleGuard(session) { call { it.rejectResellerPayout(company, id, NoteRequest(note.trim().ifBlank { null })) }.message }

    // ---- Office ----
    suspend fun investors(session: Session, q: String): List<InvestorRow> =
        if (session.sample) SampleData.investors.filter { q.isBlank() || it.name.contains(q, true) } else call { it.investors(q.trim().ifBlank { null }) }.items

    suspend fun investor(session: Session, company: Long, id: Long): InvestorDetail =
        if (session.sample) SampleData.investorDetail(id) else call { it.investor(company, id) }

    suspend fun projects(session: Session): List<ProjectRow> =
        if (session.sample) SampleData.projects else call { it.projects() }.items

    suspend fun project(session: Session, company: Long, id: Long): ProjectDetail =
        if (session.sample) SampleData.projectDetail(id) else call { it.project(company, id) }

    // O22 Investor groups (read only).
    suspend fun groups(session: Session): List<GroupRow> =
        if (session.sample) SampleData.groups else call { it.groups() }.items

    suspend fun group(session: Session, company: Long, id: Long): GroupDetail =
        if (session.sample) SampleData.groupDetail(id) else call { it.group(company, id) }

    suspend fun money(session: Session): List<MoneyRow> =
        if (session.sample) SampleData.money else call { it.money() }.items

    suspend fun confirmMoney(session: Session, row: MoneyRow) {
        if (!session.sample) call { it.confirmMoney(row.companyId, row.kind, row.id) }
    }

    suspend fun removeMoney(session: Session, row: MoneyRow, reason: String) {
        if (!session.sample) call { it.removeMoney(row.companyId, row.kind, row.id, RemoveRequest(reason.trim())) }
    }

    // ---- Office phase 2: O9 KYC, O14 requests, O15 new applications ----
    // In sample mode an action only shows "not available" (nothing is sent anywhere).
    suspend fun kycList(session: Session): List<KycRow> =
        if (session.sample) SampleData.kycList else call { it.kycList() }.items

    suspend fun kyc(session: Session, company: Long, id: Long): KycDetail =
        if (session.sample) SampleData.kycDetail else call { it.kyc(company, id) }

    /** The picture's bytes, kept in memory only (never written to storage). */
    suspend fun kycPicture(session: Session, company: Long, document: Long): ByteArray {
        if (session.sample) throw AppException(AppError.NoServer)
        val response = call { it.kycPicture(company, document) }
        if (!response.isSuccessful) throw AppException(if (response.code() == 401) AppError.SignedOut else AppError.Server(response.code()))
        val body = response.body() ?: throw AppException(AppError.Server(response.code()))
        return withContext(Dispatchers.IO) { body.use { it.bytes() } }
    }

    suspend fun approveKyc(session: Session, company: Long, id: Long): String? =
        sampleGuard(session) { call { it.approveKyc(company, id) }.message }

    suspend fun rejectKyc(session: Session, company: Long, id: Long, reason: String): String? =
        sampleGuard(session) { call { it.rejectKyc(company, id, ReasonRequest(reason.trim())) }.message }

    suspend fun requests(session: Session): List<RequestRow> =
        if (session.sample) SampleData.requests else call { it.requests() }.items

    suspend fun approveRequest(session: Session, row: RequestRow, note: String): String? =
        sampleGuard(session) { call { it.approveRequest(row.companyId, row.id, NoteRequest(note.trim().ifBlank { null })) }.message }

    suspend fun rejectRequest(session: Session, row: RequestRow, note: String): String? =
        sampleGuard(session) { call { it.rejectRequest(row.companyId, row.id, NoteRequest(note.trim())) }.message }

    suspend fun drafts(session: Session): List<DraftRow> =
        if (session.sample) SampleData.drafts else call { it.drafts() }.items

    suspend fun confirmDraft(session: Session, row: DraftRow): String? =
        sampleGuard(session) { call { it.confirmDraft(row.companyId, row.id) }.message }

    suspend fun rejectDraft(session: Session, row: DraftRow, reason: String): String? =
        sampleGuard(session) { call { it.rejectDraft(row.companyId, row.id, ReasonRequest(reason.trim())) }.message }

    // O10 Profit proposals: deciding only makes a draft settlement, confirmed on the website.
    suspend fun proposals(session: Session): ProposalList =
        if (session.sample) SampleData.proposals else call { it.proposals() }

    suspend fun acceptProposal(session: Session, row: ProposalRow, outcome: String?, lossReason: String?): String? =
        sampleGuard(session) { call { it.acceptProposal(row.companyId, row.id, AcceptRequest(outcome, lossReason?.trim())) }.message }

    suspend fun proposalByHand(session: Session, row: ProposalRow, netProfit: String): String? =
        sampleGuard(session) { call { it.proposalByHand(row.companyId, row.id, ByHandRequest(netProfit.trim())) }.message }

    suspend fun dismissProposal(session: Session, row: ProposalRow, reason: String): String? =
        sampleGuard(session) { call { it.dismissProposal(row.companyId, row.id, ReasonRequest(reason.trim())) }.message }

    // O16 Support messages: opening a conversation marks it read, as on the web.
    suspend fun support(session: Session): List<ThreadRow> =
        if (session.sample) SampleData.threads else call { it.support() }.items

    suspend fun supportThread(session: Session, company: Long, id: Long): ThreadDetail =
        if (session.sample) SampleData.thread else call { it.supportThread(company, id) }

    suspend fun replySupport(session: Session, company: Long, id: Long, body: String, close: Boolean): String? =
        sampleGuard(session) { call { it.replySupport(company, id, ReplyRequest(body.trim(), close)) }.message }

    suspend fun closeSupport(session: Session, company: Long, id: Long): String? =
        sampleGuard(session) { call { it.closeSupport(company, id) }.message }

    // O11 Settlements: confirm a draft and mark single payouts paid (settling itself stays on the website).
    suspend fun settlements(session: Session): List<SettlementRow> =
        if (session.sample) SampleData.settlements else call { it.settlements() }.items

    suspend fun settlement(session: Session, company: Long, id: Long): SettlementDetail =
        if (session.sample) SampleData.settlement else call { it.settlement(company, id) }

    suspend fun confirmSettlement(session: Session, company: Long, id: Long): String? =
        sampleGuard(session) { call { it.confirmSettlement(company, id) }.message }

    suspend fun payoutPaid(session: Session, company: Long, id: Long, payout: Long): String? =
        sampleGuard(session) { call { it.payoutPaid(company, id, payout) }.message }

    // O12 Capital returns: pay back what is due and void a wrong entry.
    suspend fun capitalReturns(session: Session): CapitalReturns =
        if (session.sample) SampleData.capitalReturns else call { it.capitalReturns() }

    suspend fun payCapital(session: Session, company: Long, form: PayBack): String? = sampleGuard(session) {
        val text = "text/plain".toMediaType()
        val fields = buildMap {
            put("target", form.target.toRequestBody(text))
            put("amount", form.amount.trim().toRequestBody(text))
            put("returned_on", form.returnedOn.trim().toRequestBody(text))
            put("account_id", form.accountId.toString().toRequestBody(text))
            put("method", form.method.toRequestBody(text))
            if (form.reference.isNotBlank()) put("reference", form.reference.trim().toRequestBody(text))
            if (form.note.isNotBlank()) put("note", form.note.trim().toRequestBody(text))
        }
        val proof = form.proof?.let { bytes ->
            val type = form.proofType ?: "application/octet-stream"
            val name = if (type == "application/pdf") "proof.pdf" else "proof.jpg"
            MultipartBody.Part.createFormData("proof", name, bytes.toRequestBody(type.toMediaType()))
        }
        call { it.payCapital(company, fields, proof) }.message
    }

    suspend fun voidCapitalReturn(session: Session, company: Long, id: Long, reason: String): String? =
        sampleGuard(session) { call { it.voidCapitalReturn(company, id, ReasonRequest(reason.trim())) }.message }

    // O13 Payout batches: approve (manager), record as paid / failed items (accountant), cancel.
    suspend fun batches(session: Session): List<BatchRow> =
        if (session.sample) SampleData.batches else call { it.batches() }.items

    suspend fun batch(session: Session, company: Long, id: Long): BatchDetail =
        if (session.sample) SampleData.batch else call { it.batch(company, id) }

    suspend fun approveBatch(session: Session, company: Long, id: Long): String? =
        sampleGuard(session) { call { it.approveBatch(company, id) }.message }

    suspend fun completeBatch(session: Session, company: Long, id: Long, reference: String, paidOn: String): String? =
        sampleGuard(session) { call { it.completeBatch(company, id, CompleteBatchRequest(reference.trim(), paidOn.trim())) }.message }

    suspend fun cancelBatch(session: Session, company: Long, id: Long, reason: String): String? =
        sampleGuard(session) { call { it.cancelBatch(company, id, ReasonRequest(reason.trim())) }.message }

    suspend fun batchItemFailed(session: Session, company: Long, id: Long, item: Long, reason: String): String? =
        sampleGuard(session) { call { it.batchItemFailed(company, id, item, ReasonRequest(reason.trim())) }.message }

    // O17 Project updates and feed posts, with photos from the phone (pin, comments and delete stay on the website).
    suspend fun updates(session: Session): UpdateList =
        if (session.sample) SampleData.updates else call { it.updates() }

    suspend fun writeUpdate(session: Session, company: Long, form: NewUpdate): String? = sampleGuard(session) {
        val fields = buildMap {
            put("project_id", text(form.projectId.toString()))
            put("title", text(form.title.trim()))
            put("visible", text(if (form.visible) "1" else "0"))
            if (form.body.isNotBlank()) put("body", text(form.body.trim()))
            if (form.videoUrl.isNotBlank()) put("video_url", text(form.videoUrl.trim()))
        }
        call { it.writeUpdate(company, fields, photoParts("photos[]", form.photos)) }.message
    }

    suspend fun showUpdate(session: Session, row: UpdateRow): String? =
        sampleGuard(session) { call { it.showUpdate(row.companyId, row.id) }.message }

    suspend fun feed(session: Session): FeedList =
        if (session.sample) SampleData.feed else call { it.feed() }

    suspend fun writePost(session: Session, company: Long, form: NewPost): String? = sampleGuard(session) {
        val fields = buildMap {
            put("kind", text(form.kind))
            put("body", text(form.body.trim()))
            put("pinned", text(if (form.pinned) "1" else "0"))
            put("comments", text(if (form.comments) "1" else "0"))
            if (form.title.isNotBlank()) put("title", text(form.title.trim()))
            if (form.linkUrl.isNotBlank()) put("link_url", text(form.linkUrl.trim()))
        }
        call { it.writePost(company, fields, photoParts("images[]", form.images)) }.message
    }

    // O18 Investor invites: the server makes the link; the app shares it by WhatsApp, SMS or anything else.
    suspend fun invites(session: Session): InviteList =
        if (session.sample) SampleData.invites else call { it.invites() }

    suspend fun invite(session: Session, company: Long, contact: String, name: String): InviteMade {
        if (session.sample) throw AppException(AppError.Refused(context.getString(com.zamzamint.ims.R.string.sample_no_change)))
        return call { it.invite(company, InviteRequest(contact.trim(), name.trim().ifBlank { null })) }
    }

    suspend fun cancelInvite(session: Session, row: InviteRow): String? =
        sampleGuard(session) { call { it.cancelInvite(row.companyId, row.id) }.message }

    // O19 All companies: each company's own figures.
    suspend fun companies(session: Session): List<CompanyBoard> =
        if (session.sample) SampleData.companies else call { it.companies() }.items

    private fun text(value: String): RequestBody = value.toRequestBody("text/plain".toMediaType())

    private fun photoParts(field: String, photos: List<Photo>): List<MultipartBody.Part> = photos.mapIndexed { i, p ->
        val ext = when (p.type) { "image/png" -> "png"; "image/webp" -> "webp"; else -> "jpg" }
        MultipartBody.Part.createFormData(field, "photo-${i + 1}.$ext", p.bytes.toRequestBody(p.type.toMediaType()))
    }

    private suspend fun sampleGuard(session: Session, block: suspend () -> String?): String? {
        if (session.sample) throw AppException(AppError.Refused(context.getString(com.zamzamint.ims.R.string.sample_no_change)))
        return block()
    }

    suspend fun notifications(session: Session): List<NotificationRow> = when {
        session.sample -> SampleData.notifications
        session.user.role == AppRole.Office -> call { it.officeNotifications() }.items
        else -> call { it.investorNotifications() }.items
    }

    // ---- Investor ----
    suspend fun myProjects(session: Session): List<MyProject> =
        if (session.sample) SampleData.myProjects else call { it.myProjects() }.items

    suspend fun myProject(session: Session, company: Long, id: Long): MyProjectDetail =
        if (session.sample) SampleData.myProjectDetail else call { it.myProject(company, id) }

    suspend fun payouts(session: Session): List<PayoutRow> =
        if (session.sample) SampleData.payouts else call { it.payouts() }.items

    suspend fun statement(session: Session): List<StatementLine> =
        if (session.sample) SampleData.statement else call { it.statement() }.items

    suspend fun documents(session: Session): List<DocumentRow> =
        if (session.sample) SampleData.documents else call { it.documents() }.items

    // I12 My businesses, I7 Requests (Investor Portal phase 2)
    suspend fun myBusinesses(session: Session): List<BusinessRow> =
        if (session.sample) SampleData.businesses else call { it.myBusinesses() }.items

    suspend fun myRequests(session: Session): List<MyRequestRow> =
        if (session.sample) SampleData.myRequests else call { it.myRequests() }.items

    suspend fun requestOptions(session: Session): RequestOptions =
        if (session.sample) SampleData.requestOptions else call { it.requestOptions() }

    suspend fun sendRequest(session: Session, body: NewInvestorRequest): String? =
        sampleGuard(session) { call { it.sendRequest(body) }.message }

    suspend fun cancelRequest(session: Session, company: Long, id: Long): String? =
        sampleGuard(session) { call { it.cancelRequest(company, id) }.message }

    // I9 Support, I10 Profile / payment accounts / nominees
    suspend fun mySupport(session: Session): InvestorSupportList =
        if (session.sample) SampleData.mySupport else call { it.mySupport() }

    suspend fun mySupportThread(session: Session, company: Long, id: Long): ThreadDetail =
        if (session.sample) SampleData.thread.copy(investor = "", phone = null, canClose = false) else call { it.mySupportThread(company, id) }

    suspend fun askSupport(session: Session, body: NewSupportQuestion): String? =
        sampleGuard(session) { call { it.askSupport(body) }.message }

    suspend fun replyMySupport(session: Session, company: Long, id: Long, text: String): String? =
        sampleGuard(session) { call { it.replyMySupport(company, id, ReplyRequest(text)) }.message }

    suspend fun myAccount(session: Session): InvestorAccountDetails =
        if (session.sample) SampleData.myAccount else call { it.myAccount() }

    suspend fun addPaymentAccount(session: Session, body: NewPaymentAccount): String? =
        sampleGuard(session) { call { it.addPaymentAccount(body) }.message }

    // I11 KYC and I6 Agreements
    suspend fun myKyc(session: Session): KycList =
        if (session.sample) SampleData.myKyc else call { it.myKyc() }

    suspend fun sendKyc(session: Session, form: KycForm): String? = sampleGuard(session) {
        val text = "text/plain".toMediaType()
        val fields = buildMap<String, RequestBody> {
            put("company_id", form.companyId.toString().toRequestBody(text))
            if (form.nidNumber.isNotBlank()) put("nid_number", form.nidNumber.trim().toRequestBody(text))
            if (form.dateOfBirth.isNotBlank()) put("date_of_birth", form.dateOfBirth.trim().toRequestBody(text))
        }
        val parts = listOf("nid_front" to form.nidFront, "nid_back" to form.nidBack, "selfie" to form.selfie).map { (name, p) ->
            MultipartBody.Part.createFormData(name, "$name.jpg", p.bytes.toRequestBody(p.type.toMediaType()))
        }
        call { it.sendKyc(fields, parts) }.message
    }

    suspend fun myAgreements(session: Session): AgreementList =
        if (session.sample) SampleData.myAgreements else call { it.myAgreements() }

    suspend fun acceptAgreement(session: Session, company: Long, id: Long): String? =
        sampleGuard(session) { call { it.acceptAgreement(company, id) }.message }

    // I8 Feed
    suspend fun investorFeed(session: Session): InvestorFeedList =
        if (session.sample) SampleData.investorFeed else call { it.investorFeed() }

    suspend fun toggleFeedLike(session: Session, company: Long, post: Long): String? =
        sampleGuard(session) { call { it.toggleFeedLike(company, post) }; null }

    suspend fun addFeedComment(session: Session, company: Long, post: Long, body: String): String? =
        sampleGuard(session) { call { it.addFeedComment(company, post, FeedCommentRequest(body.trim())) }; null }

    suspend fun deleteFeedComment(session: Session, company: Long, comment: Long): String? =
        sampleGuard(session) { call { it.deleteFeedComment(company, comment) }.message }

    /** Fetches a feed picture using the OkHttp client with Bearer token, kept in memory only. */
    suspend fun feedImage(session: Session, url: String): ByteArray {
        if (session.sample) throw AppException(AppError.NoServer)
        val response = call { it.feedImage(url) }
        if (!response.isSuccessful) throw AppException(if (response.code() == 401) AppError.SignedOut else AppError.Server(response.code()))
        val body = response.body() ?: throw AppException(AppError.Server(response.code()))
        return withContext(Dispatchers.IO) { body.use { it.bytes() } }
    }

    // ---- Office: add an investor, investment papers ----
    suspend fun newInvestorOptions(session: Session): List<Choice> = manageOptions(session).companies

    /** Companies, durations, statuses and the web's default profit split for the office's "add" forms. */
    suspend fun manageOptions(session: Session): CompanyChoices =
        if (session.sample) SampleData.manageOptions else call { it.newInvestorOptions() }

    suspend fun saveNominees(session: Session, company: Long, id: Long, nominees: List<NomineeInput>): String? =
        sampleGuard(session) { call { it.saveNominees(company, id, NomineesRequest(nominees)) }.message }

    suspend fun addProject(session: Session, company: Long, project: NewProject): String? =
        sampleGuard(session) { call { it.addProject(company, project) }.message }

    suspend fun addInvestor(session: Session, form: NewInvestor): String? = sampleGuard(session) {
        val text = "text/plain".toMediaType()
        val fields = buildMap<String, RequestBody> {
            fun add(key: String, value: String) { if (value.isNotBlank()) put(key, value.trim().toRequestBody(text)) }
            add("investor_type", if (form.isCompany) "company" else "individual")
            add("name", form.name)
            add("phone", form.phone)
            add("email", form.email)
            add("address", form.address)
            if (form.isCompany) {
                add("trade_licence_number", form.tradeLicenceNumber)
                add("tin_number", form.tinNumber)
                add("representative_name", form.representativeName)
                add("representative_designation", form.representativeDesignation)
                add("representative_nid", form.representativeNid)
                add("representative_phone", form.representativePhone)
            } else {
                add("nid_number", form.nidNumber)
                add("guardian_name", form.guardianName)
                add("date_of_birth", form.dateOfBirth)
                if (form.nominees.isNotEmpty()) put("nominees", ApiFactory.json.encodeToString(kotlinx.serialization.builtins.ListSerializer(NomineeInput.serializer()), form.nominees).toRequestBody(text))
            }
        }
        val parts = if (form.isCompany) {
            photoParts("trade_licence_files[]", form.tradeLicencePictures) + photoParts("tin_files[]", form.tinPictures) + photoParts("representative_nid_files[]", form.representativeNidPictures)
        } else {
            photoParts("nid_files[]", form.nidPictures)
        }
        call { it.addInvestor(form.companyId, fields, parts) }.message
    }

    suspend fun officeDocuments(session: Session): List<DocumentRow> =
        if (session.sample) SampleData.officeDocuments else call { it.officeDocuments() }.items

    suspend fun downloadOfficeDocument(session: Session, doc: DocumentRow): File = downloadDocument(session, doc, office = true)

    /** Saves the document in the app's private cache (never shared storage) and returns the file. */
    suspend fun downloadDocument(session: Session, doc: DocumentRow, office: Boolean = false): File {
        if (session.sample) throw AppException(AppError.NoServer)
        val response = call { if (office) it.downloadOfficeDocument(doc.companyId, doc.id) else it.downloadDocument(doc.companyId, doc.id) }
        if (!response.isSuccessful) throw AppException(if (response.code() == 401) AppError.SignedOut else AppError.Server(response.code()))
        val body = response.body() ?: throw AppException(AppError.Server(response.code()))
        val name = response.headers()["Content-Disposition"]
            ?.substringAfter("filename=", "")?.trim('"', ' ')?.substringAfterLast('/')?.takeIf { it.isNotBlank() }
            ?: "document-${doc.id}"
        val dir = File(context.cacheDir, "documents").apply { mkdirs() }
        val file = File(dir, name.replace(Regex("[^A-Za-z0-9._-]"), "_"))
        return withContext(Dispatchers.IO) {
            body.byteStream().use { input -> file.outputStream().use { input.copyTo(it) } }
            file
        }
    }

    /**
     * Gives the ERP this phone's Firebase token so it can push news. Does nothing in a build without
     * google-services.json (Firebase is then not started) and never fails the screen it runs from.
     */
    suspend fun registerPush() {
        if (api == null || token == null) return
        runCatching {
            if (com.google.firebase.FirebaseApp.getApps(context).isEmpty()) return
            val fcm = suspendCancellableCoroutine<String?> { cont ->
                com.google.firebase.messaging.FirebaseMessaging.getInstance().token
                    .addOnCompleteListener { t -> cont.resume(if (t.isSuccessful) t.result else null) }
            } ?: return
            call { it.pushToken(PushTokenRequest(fcm)) }
        }
    }

    suspend fun signOut(session: Session) {
        if (!session.sample) runCatching { call { it.logout() } }
        clear()
    }

    suspend fun clear() {
        CompanyFilter.selected = null
        token = null
        context.sessionStore.edit { it.clear() }
        // Downloaded papers belong to the person who signed out.
        File(context.cacheDir, "documents").deleteRecursively()
    }

    private suspend fun save(r: AuthResponse): Session {
        token = r.token
        storeToken(r.token)
        context.sessionStore.edit { it[keyUser] = ApiFactory.json.encodeToString(AppUser.serializer(), r.user) }
        return Session(r.token, r.user)
    }

    private suspend fun <T> call(block: suspend (ImsApi) -> T): T {
        val a = api ?: throw AppException(AppError.NoServer)
        return try {
            block(a)
        } catch (e: HttpException) {
            throw AppException(mapError(e))
        } catch (e: IOException) {
            throw AppException(AppError.Network)
        }
    }

    private fun mapError(e: HttpException): AppError {
        val body = runCatching {
            e.response()?.errorBody()?.string()?.let { ApiFactory.json.decodeFromString<ApiErrorBody>(it) }
        }.getOrNull()
        return when (body?.error) {
            "invalid_credentials" -> AppError.BadCredentials
            "two_factor_required" -> AppError.TwoFactorRequired
            "two_factor_invalid" -> AppError.TwoFactorInvalid
            "two_factor_setup_required" -> AppError.TwoFactorSetup
            "no_office_access" -> AppError.NoOfficeAccess
            "too_many_attempts" -> AppError.TooMany(body.retryAfter ?: 60)
            "unauthenticated" -> AppError.SignedOut
            "no_permission", "wrong_side" -> AppError.NoPermission
            "refused", "unavailable", "website_only", "code_not_sent", "code_required" -> AppError.Refused(body.message.orEmpty())
            "code_invalid" -> AppError.CodeInvalid
            "invite_invalid" -> AppError.InviteInvalid
            else -> when {
                e.code() == 401 -> AppError.SignedOut
                // A Laravel form check (e.g. the password rule) answers with its own, translated reason.
                e.code() == 422 && body?.error == null && !body?.message.isNullOrBlank() -> AppError.Refused(body.message.orEmpty())
                else -> AppError.Server(e.code())
            }
        }
    }
}

/**
 * Example figures for looking at the screens in a DEBUG build without a server.
 * Release builds never use this (BuildConfig.SAMPLE_MODE is false there), and every
 * screen filled from it shows a "SAMPLE DATA" badge.
 */
/** C11: the company the office pages are narrowed to; null = all of them. Kept only while the app runs. */
object CompanyFilter {
    var selected by androidx.compose.runtime.mutableStateOf<Long?>(null)
}

object SampleData {
    val ceoUser = AppUser(
        id = 0,
        name = "CEO",
        role = AppRole.Office,
        isOwner = true,
        erpRole = "super_admin",
        hasImsAccess = true,
        permissions = listOf("*"),
        companies = listOf(CompanyRef(1, "Sample Company")),
    )
    val staffUser = AppUser(
        id = 0,
        name = "Office Manager",
        role = AppRole.Office,
        isOwner = false,
        erpRole = "manager",
        hasImsAccess = true,
        permissions = listOf(
            "sales.view", "sales.create", "sales.update",
            "inventory.view", "inventory.create", "inventory.update",
            "purchasing.view", "purchasing.update",
            "reports.view", "crm.view", "crm.update", "ims.office.access",
        ),
        companies = listOf(CompanyRef(1, "Sample Company")),
    )
    val investorUser = AppUser(0, "Investor", AppRole.Investor, hasImsAccess = false)
    val ceoHome = CeoHome(
        investmentPool = "5000000.00",
        officePending = 8,
        todo = listOf(
            TodoItem("pending_money", "Money to confirm (investments waiting)", 2, "warning"),
            TodoItem("kyc", "KYC waiting for review", 1, "warning"),
            TodoItem("proposals", "Profit proposals to approve", 2, "warning"),
            TodoItem("payouts", "Payouts still to send", 2, "warning"),
            TodoItem("capital_returns", "Capital to pay back (due within 7 days)", 1, "warning"),
            TodoItem("support", "Support messages to answer", 2, "info"),
            TodoItem("requests", "Investor requests to answer", 1, "info"),
        ),
        warehouseInStock = true,
        warehouseInTransit = true,
        websiteOnline = true,
        companyOptions = listOf(CompanyOption(1, "Sample Company"), CompanyOption(2, "Second Company")),
    )
    val investmentCenter = InvestmentCenter(
        totals = listOf(CurrencyTotals("BDT", "85000000.00", "62000000.00", "1500000.00", "1200000.00", "800000.00", 4)),
        companies = listOf(CompanyFigures(1, "Sample Company", "BDT", "62000000.00", 2, 3), CompanyFigures(2, "Second Company", "BDT", "0.00", 0, 0)),
        companyOptions = listOf(CompanyOption(1, "Sample Company"), CompanyOption(2, "Second Company")),
    )
    val investorHome = InvestorHome(
        name = "Investor",
        capitalAtWork = "2500000.00",
        totalInvested = "2500000.00",
        profitReceived = "240000.00",
        profitPending = "80000.00",
        paidOut = "240000.00",
        active = true,
        activeProjects = 3,
        projects = 3,
    )

    val investors = listOf(
        InvestorRow(1, "Sample Company", "BDT", 1, "Rahim Uddin", "01700000001", "verified", "active", "500000.00", listOf(GroupTag(1, "G1"))),
        InvestorRow(1, "Sample Company", "BDT", 2, "Karima Begum", "01700000002", "pending", "pending", "250000.00"),
        InvestorRow(1, "Sample Company", "BDT", 3, "Abdul Hakim", "01700000003", "verified", "active", "1200000.00", listOf(GroupTag(1, "G1"), GroupTag(2, "G2"))),
        InvestorRow(1, "Sample Company", "BDT", 4, "Nusrat Jahan", "01700000004", "verified", "active", "350000.00", listOf(GroupTag(2, "G2"))),
        InvestorRow(1, "Sample Company", "BDT", 5, "Sajid Hasan", "01700000005", "rejected", "active", "150000.00"),
        InvestorRow(1, "Sample Company", "BDT", 6, "Farhana Akter", "01700000006", "not_submitted", null, "0.00"),
        InvestorRow(1, "Sample Company", "BDT", 7, "Mizanur Rahman", "01700000007", "verified", "active", "800000.00", listOf(GroupTag(3, "G3"))),
        InvestorRow(1, "Sample Company", "BDT", 8, "Tania Sultana", "01700000008", "pending", "active", "200000.00"),
        InvestorRow(1, "Sample Company", "BDT", 9, "Kamal Hossain", "01700000009", "verified", "closed", "600000.00"),
        InvestorRow(1, "Sample Company", "BDT", 10, "Shirin Akhter", "01700000010", "not_submitted", null, "0.00"),
    )
    fun investorDetail(id: Long): InvestorDetail {
        val row = investors.firstOrNull { it.id == id } ?: investors.first()
        val invested = row.lifetimeInvested
        return InvestorDetail(
            1, "Sample Company", "BDT", row.id, row.name, row.phone, "${row.name.substringBefore(' ').lowercase()}@example.com", row.kycStatus, row.status,
            invested, if (invested == "0.00") "0.00" else "60000.00",
            if (invested == "0.00") emptyList() else listOf(
                InvestorInvestment(row.id * 10, "P-001 — Solar fan import", invested, "active", "2026-09-01"),
            ),
            guardianName = "Abdul Karim", dateOfBirth = "1985-05-10", address = "House 12, Road 5, Mirpur, Dhaka",
            investorId = "•••••••••4521", kycSubmittedAt = if (row.kycStatus == "not_submitted") null else "2026-11-20T10:00:00+06:00",
            kycCanOpen = row.kycStatus != "not_submitted",
            nominees = listOf(NomineeLine("Ayesha Begum", "Wife", 60.0), NomineeLine("Rafiq Uddin", "Son", 40.0)),
            bankAccounts = 1, canManage = true,
            documents = listOf(
                DocumentRow(1, 1, "Sample Company", "Investor NID", row.name, "2026-11-20"),
                DocumentRow(1, 2, "Sample Company", "Signed contract", row.name, "2026-11-22"),
            ),
        )
    }
    val investorDetail get() = investorDetail(1)
    val projects = listOf(
        ProjectRow(1, "Sample Company", "BDT", 1, "P-001", "Solar fan import", "running", "G1 — Gadget import", "1500000.00", "1500000.00", "2026-09-01", "2026-12-31"),
        ProjectRow(1, "Sample Company", "BDT", 2, "P-002", "Gift items for Eid", "open", null, "2000000.00", "400000.00", "2027-01-01", null),
        ProjectRow(1, "Sample Company", "BDT", 3, "P-003", "Power bank batch", "running", "G2 — Machine parts", "900000.00", "850000.00", "2026-10-15", "2027-01-15"),
        ProjectRow(1, "Sample Company", "BDT", 4, "P-004", "Smart watch import", "closed", null, "1200000.00", "1200000.00", "2026-05-01", "2026-08-30"),
        ProjectRow(1, "Sample Company", "BDT", 5, "P-005", "LED bulb wholesale", "settled", null, "600000.00", "600000.00", "2026-03-01", "2026-06-15"),
    )
    fun projectDetail(id: Long): ProjectDetail {
        val p = projects.firstOrNull { it.id == id } ?: projects.first()
        val people = investors.filter { it.lifetimeInvested != "0.00" }.take(4)
        val inGroup = p.group != null
        return ProjectDetail(
            1, "Sample Company", "BDT", p.id, p.code, p.name, p.status, p.group, p.target, p.invested, p.startDate, p.endDate,
            groupId = if (inGroup) (if (p.id == 3L) 2 else 1) else null, sequence = if (inGroup) (if (p.id == 1L) 3 else 2) else null,
            companyContribution = if (p.id == 1L) "500000.00" else "0.00",
            investorSharePercent = 40.0, partnerSharePercent = 10.0, companySharePercent = 50.0,
            investors = sampleShares(people, p.invested),
            investorCount = people.size,
            documents = listOf(DocumentRow(1, 3, "Sample Company", "Project contract", "${p.code} — ${p.name}", "2026-09-01")),
        )
    }
    val projectDetail get() = projectDetail(1)

    // O22 Investor groups (sample).
    private fun sampleDay(monthsFromNow: Long, day: Int = 1) = java.time.YearMonth.now().plusMonths(monthsFromNow).atDay(day).toString()
    private fun sampleCycle(seq: Int, startMonths: Long, status: String, invested: String, company: String = "0.00", id: Long = seq.toLong()) =
        GroupProjectLine(id, seq, status, sampleDay(startMonths), java.time.YearMonth.now().plusMonths(startMonths + 1).atEndOfMonth().toString(), "P-%03d".format(id), invested, company, null, if (status == "closed") "confirmed" else null)
    val groups get() = listOf(
        GroupRow(
            1, "Sample Company", "BDT", 1, "G1", "Gadget import", "running", 2, true, sampleDay(-4), 6, 0, "4000000.00", 3, 40.0, 10.0, 50.0,
            sampleCycle(3, 0, "running", "4000000.00", "2000000.00", 1),
            listOf(sampleCycle(1, -4, "closed", "3500000.00", id = 11), sampleCycle(2, -2, "closed", "4000000.00", "1000000.00", 12), sampleCycle(3, 0, "running", "4000000.00", "2000000.00", 1)),
        ),
        GroupRow(
            1, "Sample Company", "BDT", 2, "G2", "Machine parts", "running", 2, true, sampleDay(-3), 4, 0, "12000000.00", 2, 40.0, 10.0, 50.0,
            sampleCycle(2, -1, "running", "12000000.00", "0.00", 3),
            listOf(sampleCycle(1, -3, "closed", "11000000.00", id = 13), sampleCycle(2, -1, "running", "12000000.00", id = 3)),
        ),
        GroupRow(1, "Sample Company", "BDT", 3, "G3", "Eid gifts", "open", 2, false, null, 3, 2, "1800000.00", 0, 40.0, 10.0, 50.0, null, emptyList()),
        GroupRow(
            1, "Sample Company", "BDT", 4, "G4", "Solar", "closed", 2, false, sampleDay(-14), 0, 0, "0.00", 5, 40.0, 10.0, 50.0, null,
            listOf(sampleCycle(5, -6, "closed", "2500000.00", id = 4)),
        ),
    )
    fun groupDetail(id: Long): GroupDetail {
        val g = groups.firstOrNull { it.id == id } ?: groups.first()
        val people = investors.filter { it.lifetimeInvested != "0.00" }.take(g.activeMembers.coerceAtLeast(3))
        return GroupDetail(
            g.companyId, g.company, g.currency, g.id, g.code, g.name, g.status, g.cycleMonths, g.autoCycle, g.runningSince,
            g.activeMembers, g.pendingMembers, g.activeDeposits, g.projectsCount, g.investorSharePercent, g.partnerSharePercent, g.companySharePercent,
            g.currentProject, notes = "Supplier: Shenzhen. Check the LC before the next cycle.", openedOn = sampleDay(-5),
            projects = g.timeline.reversed(),
            members = people.mapIndexed { i, r ->
                GroupMemberLine(
                    i + 1L, r.id, r.name, r.phone, r.kycStatus, r.lifetimeInvested,
                    if (g.status == "open" && i == 0) "pending" else "active",
                    leavesAfterSequence = if (g.status == "running" && i == 1) (g.currentProject?.sequence ?: 1) else null,
                )
            },
        )
    }

    val manageOptions = CompanyChoices(
        companies = listOf(Choice("1", "Sample Company")),
        durations = listOf(Choice("2_month", "2 months"), Choice("6_month", "6 months"), Choice("12_month", "12 months"), Choice("custom_days", "Custom days")),
        projectStatuses = listOf(Choice("open", "Open"), Choice("running", "Running"), Choice("closed", "Closed")),
    )

    /** Splits a sample project's money between its investors so the shares add up to the project's total. */
    private fun sampleShares(people: List<InvestorRow>, total: String): List<ProjectInvestor> {
        val sum = total.toBigDecimal()
        val weights = people.map { it.lifetimeInvested.toBigDecimal() }
        val weightSum = weights.fold(java.math.BigDecimal.ZERO) { a, b -> a + b }
        var left = sum
        return people.mapIndexed { i, r ->
            val share = if (i == people.lastIndex) left
            else sum.multiply(weights[i]).divide(weightSum, -4, java.math.RoundingMode.DOWN).setScale(2)
            left -= share
            ProjectInvestor(r.id, r.name, share.setScale(2).toPlainString(), r.status ?: "active")
        }
    }
    val officeDocuments = listOf(
        DocumentRow(1, 1, "Sample Company", "Investor NID", "Rahim Uddin", "2026-11-20"),
        DocumentRow(1, 2, "Sample Company", "Signed contract", "Rahim Uddin", "2026-11-22"),
        DocumentRow(1, 3, "Sample Company", "Project contract", "P-001 — Solar fan import", "2026-09-01"),
        DocumentRow(1, 4, "Sample Company", "Payment proof", "Abdul Hakim", "2026-10-05"),
        DocumentRow(1, 5, "Sample Company", "Cheque copy", "Nusrat Jahan", "2026-10-12"),
    )
    val money = listOf(
        MoneyRow(1, "Sample Company", "BDT", "investment", 1, "Karima Begum", "P-002 — Second sample", "250000.00", "bank", "TXN-123", "pending", null, true),
    )
    val kycList = listOf(KycRow(1, "Sample Company", 2, "Karima Begum", "01700000002", "pending", "2026-12-01T10:00:00+06:00"))
    val kycDetail = KycDetail(
        1, "Sample Company", 2, "Karima Begum", "01700000002", "1990-05-10", "1990123456", "pending", null, "2026-12-01T10:00:00+06:00",
        listOf(KycPicture("nid_front", "NID front"), KycPicture("nid_back", "NID back"), KycPicture("selfie", "Selfie")),
        listOf(
            KycCheck("nid_format", true, "NID number has 10, 13 or 17 digits"),
            KycCheck("age", true, "Age is 18 or more"),
            KycCheck("pictures", true, "NID front, NID back and selfie are all there"),
            KycCheck("unique", true, "NID number is not on another investor"),
            KycCheck("ocr", null, "OCR is not set up on the server — check the card by eye"),
        ),
        canReview = true,
    )
    val requests = listOf(
        RequestRow(1, "Sample Company", "BDT", 1, "withdrawal", "Withdrawal notice", "Rahim Uddin", "01700000001", "P-001 — Sample project", "I need the money in March.", null, "2026-12-02T09:00:00+06:00", true, true, false),
        RequestRow(1, "Sample Company", "BDT", 2, "top_up", "Add money (top-up)", "Karima Begum", "01700000002", "G-01 · ৳1,00,000 · Bank", null, "100000.00", "2026-12-03T11:00:00+06:00", true, false, false),
    )
    val drafts = listOf(
        DraftRow(1, "Sample Company", "BDT", 1, "Nasima Akter", "01700000003", null, "Investor portal sign-up", true, true, emptyList(), emptyList(), null, null, "2026-12-04T12:00:00+06:00"),
        DraftRow(1, "Sample Company", "BDT", 2, null, "01700000004", null, "Excel · Row 4", false, false, listOf("Name is missing."), emptyList(), "P-002", "50000.00", "2026-12-04T12:00:00+06:00"),
    )
    val proposals = ProposalList(
        items = listOf(
            ProposalRow(1, "Sample Company", "BDT", 1, "P-001 — Sample project", "2026-09-01", "2026-12-31", "1800000.00", "1500000.00", "300000.00", false, 0, true),
            ProposalRow(1, "Sample Company", "BDT", 2, "P-003 — Loss sample", "2026-08-01", "2026-11-30", "400000.00", "450000.00", "-50000.00", true, 2, true),
        ),
        outcomes = listOf(Choice("loss_investor_borne", "Loss — borne by investors"), Choice("loss_manager_borne", "Loss — borne by company")),
    )
    val threads = listOf(
        ThreadRow(1, "Sample Company", 1, "When is the next payout?", "Rahim Uddin", "01700000001", "P-001 — Sample project", "open", true, "2026-12-05T10:00:00+06:00"),
        ThreadRow(1, "Sample Company", 2, "Change my bank account", "Karima Begum", "01700000002", null, "open", false, "2026-12-03T16:30:00+06:00"),
    )
    val thread = ThreadDetail(
        1, "Sample Company", 1, "When is the next payout?", "Rahim Uddin", "01700000001", "P-001 — Sample project", "open", true, true,
        listOf(
            SupportMessageRow(1, false, "Investor", "Assalamu alaikum. When will the profit of P-001 be paid?", "2026-12-04T09:15:00+06:00"),
            SupportMessageRow(2, true, "Office", "Wa alaikum assalam. The cycle ends on 31 December; payout follows after the settlement.", "2026-12-04T11:00:00+06:00"),
            SupportMessageRow(3, false, "Investor", "Thank you. Will I get an SMS?", "2026-12-05T10:00:00+06:00"),
        ),
    )
    val settlements = listOf(
        SettlementRow(1, "Sample Company", "BDT", 1, "Sample project", "P-001", "300000.00", "180000.00", "120000.00", "Profit", false, false, "confirmed", "Confirmed", "2026-12-01T10:00:00+06:00", 2, groupId = 1),
        SettlementRow(1, "Sample Company", "BDT", 2, "Loss sample", "P-003", "-50000.00", "-50000.00", "0.00", "Loss — borne by investors", true, false, "draft", "Draft", null, 0),
    )
    val settlement = SettlementDetail(
        1, "Sample Company", "BDT", 1, "Sample project", "P-001", "300000.00", "180000.00", "120000.00", "Profit", false, false,
        "confirmed", "Confirmed", "2026-12-01T10:00:00+06:00", "1800000.00", "1500000.00", "0.00", null, false,
        listOf(
            SettlementPayoutRow(1, "Rahim Uddin", "500000.00", "60000.00", "0.00", "560000.00", "pending", null, null, true),
            SettlementPayoutRow(2, "Karima Begum", "250000.00", "30000.00", "0.00", "280000.00", "pending", null, "Batch #3", false),
            SettlementPayoutRow(3, "Nasima Akter", "750000.00", "90000.00", "0.00", "840000.00", "paid", "2026-12-03T12:00:00+06:00", null, false),
        ),
    )
    val capitalReturns = CapitalReturns(
        canPay = true,
        due = listOf(
            CapitalDueRow(1, "Sample Company", "BDT", "i:1", "Rahim Uddin", "P-001 — Sample project", "500000.00", "2026-12-06", true),
            CapitalDueRow(1, "Sample Company", "BDT", "i:2", "Karima Begum", "P-002 — Second sample", "250000.00", "2026-12-20", false),
        ),
        paid = listOf(
            CapitalPaidRow(1, "Sample Company", "BDT", 1, "Nasima Akter", "750000.00", "2026-11-30", "Bank", "TRX-778", "paid", null, true, true),
        ),
        accounts = listOf(MoneyAccount(1, 1, "City Bank — Main"), MoneyAccount(1, 2, "Cash box")),
        methods = listOf(Choice("cash", "Cash"), Choice("bkash", "bKash"), Choice("bank", "Bank"), Choice("other", "Other")),
    )
    val batches = listOf(
        BatchRow(1, "Sample Company", "BDT", 3, "Batch #3", "draft", "Draft", true, 2, "840000.00", "2026-12-10", "Accountant", null),
        BatchRow(1, "Sample Company", "BDT", 2, "Batch #2", "completed", "Completed", false, 4, "1200000.00", "2026-11-28", "Accountant", "Manager"),
    )
    val batch = BatchDetail(
        1, "Sample Company", "BDT", 3, "Batch #3", "draft", "Draft", true, 2, "840000.00", "2026-12-10", "Accountant", null,
        "December profit for P-001", true, false, false, true,
        listOf(
            BatchItemRow(1, "Karima Begum", "Profit", "P-001", "City Bank •••• 4821", "280000.00", "pending", "Pending", null, false),
            BatchItemRow(2, "Rahim Uddin", "Profit", "P-001", "bKash •••• 0001", "560000.00", "pending", "Pending", null, false),
        ),
    )
    val updates = UpdateList(
        items = listOf(
            UpdateRow(1, "Sample Company", 2, "Sample project", "Ship left Dubai", "The goods are on the way to Chattogram.", null, false, 3, "2026-12-06"),
            UpdateRow(1, "Sample Company", 1, "Sample project", "Goods arrived", "All 400 cartons are in the warehouse.", null, true, 5, "2026-10-15"),
        ),
        projects = listOf(ProjectChoice(1, 1, "Sample project"), ProjectChoice(1, 2, "Second sample")),
    )
    val feed = FeedList(
        canWrite = true,
        items = listOf(
            FeedRow(1, "Sample Company", 2, "news", "Eid holiday", "The office is closed for three days.", true, 42, 18, 5, "2026-12-05"),
            FeedRow(1, "Sample Company", 1, "post", null, "A new project opens next month.", false, 60, 25, 9, "2026-11-20"),
        ),
        kinds = listOf(Choice("post", "Post"), Choice("news", "News"), Choice("link", "Link")),
    )
    val invites = InviteList(
        items = listOf(
            InviteRow(1, "Sample Company", 2, "01700000005", "phone", "Selim Reza", "waiting", "Waiting", "2026-12-20", "CEO", "2026-12-06T10:00:00+06:00", true),
            InviteRow(1, "Sample Company", 1, "nasima@example.com", "email", "Nasima Akter", "joined", "Joined", "2026-12-10", "CEO", "2026-11-26T10:00:00+06:00", false),
        ),
        companies = listOf(InviteCompany(1, "Sample Company", true, true)),
    )
    val companies = listOf(
        CompanyBoard(
            1, "Sample Company", "BDT", "85000000.00", "62000000.00", "1500000.00", "1200000.00", "800000.00", 4, 3,
            listOf(WaitingLine("pending_money", "Money to confirm (investments waiting)", 2, "warning"), WaitingLine("support", "Support messages to answer", 2, "info")),
            listOf(CompanyProject(1, "Sample project", "running", "1500000.00"), CompanyProject(2, "Second sample", "open", "400000.00")),
        ),
        CompanyBoard(2, "Second Company", "USD", "120000.00", "90000.00", "0.00", "0.00", "0.00", 0, 0, emptyList(), listOf(CompanyProject(3, "Dates import", "running", "90000.00"))),
    )
    val notifications = listOf(
        NotificationRow("1", "Money received", "Sample notification.", false, "2026-12-08T10:15:00"),
        NotificationRow("2", "KYC document update", "Sample notification.", false, "2026-12-08T09:40:00"),
        NotificationRow("3", "Profit proposal", "Sample notification.", false, "2026-12-08T08:05:00"),
        NotificationRow("4", "Support message", "Sample notification.", true, "2026-12-07T17:30:00"),
    )
    val myProjects = listOf(
        MyProject(1, 1, "Sample Company", "P-001", "Sample project", "running", "BDT", "2026-09-01", "2026-12-31"),
        MyProject(2, 1, "Sample Company", "P-002", "Second sample", "open", "BDT", "2027-01-01", null),
        MyProject(3, 1, "Sample Company", "P-000", "Earlier project", "settled", "BDT", "2026-03-01", "2026-08-30"),
    )
    val myProjectDetail = MyProjectDetail(
        1, ProjectPlan("P-001", "Sample project", null, "running", "2026-09-01", "2026-12-31"), true,
        listOf(ProjectUpdateRow(1, "Goods arrived", "Sample update.", "2026-10-15")),
        listOf(MilestoneRow("Goods bought", null, "2026-09-10", true), MilestoneRow("Sales finished", "2026-12-31", null, false)),
        ProjectFigures(true, "500000.00", "40000.00", "1800000.00", "300000.00", 120, 40),
    )
    val payouts = listOf(
        PayoutRow("1-2", "Sample Company", "BDT", "P-001 — Sample project", "80000.00", "0", "80000.00", "pending", null),
        PayoutRow("1-1", "Sample Company", "BDT", "P-000 — Earlier project", "60000.00", "0", "60000.00", "paid", "2026-08-30"),
        PayoutRow("1-0", "Sample Company", "BDT", "P-000 — Earlier project", "180000.00", "0", "180000.00", "paid", "2026-06-30"),
    )
    val statement = listOf(
        StatementLine("2026-09-01", "deposit", "Investment", "P-001 — Sample project", "Sample Company", "BDT", "500000.00"),
        StatementLine("2026-08-30", "profit", "Profit share", "P-000 — Earlier project", "Sample Company", "BDT", "60000.00"),
        StatementLine("2026-08-30", "withdrawal", "Capital returned", "P-000 — Earlier project", "Sample Company", "BDT", "-200000.00"),
        StatementLine("2026-06-30", "profit", "Profit share", "P-000 — Earlier project", "Sample Company", "BDT", "180000.00"),
        StatementLine("2026-03-01", "deposit", "Investment", "P-000 — Earlier project", "Sample Company", "BDT", "200000.00"),
    )
    val documents = listOf(
        DocumentRow(1, 1, "Sample Company", "Agreement", "P-001 — Sample project", "2026-09-01"),
        DocumentRow(1, 2, "Sample Company", "Investment certificate", "P-001 — Sample project", "2026-09-01"),
    )

    val businesses = listOf(
        BusinessRow(1, "Sample Company", "BDT", current = true, investor = true, capitalAtWork = "500000.00", totalInvested = "560000.00", profitReceived = "60000.00", profitPending = "45000.00"),
        BusinessRow(2, "Sample Traders", "BDT", investor = true, capitalAtWork = "200000.00", totalInvested = "200000.00", profitReceived = "0.00", profitPending = "12000.00"),
    )

    val myRequests = listOf(
        MyRequestRow(1, 2, "Sample Company", "BDT", "reinvest", "Payout choice (withdraw or reinvest)", "P-000 — Earlier project", "60000.00", "approved", "Approved", "Done, reinvested.", "2026-11-20", false),
        MyRequestRow(1, 3, "Sample Company", "BDT", "withdrawal", "Withdrawal notice", "P-001 — Sample project", null, "pending", "Pending", null, "2026-12-06", true),
    )

    val myKyc = KycList(
        listOf(KycItem(companyId = 1, company = "ZamZam International", status = "not_submitted", statusLabel = "Not sent", canSend = true, needsNidNumber = true, needsDateOfBirth = true)),
    )

    val myAgreements = AgreementList(
        waiting = listOf(
            AgreementRow(
                companyId = 1, company = "ZamZam International", id = 3, title = "Investor agreement", version = 2,
                body = "1. The money is invested in the project you choose.\n2. Profit is shared as written in the project.\n3. The capital comes back at the end of the project term.",
            ),
        ),
        accepted = listOf(
            AgreementRow(companyId = 1, company = "ZamZam International", id = 1, title = "Investor agreement", version = 1, body = "The first version of the investor agreement.", acceptedAt = "2026-03-02T10:15:00+06:00"),
        ),
    )

    val mySupport = InvestorSupportList(
        items = listOf(ThreadRow(1, "Sample Company", 1, "When will the profit be paid?", project = "P-001 — Sample project", status = "open", unread = true, lastMessageAt = "2026-12-05T10:00:00+06:00")),
        companies = listOf(Choice("1", "Sample Company")),
        projects = listOf(Choice("1:1", "P-001 — Sample project")),
    )

    val myAccount = InvestorAccountDetails(
        name = "Investor", phone = "01700000000", email = "investor@example.com", address = "Dhaka",
        investorIdMasked = "••••4521",
        nominees = listOf(NomineeInfo("Ayesha Rahman", "Daughter", "01700000009", 60.0), NomineeInfo("Karim Rahman", "Son", null, 40.0)),
        paymentAccounts = listOf(
            PaymentAccountRow(1, "Sample Company", 1, "bank", "Sample Bank, Main branch — ••••7788", "Investor", "approved", "Approved", isDefault = true),
            PaymentAccountRow(1, "Sample Company", 2, "mfs", "bKash 01700000000", null, "pending", "Pending"),
        ),
        companies = listOf(Choice("1", "Sample Company")),
        mfsProviders = listOf(Choice("bkash", "bKash"), Choice("nagad", "Nagad"), Choice("rocket", "Rocket")),
    )

    // I8 Feed
    val investorFeed = InvestorFeedList(
        imsLive = true,
        items = listOf(
            InvestorFeedPost(
                companyId = 1,
                company = "Sample Company",
                id = 101,
                kind = "news",
                title = "Q4 profit settlement update",
                body = "The current import cycle has completed sales ahead of schedule. Profit calculation is underway and will be shared shortly.",
                isPinned = true,
                publishedAt = "2026-12-07T10:30:00+06:00",
                likesCount = 14,
                likedByMe = true,
                commentsEnabled = true,
                images = emptyList(),
                comments = listOf(
                    InvestorFeedComment(1, "An investor", "Alhamdulillah, great to hear!", false, "2026-12-07T11:00:00+06:00"),
                    InvestorFeedComment(2, "You", "Looking forward to the next cycle.", true, "2026-12-07T12:15:00+06:00"),
                ),
            ),
            InvestorFeedPost(
                companyId = 1,
                company = "Sample Company",
                id = 102,
                kind = "link",
                title = "New warehouse tour video",
                body = "Our expanded Dhaka warehouse is now live to handle winter shipments faster.",
                linkUrl = "https://zamzamint.com",
                isPinned = false,
                publishedAt = "2026-12-04T15:00:00+06:00",
                likesCount = 9,
                likedByMe = false,
                commentsEnabled = true,
                images = emptyList(),
                comments = emptyList(),
            ),
            InvestorFeedPost(
                companyId = 1,
                company = "Sample Company",
                id = 103,
                kind = "post",
                title = "Office hours notice",
                body = "The investor support desk will remain open Saturday to Thursday from 10 AM to 6 PM.",
                isPinned = false,
                publishedAt = "2026-11-29T09:00:00+06:00",
                likesCount = 6,
                likedByMe = false,
                commentsEnabled = false,
                images = emptyList(),
                comments = emptyList(),
            ),
        ),
    )

    val requestOptions = RequestOptions(
        types = listOf(Choice("top_up", "Add money (top-up)"), Choice("withdrawal", "Withdrawal notice"), Choice("reinvest", "Payout choice (withdraw or reinvest)")),
        targets = listOf(Choice("1:g1", "Group A — open")),
        withdrawalTargets = listOf(Choice("1:p1", "P-001 — Sample project")),
        payouts = listOf(Choice("1:7", "P-001 — Sample project — 45000.00")),
        elections = listOf(Choice("withdraw", "Withdraw"), Choice("reinvest", "Reinvest (Full)"), Choice("partial_reinvest", "Partial Reinvest")),
        paymentMethods = listOf(Choice("cash", "Cash"), Choice("bkash", "bKash"), Choice("bank", "Bank"), Choice("other", "Other")),
    )
    private val sampleOrders = listOf(
        OrderRow(1, "Sample Company", "BDT", 101, "ORD-2026-0101", "Rahim Uddin", "01711000111", "2026-12-08", "confirmed", "confirmed", "Confirmed", "courier", "not_booked", null, 2, "4500.00", "1500.00", "3000.00"),
        OrderRow(1, "Sample Company", "BDT", 102, "ORD-2026-0102", "Karima Begum", "01722000222", "2026-12-07", "processing", "shipping", "Shipping", "courier", "in_transit", "SF-99812", 1, "2200.00", "0.00", "2200.00"),
        OrderRow(1, "Sample Company", "BDT", 103, "ORD-2026-0103", "Selim Reza", "01733000333", "2026-12-06", "completed", "completed", "Completed", "pickup", "delivered", null, 3, "8400.00", "8400.00", "0.00"),
    )
    fun orders(status: String?, q: String): OrderList {
        val filtered = sampleOrders.filter { row ->
            (status.isNullOrBlank() || status == "all" || row.stage == status) &&
                (q.isBlank() || row.orderNumber.contains(q, true) || row.customerName.contains(q, true) || (row.customerPhone?.contains(q, true) == true))
        }
        return OrderList(
            counts = OrderCounts(all = 3, confirmed = 1, processing = 0, shipping = 1, completed = 1),
            items = filtered,
        )
    }
    val orderDetail = OrderDetail(
        companyId = 1, companyName = "Sample Company", currency = "BDT", id = 101,
        orderNumber = "ORD-2026-0101", orderDate = "2026-12-08", status = "confirmed", stage = "confirmed", stageLabel = "Confirmed",
        deliveryMethod = "courier", deliveryStatus = "not_booked", note = "Deliver before 5 PM",
        customerId = 1, customerName = "Rahim Uddin", customerPhone = "01711000111", customerAddress = "House 12, Road 4, Mirpur, Dhaka",
        subtotal = "4500.00", discount = "0.00", shippingFee = "0.00", totalAmount = "4500.00", paidAmount = "1500.00", dueAmount = "3000.00",
        courier = null, canUpdate = true, canBookCourier = true, canHandover = false,
        courierProviders = listOf(CourierProviderOption(1, "Steadfast", "steadfast"), CourierProviderOption(2, "Manual Courier", "manual")),
        allowedStages = listOf(
            OrderStageOption("processing", "Processing", false),
            OrderStageOption("shipping", "Shipping", false),
            OrderStageOption("delivered", "Delivered", false),
            OrderStageOption("completed", "Completed", false),
            OrderStageOption("cancelled", "Cancelled", true),
        ),
        paymentMethods = listOf(Choice("cash", "Cash"), Choice("mobile_banking", "Mobile Banking"), Choice("bank", "Bank")),
        items = listOf(
            OrderItemRow(1, "Solar Table Fan", "White", 2, "1800.00", "3600.00"),
            OrderItemRow(2, "Mini LED Light", null, 1, "900.00", "900.00"),
        ),
        payments = listOf(
            OrderPaymentRow(1, "1500.00", "Mobile Banking", "advance", "2026-12-08", "bKash advance"),
        ),
    )
    val customers = listOf(
        CustomerRow(1, "Sample Company", "BDT", 1, "Rahim Uddin", "01711000111", "Mirpur, Dhaka", "regular", 4, "3000.00"),
        CustomerRow(1, "Sample Company", "BDT", 2, "Karima Begum", "01722000222", "Uttara, Dhaka", "wholesale", 9, "2200.00"),
    )
    val customerDetail = CustomerDetail(
        companyId = 1, companyName = "Sample Company", currency = "BDT", id = 1,
        name = "Rahim Uddin", phone = "01711000111", email = "rahim@example.com", address = "House 12, Road 4, Mirpur, Dhaka",
        customerType = "regular", ordersCount = 4, totalPurchased = "18500.00", totalPaid = "15500.00", dueAmount = "3000.00",
        canRecordPayment = true,
        accounts = listOf(SimpleAccount(1, "Cash Box"), SimpleAccount(2, "bKash Merchant")),
        paymentMethods = listOf(Choice("cash", "Cash"), Choice("mobile_banking", "Mobile Banking"), Choice("bank", "Bank")),
        recentOrders = listOf(
            CustomerOrderRef(101, "ORD-2026-0101", "2026-12-08", "confirmed", "Confirmed", "4500.00", "3000.00"),
            CustomerOrderRef(98, "ORD-2026-0098", "2026-11-28", "completed", "Completed", "6000.00", "0.00"),
        ),
    )
    fun orderCreateOptions(q: String) = OrderCreateOptions(
        companyId = 1, companyName = "Sample Company", currency = "BDT",
        companies = listOf(OrderCompanyOption(1, "Sample Company", "BDT")),
        products = listOf(
            OrderProductOption(1, "Solar Table Fan", "SF-001", "1800.00", 25),
            OrderProductOption(2, "Mini LED Light", "ML-002", "900.00", 40),
        ).filter { q.isBlank() || it.name.contains(q, true) },
        customers = listOf(
            OrderCustomerOption(1, "Rahim Uddin", "01711000111", "Mirpur, Dhaka"),
            OrderCustomerOption(2, "Karima Begum", "01722000222", "Uttara, Dhaka"),
        ),
        deliveryMethods = listOf(Choice("courier", "Courier"), Choice("instant", "Instant delivery"), Choice("pickup", "Office pickup")),
        paymentMethods = listOf(Choice("cash", "Cash"), Choice("mobile_banking", "Mobile Banking"), Choice("bank", "Bank")),
    )
    private val sampleStock = listOf(
        StockRow(1, "Sample Company", "BDT", 1, "Solar Table Fan", "SF-001", 25, 10, false, "1800.00", true),
        StockRow(1, "Sample Company", "BDT", 2, "Mini Quran Lamp", "MQ-002", 3, 10, true, "750.00", true),
    )
    fun stockList(lowOnly: Boolean, q: String) = StockList(
        inStockCount = 2, lowStockCount = 1, canUpdate = true,
        warehouses = listOf(WarehouseOption(1, 1, "Main Warehouse"), WarehouseOption(1, 2, "Chittagong")),
        damageSources = listOf(Choice("other", "Warehouse damage"), Choice("shipment", "Shipment damage"), Choice("customer_return", "Customer return damage")),
        items = sampleStock.filter { (!lowOnly || it.isLowStock) && (q.isBlank() || it.name.contains(q, true) || (it.sku?.contains(q, true) == true)) },
    )
    val purchases = listOf(
        PurchaseRow(1, "Sample Company", "BDT", 11, "PUR-2026-0011", "Shenzhen Solar Co.", "2026-11-25", "in_transit_to_warehouse", "On the way to warehouse", true, 3, "450000.00", "150000.00"),
        PurchaseRow(1, "Sample Company", "BDT", 10, "PUR-2026-0010", "Guangzhou Electronics", "2026-11-05", "received", "Received", false, 5, "680000.00", "0.00"),
    )
    val purchaseDetail = PurchaseDetail(
        1, "Sample Company", "BDT", 11, "PUR-2026-0011", "2026-11-25", "Shenzhen Solar Co.", "+86 13800000001", "Main Warehouse",
        "in_transit_to_warehouse", "On the way to warehouse", "450000.00", "300000.00", "150000.00", true,
        allowedTransitions = listOf(Choice("warehouse_unloaded", "Warehouse unloaded"), Choice("cancelled", "Cancelled")),
        flow = listOf(
            PurchaseFlowStep("china_purchased", "China purchased", true),
            PurchaseFlowStep("factory_pickup", "Factory pickup", true),
            PurchaseFlowStep("china_port_shipped", "China port shipped", true),
            PurchaseFlowStep("chittagong_arrived", "Chittagong arrived", true),
            PurchaseFlowStep("chittagong_unloaded", "Chittagong unload", true),
            PurchaseFlowStep("in_transit_to_warehouse", "On the way to warehouse", true),
            PurchaseFlowStep("warehouse_unloaded", "Warehouse unloaded", false),
            PurchaseFlowStep("received", "Received", false),
        ),
        items = listOf(PurchaseItemRow(1, "Solar Table Fan", 200, "950.00"), PurchaseItemRow(2, "Mini LED Light", 300, "400.00")),
        shipments = listOf(PurchaseShipmentRow(1, "CONT-8891", "Sea Cargo", "In Transit", "2026-12-10")),
    )
    val suppliers = listOf(
        SupplierRow(1, "Sample Company", "BDT", 1, "Shenzhen Solar Co.", "Shenzhen Ltd", "+86 13800000001", "sales@shenzhen.test", "150000.00"),
        SupplierRow(1, "Sample Company", "BDT", 2, "Guangzhou Electronics", null, "+86 13900000002", null, "0.00"),
    )
    private val sampleProducts = listOf(
        ProductRow(1, "Sample Company", "BDT", 1, "Solar Table Fan", "SF-001", "Solar Fans", "950.00", "1800.00", 25, 10, false, "available", true, null),
        ProductRow(1, "Sample Company", "BDT", 2, "Mini Quran Lamp", "MQ-002", "Gift Items", "350.00", "750.00", 3, 10, true, "available", true, null),
        ProductRow(1, "Sample Company", "BDT", 3, "Rechargeable Blender", "RB-003", "Gadgets", "1100.00", "2100.00", 0, 5, true, "coming_soon", true, null),
    )
    fun products(q: String, status: String?, lowOnly: Boolean) = ProductList(
        canCreate = true, canUpdate = true,
        items = sampleProducts.filter { row ->
            (status.isNullOrBlank() || status == "all" || row.status == status) &&
                (!lowOnly || row.isLowStock) &&
                (q.isBlank() || row.name.contains(q, true) || (row.sku?.contains(q, true) == true))
        },
    )
    val productCategories = ProductCategoriesResponse(
        companies = listOf(OrderCompanyOption(1, "Sample Company", "BDT")),
        categories = listOf(CategoryOption(1, 1, "Solar Fans"), CategoryOption(1, 2, "Gift Items"), CategoryOption(1, 3, "Gadgets")),
        statuses = listOf(Choice("available", "Available"), Choice("coming_soon", "Coming Soon")),
    )
    val productDetail = ProductDetail(
        1, "Sample Company", "BDT", 1, "Solar Table Fan", "সোলার টেবিল ফ্যান", "SF-001", null, "pcs", 1, "Solar Fans",
        "950.00", "1800.00", 25, 10, "available", "Available", true, "Rechargeable 12-inch solar fan with USB port.", null, true,
        listOf(ProductVariantDetail(1, "White", "SF-001-W", "1800.00", 15), ProductVariantDetail(2, "Black", "SF-001-B", "1850.00", 10)),
    )
    val website = WebsiteResponse(
        listOf(
            CompanyWebsite(
                1, "Sample Company", "BDT",
                sites = listOf(WebsiteSite("store", "zamzamint.com", true), WebsiteSite("nextjs", "zamzamgadgetbd.com", true)),
                ordersToday = 9, ordersTodayAmount = "21400.00", pendingOrders = 5, pendingAmount = "11800.00",
            ),
        ),
    )
    fun salesReport(period: String) = SalesReportResponse(
        period = period, from = "2026-12-01", to = "2026-12-08",
        companies = listOf(
            CompanySalesReport(
                1, "Sample Company", "BDT",
                periodSales = if (period == "today") "48500.00" else "425000.00",
                periodOrders = if (period == "today") 14 else 118,
                salesToday = "48500.00", collectionsToday = "36000.00", expensesToday = "4200.00",
                customerDue = "125000.00", supplierDue = "150000.00", accountBalance = "890000.00",
                lowStockCount = 3, purchasesInProgress = 2, storefrontPending = 5,
                topProducts = listOf(TopProductRow("Solar Table Fan", 42, "75600.00"), TopProductRow("Mini Quran Lamp", 35, "26250.00")),
            ),
        ),
    )
    val courierBookings = listOf(
        CourierBookingRow(1, "Sample Company", "BDT", 1, 102, "ORD-2026-0102", "Steadfast", "SF-99812", "Karima Begum", "01722000222", "2200.00", "in_transit", "In Transit", "2026-12-07", true),
        CourierBookingRow(1, "Sample Company", "BDT", 2, 103, "ORD-2026-0103", "Pathao", "PT-44109", "Selim Reza", "01733000333", "0.00", "delivered", "Delivered", "2026-12-06", false),
    )
    fun fraudCheck(phone: String) = FraudCheckResponse(
        phone = phone, overallRatio = 87.5,
        couriers = listOf(FraudCourierStat("Steadfast", 6, 5, 1, 83.3), FraudCourierStat("Pathao", 2, 2, 0, 100.0)),
        localOrders = FraudLocalOrders(total = 3, completed = 3, cancelled = 0, returned = 0),
    )
    val courierReturns = listOf(
        CourierReturnRow(1, "Sample Company", 1, "ORD-2026-0094", "SF-88201", "Steadfast", "Phone switched off", "requested", "Requested", "2026-12-06", true),
    )
    fun emailThreads(q: String) = EmailThreadList(
        canSend = true, unreadTotal = 3,
        mailboxes = listOf(
            MailboxOption(1, "Sample Company", 1, "Sales Inbox", "sales@zamzamint.com"),
            MailboxOption(1, "Sample Company", 2, "Accounts", "accounts@zamzamint.com"),
        ),
        items = listOf(
            EmailThreadRow(1, "Sample Company", 1, "Sales Inbox", "Wholesale order of 50 fans", "Please share your wholesale quote...", "Hasan Traders", "hasan@example.com", 1, "2026-12-08T10:00:00+06:00", mailboxId = 1),
            EmailThreadRow(1, "Sample Company", 2, "Accounts", "LC margin paid", "The bank has taken the LC margin for PI-2026-114.", "City Bank", "trade@citybank.example", 2, "2026-12-08T09:10:00+06:00", mailboxId = 2),
            EmailThreadRow(1, "Sample Company", 3, "Sales Inbox", "Courier pickup tomorrow", "Pickup is booked for 10 am.", "Steadfast", "support@steadfast.example", 0, "2026-12-07T17:40:00+06:00", mailboxId = 1),
        ).filter { q.isBlank() || it.subject.contains(q, true) || (it.contactName?.contains(q, true) == true) },
    )
    val emailThread = EmailThreadDetail(
        1, "Sample Company", 1, "Sales Inbox", "Wholesale order of 50 fans", "Hasan Traders", "hasan@example.com", true,
        listOf(EmailMessageRow(1, "in", "Hasan Traders", "hasan@example.com", "Assalamu alaikum, please share wholesale price for 50 solar table fans.", "received", "2026-12-08T10:00:00+06:00")),
    )
    val smsSummary = SmsSummaryResponse(
        sentToday = 18, failedToday = 0,
        logs = listOf(SmsLogRow("Sample Company", 1, "01711000111", "order_placed", "sent", "2026-12-08T11:30:00+06:00")),
        broadcasts = listOf(BroadcastRow("Sample Company", 1, "Winter Offer", "sms", "sent", 120)),
    )
    val resellers = listOf(
        ResellerRow(1, "Sample Company", "BDT", 1, "Sajib Mia", "Sajib Online Mart", "01788000111", "pending", "Pending", 0, "0.00", true, true),
        ResellerRow(1, "Sample Company", "BDT", 2, "Rina Akter", "Rina Gadget Shop", "01788000222", "approved", "Approved", 14, "12000.00", false, true),
    )
    val resellerPayouts = listOf(
        ResellerPayoutRow(1, "Sample Company", "BDT", 1, "Rina Gadget Shop", "01788000222", "3500.00", "bKash", "01788000222 (Personal)", "requested", "Requested", "2026-12-08", true, true),
    )
    fun profile(user: AppUser) = ProfileInfo(
        name = user.name,
        role = user.role,
        isOwner = user.isOwner,
        erpRole = user.erpRole,
        phone = if (user.role == AppRole.Investor) "01700000000" else null,
        email = if (user.role == AppRole.Office) (if (user.isOwner) "ceo@example.com" else "staff@example.com") else null,
    )
}
