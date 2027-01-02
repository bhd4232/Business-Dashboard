package com.zamzamint.ims.data

import com.zamzamint.ims.platform.*

import com.zamzamint.ims.*

import androidx.compose.runtime.getValue
import androidx.compose.runtime.setValue
import com.zamzamint.ims.BuildConfig
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import com.zamzamint.ims.data.net.toMediaType
import kotlinx.serialization.json.JsonObject
import com.zamzamint.ims.data.net.MultipartBody
import com.zamzamint.ims.data.net.RequestBody
import com.zamzamint.ims.data.net.toRequestBody
import com.zamzamint.ims.data.net.HttpException
import com.zamzamint.ims.data.net.IOException
import com.zamzamint.ims.data.net.Response
import com.zamzamint.ims.data.net.ResponseBody
import com.zamzamint.ims.platform.Prefs
import com.zamzamint.ims.platform.SessionStore
import com.zamzamint.ims.platform.TokenCipher
import com.zamzamint.ims.platform.apiBaseUrl
import com.zamzamint.ims.platform.appUserAgent
import com.zamzamint.ims.platform.deviceName as platformDeviceName
import com.zamzamint.ims.platform.pushToken as platformPushToken
import com.zamzamint.ims.platform.randomId
import com.zamzamint.ims.platform.toImageBitmap
import androidx.compose.ui.graphics.ImageBitmap
import com.zamzamint.ims.platform.DecimalZero
import com.zamzamint.ims.platform.IoDispatcher
import com.zamzamint.ims.platform.Strings
import com.zamzamint.ims.platform.format
import com.zamzamint.ims.platform.toBigDecimal
import com.zamzamint.ims.platform.toBigDecimalOrNull
import kotlin.concurrent.Volatile


/** Which workspace an office user is currently viewing (switchable in More Settings). */
enum class OfficeMode { Owner, Staff }

/** Sample preview roles for debug builds only. */
enum class SampleSide { Ceo, Staff, Investor, Manager }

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

/** How long reference data (categories, content kinds) is reused before it is asked for again. */
private const val REFERENCE_TTL_MS: Long = 5 * 60_000L

/**
 * A downloaded paper (PDF, Word, picture …), kept in memory; the screens open, share or save it
 * through the platform (Android: a viewer app; iPhone web: Safari's viewer / share sheet).
 */
class DocFile(val name: String, val bytes: ByteArray, val mime: String) {
    val extension: String get() = name.substringAfterLast('.', "")
}

/** Prefs file and key of the CEO home kept on the phone (Repository.savedCeoHome). */
private const val SAVED_FILE = "screens"
private const val SAVED_CEO_HOME = "ceo_home"

class Repository {
    // The token is stored encrypted with a key kept in the Android Keystore (TokenCipher, TRD.md §3).
    // Android keeps using the same DataStore keys, so an updated phone stays signed in.
    private val keyTokenEncrypted = "token_enc"
    /** Plain token written by builds before 2026-12-07; moved to [keyTokenEncrypted] on the next start. */
    private val keyTokenLegacy = "token"
    private val keyUser = "user"

    @Volatile private var token: String? = null

    // Kept apart from the session: signing out must not make this phone a stranger again.
    private val installId: String = Prefs.get("device", "install_id")
        ?: randomId().also { Prefs.put("device", "install_id", it) }
    @Volatile private var deviceToken: String? = Prefs.get("device", "device_token")

    private val api: ImsApi? = apiBaseUrl().takeIf { it.isNotBlank() }
        ?.let {
            val agent = appUserAgent(BuildConfig.VERSION_NAME)
            ApiFactory.create(it, DeviceIdentity(agent, installId) { deviceToken }) { token }
        }

    private val deviceName = platformDeviceName()

    suspend fun restore(): Session? {
        val prefs = SessionStore.read()
        val u = prefs[keyUser]?.let { runCatching { ApiFactory.json.decodeFromString<AppUser>(it) }.getOrNull() }
        val legacy = prefs[keyTokenLegacy]
        val t = prefs[keyTokenEncrypted]?.let { withContext(IoDispatcher) { TokenCipher.decrypt(it) } } ?: legacy
        if (t == null || u == null) {
            // Nothing saved, or the Keystore key is gone: start from the sign-in screen.
            if (prefs.isNotEmpty()) SessionStore.clear()
            return null
        }
        if (legacy != null) storeToken(t)
        token = t
        return Session(t, u)
    }

    private suspend fun storeToken(plain: String) {
        val sealed = withContext(IoDispatcher) { TokenCipher.encrypt(plain) }
        SessionStore.write(mapOf(keyTokenEncrypted to sealed, keyTokenLegacy to null))
    }

    // ---- Profile (C10) ----
    suspend fun profile(session: Session): ProfileInfo =
        if (session.sample) SampleData.profile(session.user) else call { it.profile() }.profile

    /** C10: the person's own picture, or null when there is none. */
    suspend fun profilePhoto(session: Session): ImageBitmap? {
        if (session.sample) return null
        val bytes = withContext(IoDispatcher) { call { it.profilePhoto() }.use { it.bytes() } }
        return withContext(IoDispatcher) { bytes.toImageBitmap() }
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
        return if (session.sample) SampleData.ceoHome.copy(selectedCompany = company)
        else cached(session, "ceoHome:${company ?: "all"}") {
            call { it.ceoHome(company) }.also { home -> if (company == null) saveCeoHome(session, home) }
        }
    }

    /**
     * The CEO home as last seen on this phone (owner 2026-12-17: the app must open without
     * waiting): shown at once when the app is opened again, then refreshed from the server.
     * One copy, for the person and language it was saved for; removed on sign-out. Kept in the
     * app's own storage (Android backups are off for this app).
     */
    fun savedCeoHome(session: Session): CeoHome? {
        if (session.sample) return null
        val text = Prefs.get(SAVED_FILE, SAVED_CEO_HOME) ?: return null
        val owner = text.substringBefore('\n')
        if (owner != savedOwner(session)) return null
        return runCatching { ApiFactory.json.decodeFromString(CeoHome.serializer(), text.substringAfter('\n')) }.getOrNull()
    }

    private suspend fun saveCeoHome(session: Session, home: CeoHome) {
        val text = savedOwner(session) + "\n" + ApiFactory.json.encodeToString(CeoHome.serializer(), home)
        withContext(IoDispatcher) { runCatching { Prefs.put(SAVED_FILE, SAVED_CEO_HOME, text) } }
    }

    private fun savedOwner(session: Session) = "${session.user.role}:${session.user.id}:${AppLanguage.activeTag}"

    suspend fun investmentCenter(session: Session): InvestmentCenter {
        // Every company together (owner 2026-12-10): no company chips here any more.
        if (!session.sample) return cached(session, "investmentCenter") { call { it.investmentCenter(null) } }
        return SampleData.investmentCenter.copy(runningGroups = 2, runningProjects = 2)
    }

    suspend fun investorHome(session: Session): InvestorHome =
        if (session.sample) SampleData.investorHome else cached(session, "investorHome") { call { it.investorHome() } }

    // ---- ERP Orders & Customers ----
    suspend fun orders(session: Session, status: String?, q: String, filter: OrderFilter? = null): OrderList {
        if (session.sample) return SampleData.orders(status, q)
        val normStatus = status?.takeIf { it.isNotBlank() && it != "all" }
        val normQ = q.trim().ifBlank { null }
        return if (normStatus == null && normQ == null) {
            // A narrowed list (Warehouse → Selling) is kept apart from the full one.
            val key = filter?.let { f -> "orders:${f.companyId}:${f.source}:${f.site}:${f.period}:${f.counted}" } ?: "orders:all"
            cached(session, key) { call { it.orders(null, null, filter) } }
        } else {
            call { it.orders(normStatus, normQ, filter) }
        }
    }

    // ---- Warehouse → Selling (W7, owner 2026-12-24) ----
    suspend fun warehouseSelling(session: Session, companyId: Long, period: String): SellingCenter =
        if (session.sample) SampleData.warehouseSelling(companyId, period)
        else cached(session, "warehouseSelling:$companyId:$period") { call { it.warehouseSelling(companyId, period) } }

    suspend fun warehouseSellingProducts(session: Session, companyId: Long, period: String, q: String, sort: String = "quantity"): SellingProductList =
        if (session.sample) SampleData.warehouseSellingProducts(companyId, period, q, sort)
        else call { it.warehouseSellingProducts(companyId, period, q.trim().ifBlank { null }, sort) }

    suspend fun warehouseSellingProduct(session: Session, companyId: Long, productId: Long, period: String): SellingProductDetail =
        if (session.sample) SampleData.warehouseSellingProduct(companyId, productId, period)
        else call { it.warehouseSellingProduct(companyId, productId, period) }

    suspend fun warehouseSellingDues(session: Session, companyId: Long): SellingDues =
        if (session.sample) SampleData.warehouseSellingDues(companyId)
        else call { it.warehouseSellingDues(companyId) }

    /** The ERP's sales / profit / customer dues report as PDF or Excel, for the days picked. */
    suspend fun downloadSellingReport(session: Session, companyId: Long, type: String, period: String, format: String): DocFile =
        savePdfResponse(session, "$type-report.$format") { it.warehouseSellingReport(companyId, type, period, format) }

    suspend fun orderCreateOptions(session: Session, companyId: Long?, q: String): OrderCreateOptions =
        if (session.sample) SampleData.orderCreateOptions(q)
        else call { it.orderCreateOptions(companyId, q.trim().ifBlank { null }) }

    suspend fun createOrder(session: Session, company: Long, body: CreateOrderRequest): OrderDetail {
        if (session.sample) throw AppException(AppError.NoServer)
        return call { it.createOrder(company, body) }
    }

    // ---- Quick sale & quotation (Staff home "+", owner 2026-12-27) ----

    suspend fun quoteCreateOptions(session: Session, companyId: Long?, q: String): QuoteCreateOptions =
        if (session.sample) SampleData.quoteCreateOptions(q)
        else call { it.quoteCreateOptions(companyId, q.trim().ifBlank { null }) }

    suspend fun convertQuotation(session: Session, company: Long, id: Long): QuoteDetail =
        if (session.sample) sampleRefused() else call { it.convertQuotation(company, id) }

    suspend fun order(session: Session, company: Long, id: Long): OrderDetail =
        if (session.sample) SampleData.orderDetail else call { it.order(company, id) }

    suspend fun downloadOrderPdf(session: Session, company: Long, id: Long, orderNumber: String): DocFile {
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
        return DocFile("order-$safe.pdf", body.bytes(), "application/pdf")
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

    suspend fun customers(session: Session, q: String, companyId: Long? = null): List<CustomerRow> =
        if (session.sample) SampleData.customers.filter { q.isBlank() || it.name.contains(q, true) || (it.phone?.contains(q, true) == true) }
        else call { it.customers(q.trim().ifBlank { null }, companyId) }.items

    suspend fun customer(session: Session, company: Long, id: Long): CustomerDetail =
        if (session.sample) SampleData.customerDetail else call { it.customer(company, id) }

    suspend fun recordCustomerPayment(session: Session, company: Long, id: Long, body: CustomerPaymentRequest): CustomerDetail {
        if (session.sample) throw AppException(AppError.NoServer)
        return call { it.recordCustomerPayment(company, id, body) }
    }

    // ---- ERP Inventory, Purchases & Suppliers ----
    suspend fun inventoryStock(session: Session, warehouseId: Long?, lowOnly: Boolean, q: String, companyId: Long? = null, categoryId: Long? = null): StockList =
        if (session.sample) SampleData.stockList(lowOnly, q)
        else call { it.inventoryStock(warehouseId, if (lowOnly) 1 else null, q.trim().ifBlank { null }, companyId, categoryId) }

    suspend fun adjustStock(session: Session, company: Long, body: AdjustStockRequest): String? =
        sampleGuard(session) { call { it.adjustStock(company, body) }.message }

    suspend fun transferStock(session: Session, company: Long, body: TransferStockRequest): String? =
        sampleGuard(session) { call { it.transferStock(company, body) }.message }

    suspend fun purchases(session: Session, inTransitOnly: Boolean, q: String): List<PurchaseRow> =
        if (session.sample) SampleData.purchases.filter { (!inTransitOnly || it.inTransit) && (q.isBlank() || it.purchaseNumber.contains(q, true) || it.supplierName.contains(q, true)) }
        else call { it.purchases(if (inTransitOnly) 1 else null, q.trim().ifBlank { null }) }.items

    suspend fun purchase(session: Session, company: Long, id: Long): PurchaseDetail =
        if (session.sample) SampleData.purchaseDetail else call { it.purchase(company, id) }

    suspend fun advancePurchase(session: Session, company: Long, id: Long, status: String, note: String?, date: String? = null, withoutBankCopy: Boolean = false): PurchaseDetail {
        if (session.sample) throw AppException(AppError.NoServer)
        return call { it.advancePurchase(company, id, AdvancePurchaseRequest(status, note?.trim()?.ifBlank { null }, date, true.takeIf { withoutBankCopy })) }
    }

    /** Corrects the day and note of a step already done (owner 2026-12-26). */
    suspend fun correctPurchaseStep(session: Session, company: Long, id: Long, step: String, date: String, note: String?): PurchaseDetail {
        if (session.sample) throw AppException(AppError.NoServer)
        return call { it.correctPurchaseStep(company, id, AdvancePurchaseRequest(step, note?.trim()?.ifBlank { null }, date)) }
    }

    suspend fun suppliers(session: Session, q: String): List<SupplierRow> =
        if (session.sample) SampleData.suppliers.filter { q.isBlank() || it.name.contains(q, true) || (it.phone?.contains(q, true) == true) }
        else call { it.suppliers(q.trim().ifBlank { null }) }.items

    // ---- ERP Products ----
    suspend fun products(session: Session, q: String, status: String?, lowOnly: Boolean, company: Long? = null, category: Long? = null): ProductList =
        if (session.sample) SampleData.products(q, status, lowOnly, company, category)
        else call { it.products(q.trim().ifBlank { null }, status?.takeIf { it.isNotBlank() && it != "all" }, if (lowOnly) 1 else null, company?.takeIf { c -> c > 0 }, category?.takeIf { c -> c > 0 }) }
            // A server from before 2026-12-13 does not know ?company=: keep the picked website's rows here too.
            .let { l -> if (company == null || company <= 0) l else l.copy(items = l.items.filter { r -> r.companyId == company }) }

    // Reference data every list and form asks for: kept for a few minutes (any change the person
    // makes clears it at once through AppCache.markStale), so opening a form is one call fewer.
    suspend fun productCategories(session: Session): ProductCategoriesResponse =
        if (session.sample) SampleData.productCategories else cached(session, "productCategories", REFERENCE_TTL_MS) { call { it.productCategories() } }

    suspend fun product(session: Session, company: Long, id: Long): ProductDetail =
        if (session.sample) SampleData.productDetail else call { it.product(company, id) }

    suspend fun stockCard(session: Session, company: Long, id: Long, warehouseId: Long?): StockCard =
        if (session.sample) SampleData.stockCard(warehouseId) else call { it.stockCard(company, id, warehouseId) }

    suspend fun createProduct(session: Session, company: Long, form: NewProductForm): ProductDetail {
        if (session.sample) throw AppException(AppError.NoServer)
        val text = "text/plain".toMediaType()
        val fields = buildMap<String, RequestBody> {
            put("name", form.name.trim().toRequestBody(text))
            if (form.nameBn.isNotBlank()) put("name_bn", form.nameBn.trim().toRequestBody(text))
            if (form.sku.isNotBlank()) put("sku", form.sku.trim().toRequestBody(text))
            form.categoryId?.let { put("category_id", it.toString().toRequestBody(text)) }
            // Left out when the form did not ask for it (no "See product cost price" permission).
            if (form.costPrice.isNotBlank()) put("cost_price", form.costPrice.trim().toRequestBody(text))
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
        if (session.sample) SampleData.salesReport(period)
        else cached(session, "salesReport:$period") { call { it.salesReport(period) } }

    suspend fun website(session: Session): WebsiteResponse =
        if (session.sample) SampleData.website else call { it.website() }

    // ---- Website-admin move step 4: website staff work and website content ----
    // Sample mode shows empty pages (and a few example leads); every change needs the server.
    private fun noSample(session: Session) {
        if (session.sample) throw AppException(AppError.NoServer)
    }

    suspend fun webLeads(session: Session, filter: String?, q: String, company: Long? = null): WebLeadList =
        if (session.sample) SampleData.webLeads(company)
        else call { it.webLeads(filter?.takeIf { f -> f.isNotBlank() }, q.trim().ifBlank { null }, company?.takeIf { c -> c > 0 }) }
            .let { l -> if (company == null || company <= 0) l else l.copy(items = l.items.filter { r -> r.companyId == company }) }

    suspend fun webLead(session: Session, company: Long, id: Long): WebLeadDetail {
        noSample(session)
        return call { it.webLead(company, id) }.lead
    }

    suspend fun webLeadContact(session: Session, company: Long, id: Long, body: WebContactRequest): OkMessage {
        noSample(session); return call { it.webLeadContact(company, id, body) }
    }

    suspend fun webLeadFollowUp(session: Session, company: Long, id: Long, date: String?): OkMessage {
        noSample(session); return call { it.webLeadFollowUp(company, id, WebFollowUpRequest(date?.takeIf { d -> d.isNotBlank() })) }
    }

    suspend fun webLeadStatus(session: Session, company: Long, id: Long, status: String): OkMessage {
        noSample(session); return call { it.webLeadStatus(company, id, WebStatusRequest(status)) }
    }

    suspend fun webForms(session: Session, status: String?, company: Long? = null): WebFormList =
        if (session.sample) WebFormList() else call { it.webForms(status?.takeIf { st -> st.isNotBlank() }, company?.takeIf { c -> c > 0 }) }

    suspend fun webFormStatus(session: Session, company: Long, id: Long, status: String, note: String?): OkMessage {
        noSample(session); return call { it.webFormStatus(company, id, WebStatusRequest(status, note?.trim()?.ifBlank { null })) }
    }

    suspend fun webFormConvert(session: Session, company: Long, id: Long): OkMessage {
        noSample(session); return call { it.webFormConvert(company, id) }
    }

    suspend fun webStock(session: Session, company: Long? = null): WebStockResponse =
        if (session.sample) WebStockResponse() else call { it.webStock(company?.takeIf { c -> c > 0 }) }

    suspend fun webStockRecord(session: Session, company: Long, body: WebStockRequest): OkMessage {
        noSample(session); return call { it.webStockRecord(company, body) }
    }

    suspend fun webComments(session: Session, status: String?, company: Long? = null): WebCommentList =
        if (session.sample) WebCommentList() else call { it.webComments(status?.takeIf { st -> st.isNotBlank() }, company?.takeIf { c -> c > 0 }) }

    suspend fun webCommentStatus(session: Session, company: Long, id: Long, status: String): OkMessage {
        noSample(session); return call { it.webCommentStatus(company, id, WebStatusRequest(status)) }
    }

    suspend fun webContentTypes(session: Session): WebContentTypes =
        if (session.sample) WebContentTypes() else cached(session, "webContentTypes", REFERENCE_TTL_MS) { call { it.webContentTypes() } }

    suspend fun webContent(session: Session, type: String, q: String, company: Long? = null): WebContentList =
        if (session.sample) SampleData.webContent(type, company)
        else call { it.webContent(type, q.trim().ifBlank { null }, company?.takeIf { c -> c > 0 }) }
            .let { l -> if (company == null || company <= 0) l else l.copy(items = l.items.filter { r -> r["company_id"]?.toString() == company.toString() }) }

    suspend fun webContentItem(session: Session, type: String, company: Long, id: Long): WebContentItemResponse {
        noSample(session); return call { it.webContentItem(type, company, id) }
    }

    suspend fun webContentSave(session: Session, type: String, company: Long, id: Long?, body: JsonObject): WebContentItemResponse {
        noSample(session)
        return call { if (id == null) it.webContentCreate(type, company, body) else it.webContentUpdate(type, company, id, body) }
    }

    suspend fun webContentPicture(session: Session, type: String, company: Long, id: Long, field: String, photo: Photo?): WebContentItemResponse {
        noSample(session)
        val text = "text/plain".toMediaType()
        val fields = buildMap<String, RequestBody> {
            put("field", field.toRequestBody(text))
            if (photo == null) put("remove", "1".toRequestBody(text))
        }
        val part = photo?.let { p -> MultipartBody.Part.createFormData("picture", "picture.jpg", p.bytes.toRequestBody(p.type.toMediaType())) }
        return call { it.webContentPicture(type, company, id, fields, part) }
    }

    suspend fun webInlinePicture(session: Session, type: String, company: Long, id: Long, photo: Photo): WebInlinePicture {
        noSample(session)
        val part = MultipartBody.Part.createFormData("picture", "picture.jpg", photo.bytes.toRequestBody(photo.type.toMediaType()))
        return call { it.webInlinePicture(type, company, id, part) }
    }

    suspend fun webProduct(session: Session, company: Long, id: Long): WebProduct {
        noSample(session); return call { it.webProduct(company, id) }
    }

    suspend fun webProductSave(session: Session, company: Long, id: Long, body: JsonObject): WebProduct {
        noSample(session); return call { it.webProductUpdate(company, id, body) }
    }

    /** Adds a gallery picture, or removes the one at [remove] (its stored path). */
    suspend fun webProductGallery(session: Session, company: Long, id: Long, photo: Photo?, remove: String? = null): WebProduct {
        noSample(session)
        val text = "text/plain".toMediaType()
        val fields = buildMap<String, RequestBody> { if (remove != null) put("remove", remove.toRequestBody(text)) }
        val part = photo?.let { p -> MultipartBody.Part.createFormData("picture", "picture.jpg", p.bytes.toRequestBody(p.type.toMediaType())) }
        return call { it.webProductGallery(company, id, fields, part) }
    }

    suspend fun webContentDelete(session: Session, type: String, company: Long, id: Long, confirm: String): OkMessage {
        noSample(session); return call { it.webContentDelete(type, company, id, WebConfirmRequest(confirm)) }
    }

    suspend fun webSettings(session: Session, company: Long): WebSettingsResponse {
        noSample(session); return call { it.webSettings(company) }
    }

    suspend fun webSettingsSave(session: Session, company: Long, body: JsonObject): WebSettingsResponse {
        noSample(session); return call { it.webSettingsUpdate(company, body) }
    }

    suspend fun webSheets(session: Session, company: Long? = null): WebSheetList =
        if (session.sample) WebSheetList() else call { it.webSheets(company?.takeIf { c -> c > 0 }) }

    suspend fun webSheet(session: Session, company: Long, id: Long): WebSheet {
        noSample(session); return call { it.webSheet(company, id) }.sheet
    }

    suspend fun webSheetCreate(session: Session, company: Long, body: WebNewSheetRequest): WebSheet {
        noSample(session); return call { it.webSheetCreate(company, body) }.sheet
    }

    suspend fun webSheetSave(session: Session, company: Long, id: Long, body: JsonObject): WebSheet {
        noSample(session); return call { it.webSheetUpdate(company, id, body) }.sheet
    }

    suspend fun webSheetDelete(session: Session, company: Long, id: Long, confirm: String): OkMessage {
        noSample(session); return call { it.webSheetDelete(company, id, WebConfirmRequest(confirm)) }
    }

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

    private fun textPart(v: String) = v.toRequestBody("text/plain".toMediaType())
    private fun fileParts(files: List<MailFile>) = files.map { f ->
        MultipartBody.Part.createFormData("attachments[]", f.name, f.bytes.toRequestBody(f.mime.ifBlank { "application/octet-stream" }.toMediaType()))
    }

    /** A new e-mail written as rich text ([html]), with files (owner 2026-12-10). */
    suspend fun composeEmailRich(session: Session, company: Long, mailboxId: Long, to: String, subject: String, html: String, files: List<MailFile>): String? =
        sampleGuard(session) {
            val fields = mapOf("mailbox_id" to textPart(mailboxId.toString()), "to" to textPart(to.trim()), "subject" to textPart(subject.trim()), "body_html" to textPart(html))
            call { it.composeEmailRich(company, fields, fileParts(files)) }.message
        }

    suspend fun replyEmailRich(session: Session, company: Long, id: Long, html: String, files: List<MailFile>): String? =
        sampleGuard(session) { call { it.replyEmailRich(company, id, mapOf("body_html" to textPart(html)), fileParts(files)) }.message }

    suspend fun setMailboxNotify(session: Session, company: Long, id: Long, on: Boolean): String? =
        sampleGuard(session) { call { it.setMailboxNotify(company, id, MailboxNotifyRequest(on)) }.message }

    /** Downloads one file of an e-mail into the app's private cache, to open with a viewer on the phone. */
    suspend fun downloadEmailAttachment(session: Session, company: Long, file: EmailAttachmentRow): DocFile {
        if (session.sample) throw AppException(AppError.NoServer)
        val response = call { it.emailAttachment(company, file.id) }
        if (!response.isSuccessful) throw AppException(if (response.code() == 401) AppError.SignedOut else AppError.Server(response.code()))
        val body = response.body() ?: throw AppException(AppError.Server(response.code()))
        val name = "${file.id}-" + file.filename.ifBlank { "file" }.replace(Regex("[^A-Za-z0-9._-]"), "_")
        return DocFile(name, body.bytes(), com.zamzamint.ims.platform.mimeFor(name))
    }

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
        return withContext(IoDispatcher) { body.use { it.bytes() } }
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

    /** "Keep the profit in the group" (owner 2026-12-15): all of it ([amount] null) or the amount typed. */
    suspend fun keepProfit(session: Session, company: Long, id: Long, payout: Long, amount: String?): String? =
        sampleGuard(session) { call { it.payoutKeep(company, id, payout, KeepProfitRequest(full = amount == null, amount = amount)) }.message }

    /** The account form (owner 2026-12-15): saves the report and makes or changes the project's account. */
    suspend fun saveAccount(session: Session, company: Long, id: Long, input: ProfitReportInput, settledOn: String): AccountReply {
        if (session.sample) throw AppException(AppError.Refused(Strings.get(com.zamzamint.ims.Res.string.sample_no_change)))
        return call { it.saveAccount(company, id, ShareWithReportRequest(settledOn, input.machineName, input.purchaseItems, input.sellingAmount, input.localItems)) }
    }

    // Settling a finished project from the phone (owner 2026-12-11): the web's report, share and settle-many steps.
    suspend fun finishedProjects(session: Session): FinishedProjects =
        if (session.sample) SampleData.finishedProjects else call { it.finishedProjects() }

    suspend fun profitReport(session: Session, company: Long, id: Long): ProfitReportDetail =
        if (session.sample) SampleData.profitReport(id) else call { it.profitReport(company, id) }

    /** The server's figures for a report still being typed; nothing is saved. */
    suspend fun previewProfitReport(session: Session, company: Long, id: Long, input: ProfitReportInput): ReportFigures =
        if (session.sample) SampleData.reportFigures else call { it.previewProfitReport(company, id, input) }.figures

    /** The server's figures and each investor's line for a report still being typed (the confirm page); nothing is saved. */
    suspend fun previewProfitReportFull(session: Session, company: Long, id: Long, input: ProfitReportInput): FiguresReply =
        if (session.sample) FiguresReply(figures = SampleData.reportFigures, lines = SampleData.profitReport(id).lines)
        else call { it.previewProfitReport(company, id, input) }

    /** Confirm page: save the corrected report and share the profit from it, in one step. */
    suspend fun shareProfitWithReport(session: Session, company: Long, id: Long, input: ProfitReportInput, settledOn: String): ShareReply {
        if (session.sample) throw AppException(AppError.Refused(Strings.get(com.zamzamint.ims.Res.string.sample_no_change)))
        return call { it.shareProfitWithReport(company, id, ShareWithReportRequest(settledOn, input.machineName, input.purchaseItems, input.sellingAmount, input.localItems)) }
    }

    /** Confirm page of a draft settlement: save the corrected report, work the draft out again from it and confirm. */
    suspend fun confirmDraftWithReport(session: Session, company: Long, settlement: Long, input: ProfitReportInput): ShareReply {
        if (session.sample) throw AppException(AppError.Refused(Strings.get(com.zamzamint.ims.Res.string.sample_no_change)))
        return call { it.confirmDraftWithReport(company, settlement, input) }
    }

    suspend fun saveProfitReport(session: Session, company: Long, id: Long, input: ProfitReportInput): String? =
        sampleGuard(session) { call { it.saveProfitReport(company, id, input) }.message }

    suspend fun shareProfit(session: Session, company: Long, id: Long, settledOn: String): ShareReply {
        if (session.sample) throw AppException(AppError.Refused(Strings.get(com.zamzamint.ims.Res.string.sample_no_change)))
        return call { it.shareProfit(company, id, ShareRequest(settledOn)) }
    }

    suspend fun settleMany(session: Session, company: Long, ids: List<Long>, confirm: Boolean): String? =
        sampleGuard(session) { call { it.settleMany(company, SettleManyRequest(ids, confirm)) }.message }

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

    /** One update with every photo (owner 2026-12-17: "view it"). */
    suspend fun update(session: Session, row: UpdateRow): UpdateRow =
        if (session.sample) row.copy(writtenBy = "Sample CEO") else call { it.update(row.companyId, row.id) }

    /** Deletes an update (to Trash); [title] is typed to confirm. */
    suspend fun trashUpdate(session: Session, row: UpdateRow, title: String): String? =
        sampleGuard(session) { call { it.trashUpdate(row.companyId, row.id, UpdateTrashRequest(title)) }.message }

    /** An update's photo, fetched with the sign-in like a feed picture. */
    suspend fun updatePhoto(session: Session, url: String): ByteArray = feedImage(session, url)

    suspend fun feed(session: Session): FeedList =
        if (session.sample) SampleData.feed else call { it.feed() }

    /** One post with its comments and their writers (owner 2026-12-17). */
    suspend fun feedPost(session: Session, company: Long, id: Long): FeedPostDetail =
        if (session.sample) SampleData.feedPost(id) else call { it.feedPost(company, id) }

    suspend fun hideFeedComment(session: Session, company: Long, comment: Long): String? =
        sampleGuard(session) { call { it.hideFeedComment(company, comment) }.message }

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

    suspend fun invite(session: Session, company: Long, contact: String, name: String, place: String): InviteMade {
        if (session.sample) throw AppException(AppError.Refused(Strings.get(com.zamzamint.ims.Res.string.sample_no_change)))
        return call { it.invite(company, InviteRequest(contact.trim(), name.trim().ifBlank { null }, place)) }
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
        if (session.sample) throw AppException(AppError.Refused(Strings.get(com.zamzamint.ims.Res.string.sample_no_change)))
        return block()
    }

    suspend fun notifications(session: Session): List<NotificationRow> = when {
        // An investor never sees the office's list, not even in Sample mode (INV-003).
        session.sample && session.user.role == AppRole.Office -> SampleData.notifications
        session.sample -> SampleData.investorNotifications
        session.user.role == AppRole.Office -> cached(session, "notifications:office") { call { it.officeNotifications() }.items }
        else -> cached(session, "notifications:investor") { call { it.investorNotifications() }.items }
    }

    /** Marks an office notification read (CEO-030). Sample mode keeps it on the phone only. */
    suspend fun readNotification(session: Session, id: String) {
        if (session.sample || session.user.role != AppRole.Office) return
        call { it.readNotification(id) }
    }

    /** Marks every office notification read (CEO-030). */
    suspend fun readAllNotifications(session: Session) {
        if (session.sample || session.user.role != AppRole.Office) return
        call { it.readAllNotifications() }
    }

    // ---- Investor ----
    suspend fun myProjects(session: Session): List<MyProject> =
        if (session.sample) SampleData.myProjects else call { it.myProjects() }.items

    suspend fun myProject(session: Session, company: Long, id: Long): MyProjectDetail =
        if (session.sample) SampleData.myProjectDetail(id) else call { it.myProject(company, id) }

    suspend fun payouts(session: Session): List<PayoutRow> =
        if (session.sample) SampleData.payouts else cached(session, "payouts") { call { it.payouts() }.items }

    suspend fun statement(session: Session): List<StatementLine> =
        if (session.sample) SampleData.statement else cached(session, "statement") { call { it.statement() }.items }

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
        if (session.sample) SampleData.myAccount else cached(session, "myAccount") { call { it.myAccount() } }

    suspend fun addPaymentAccount(session: Session, body: NewPaymentAccount): String? =
        sampleGuard(session) { call { it.addPaymentAccount(body) }.message }

    // I11 KYC and I6 Agreements
    suspend fun myKyc(session: Session): KycList =
        if (session.sample) SampleData.myKyc else cached(session, "myKyc") { call { it.myKyc() } }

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
        if (session.sample) SampleData.myAgreements else cached(session, "myAgreements") { call { it.myAgreements() } }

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
        return withContext(IoDispatcher) { body.use { it.bytes() } }
    }

    // ---- Office: add an investor, investment papers ----
    suspend fun newInvestorOptions(session: Session): List<Choice> = manageOptions(session).companies

    /** Companies, durations, statuses and the web's default profit split for the office's "add" forms. */
    suspend fun manageOptions(session: Session): CompanyChoices =
        if (session.sample) SampleData.manageOptions else call { it.newInvestorOptions() }

    /** Puts an investor in a group or project with the money (owner 2026-12-17). */
    suspend fun placeInvestor(session: Session, company: Long, id: Long, money: PlaceMoney): String? =
        sampleGuard(session) { call { it.placeInvestor(company, id, money) }.message }

    suspend fun saveNominees(session: Session, company: Long, id: Long, nominees: List<NomineeInput>): String? =
        sampleGuard(session) { call { it.saveNominees(company, id, NomineesRequest(nominees)) }.message }

    suspend fun addProject(session: Session, company: Long, project: NewProject): String? =
        sampleGuard(session) { call { it.addProject(company, project) }.message }

    /** Moves a project made by mistake or for testing to Trash; [name] is typed to confirm. */
    suspend fun trashProject(session: Session, company: Long, id: Long, name: String): String? =
        sampleGuard(session) { call { it.trashProject(company, id, TrashRequest(name)) }.message }

    suspend fun addInvestor(session: Session, form: NewInvestor): String? = sampleGuard(session) {
        val text = "text/plain".toMediaType()
        val fields = buildMap<String, RequestBody> {
            fun add(key: String, value: String) { if (value.isNotBlank()) put(key, value.trim().toRequestBody(text)) }
            add("investor_type", if (form.isCompany) "company" else "individual")
            add("name", form.name)
            add("phone", form.phone)
            add("whatsapp_number", form.whatsappNumber)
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
                form.nomineeNidLabels.forEachIndexed { i, label -> put("nominee_nid_labels[$i]", label.toRequestBody(text)) }
            }
            form.place?.let { p ->
                add("place", p.place)
                add("amount", p.amount)
                add("invested_at", p.investedAt)
                add("payment_method", p.paymentMethod)
                add("payment_reference", p.paymentReference.orEmpty())
                add("pending", if (p.pending) "1" else "0")
            }
        }
        val parts = if (form.isCompany) {
            photoParts("trade_licence_files[]", form.tradeLicencePictures) + photoParts("tin_files[]", form.tinPictures) + photoParts("representative_nid_files[]", form.representativeNidPictures)
        } else {
            photoParts("nid_files[]", form.nidPictures) + photoParts("nominee_nid_files[]", form.nomineeNidPictures)
        }
        call { it.addInvestor(form.companyId, fields, parts) }.message
    }

    suspend fun officeDocuments(session: Session): List<DocumentRow> =
        if (session.sample) SampleData.officeDocuments else call { it.officeDocuments() }.items

    suspend fun downloadOfficeDocument(session: Session, doc: DocumentRow): DocFile = downloadDocument(session, doc, office = true)

    // ---- Warehouse (W1–W6) ----
    // ---- Quotations (Noor Solar, NOOR-SOLAR-PORTAL-PLAN.md). Sample mode reads sample rows and saves nothing.
    suspend fun portalQuotations(session: Session, companyId: Long?, status: String, priceType: String, q: String): PortalQuoteList =
        if (session.sample) SampleData.portalQuotations(status.takeIf { it != "all" }, priceType.takeIf { it != "all" }, q.trim())
        else call { it.portalQuotations(companyId, status.takeIf { s -> s != "all" }, priceType.takeIf { p -> p != "all" }, q.trim().ifBlank { null }) }

    suspend fun quotationOptions(session: Session, companyId: Long?, q: String = ""): QuoteOptions =
        if (session.sample) SampleData.quoteOptions else call { it.quotationOptions(companyId, q.trim().ifBlank { null }) }

    suspend fun quotationCustomers(session: Session, companyId: Long, q: String): List<QuoteCustomer> =
        if (session.sample) listOf(QuoteCustomer(1, "Sample Customer", "01700000000", address = "Sample Road, Dhaka"))
        else call { it.quotationCustomers(companyId, q.trim().ifBlank { null }) }.items

    suspend fun quotationPrice(session: Session, companyId: Long, product: Long, variant: Long?, quantity: Int, priceType: String): String =
        if (session.sample) (if (priceType == "wholesale" && quantity >= 10) "13000.00" else "14500.00")
        else call { it.quotationPrice(companyId, product, variant, quantity, priceType) }.unitPrice

    suspend fun saveQuotation(session: Session, companyId: Long, id: Long?, body: QuoteBody): PortalQuoteDetail =
        if (session.sample) sampleRefused()
        else if (id == null) call { it.quotationStore(companyId, body) }.quotation
        else call { it.quotationUpdate(companyId, id, body) }.quotation

    suspend fun portalQuotation(session: Session, companyId: Long, id: Long): PortalQuoteDetail =
        if (session.sample) SampleData.sampleQuote else call { it.portalQuotation(companyId, id) }.quotation

    suspend fun setQuotationStatus(session: Session, companyId: Long, id: Long, status: String): PortalQuoteDetail =
        if (session.sample) sampleRefused() else call { it.quotationStatus(companyId, id, QuoteStatusBody(status)) }.quotation

    suspend fun downloadPortalQuotationPdf(session: Session, companyId: Long, id: Long, number: String): DocFile =
        savePdfResponse(session, "Quotation-${number.ifBlank { id.toString() }}.pdf") { it.portalQuotationPdf(companyId, id) }

    // ---- Manager portal (MANAGER-PORTAL-PLAN.md) ----
    suspend fun tradeHome(session: Session, companyId: Long? = null): TradeHome =
        if (session.sample) SampleData.tradeHome(companyId)
        else cached(session, "tradeHome:${companyId ?: "default"}") { call { it.tradeHome(companyId) } }

    // ---- Manager portal M2: Sales (challans), Dues, Stock. Sample mode reads sample lists and changes nothing.

    suspend fun tradeChallans(session: Session, companyId: Long?, status: String, withDue: Boolean, q: String, page: Int): TradeChallanList =
        if (session.sample) SampleData.tradeChallans(companyId, status, withDue, q)
        else call { it.tradeChallans(companyId, status.takeIf { s -> s != "all" }, if (withDue) 1 else null, q.trim().ifBlank { null }, page) }

    suspend fun tradeChallanForm(session: Session, companyId: Long?): TradeChallanForm =
        if (session.sample) SampleData.tradeChallanForm(companyId) else call { it.tradeChallanForm(companyId) }

    suspend fun tradeChallanPreview(session: Session, companyId: Long, body: TradeChallanBody): TradeChallanPreview =
        if (session.sample) TradeChallanPreview() else call { it.tradeChallanPreview(companyId, body) }

    suspend fun saveTradeChallan(session: Session, companyId: Long, body: TradeChallanBody): TradeChallanResponse =
        if (session.sample) sampleRefused() else call { it.tradeChallanStore(companyId, body) }

    suspend fun tradeChallan(session: Session, companyId: Long, id: Long): TradeChallan =
        if (session.sample) SampleData.tradeChallan(companyId, id) else call { it.tradeChallan(companyId, id) }.challan

    suspend fun receiveOnTradeChallan(session: Session, companyId: Long, id: Long, body: TradeReceiveBody): TradeChallanResponse =
        if (session.sample) sampleRefused() else call { it.tradeChallanReceive(companyId, id, body) }

    suspend fun setTradeChallanSerials(session: Session, companyId: Long, id: Long, serials: List<Long>): TradeChallanResponse =
        if (session.sample) sampleRefused() else call { it.tradeChallanSerials(companyId, id, TradeSerialsBody(serials)) }

    suspend fun cancelTradeChallan(session: Session, companyId: Long, id: Long, reason: String): TradeChallanResponse =
        if (session.sample) sampleRefused() else call { it.tradeChallanCancel(companyId, id, TradeCancelBody(reason.trim())) }

    suspend fun downloadTradeChallanPdf(session: Session, companyId: Long, id: Long, number: String): DocFile =
        savePdfResponse(session, "delivery-challan-${number.ifBlank { id.toString() }}.pdf") { it.tradeChallanPdf(companyId, id) }

    suspend fun tradeDues(session: Session, companyId: Long?, q: String, page: Int): TradeDueList =
        if (session.sample) SampleData.tradeDues(companyId, q) else call { it.tradeDues(companyId, q.trim().ifBlank { null }, page) }

    suspend fun tradeDueOptions(session: Session, companyId: Long, customerId: Long): TradeDueOptions =
        if (session.sample) SampleData.tradeDueOptions(customerId) else call { it.tradeDueOptions(companyId, customerId) }

    suspend fun receiveTradeDue(session: Session, companyId: Long, customerId: Long, body: TradeReceiveBody): TradeDueReceived =
        if (session.sample) sampleRefused() else call { it.tradeDueReceive(companyId, customerId, body) }

    suspend fun tradeStock(session: Session, companyId: Long?, low: Boolean, q: String, page: Int): TradeStockList =
        if (session.sample) SampleData.tradeStock(companyId, low, q) else call { it.tradeStock(companyId, if (low) 1 else null, q.trim().ifBlank { null }, page) }

    suspend fun saveTradeItem(session: Session, companyId: Long, id: Long?, body: TradeItemBody): TradeStockSaved =
        if (session.sample) sampleRefused()
        else call { if (id == null) it.tradeStockStore(companyId, body) else it.tradeStockUpdate(companyId, id, body) }

    suspend fun correctTradeStock(session: Session, companyId: Long, id: Long, body: TradeCorrectBody): TradeStockSaved =
        if (session.sample) sampleRefused() else call { it.tradeStockCorrect(companyId, id, body) }

    // ---- Manager portal M3: Imports, LC files, Landed cost, Serial numbers. Sample mode reads the
    // Warehouse sample lists and changes nothing. A detail answer is the shared Warehouse payload plus
    // the Trade page's extras, both read from the same JSON.

    private fun tradeImportOf(obj: kotlinx.serialization.json.JsonObject) =
        TradeImport(ApiFactory.json.decodeFromJsonElement(WarehouseImportDetail.serializer(), obj), ApiFactory.json.decodeFromJsonElement(TradeImportExtra.serializer(), obj))

    private fun tradeLcOf(obj: kotlinx.serialization.json.JsonObject) =
        TradeLc(ApiFactory.json.decodeFromJsonElement(WarehouseLcDetail.serializer(), obj), ApiFactory.json.decodeFromJsonElement(TradeLcExtra.serializer(), obj))

    private fun tradeLandedOf(obj: kotlinx.serialization.json.JsonObject) =
        TradeLandedCost(ApiFactory.json.decodeFromJsonElement(WarehouseLandedCost.serializer(), obj), ApiFactory.json.decodeFromJsonElement(TradeLandedExtra.serializer(), obj))

    private fun filePart(filename: String, mime: String, bytes: ByteArray, fallback: String) =
        MultipartBody.Part.createFormData("file", filename.ifBlank { fallback }, bytes.toRequestBody(mime.ifBlank { "application/pdf" }.toMediaType()))

    private fun optionalTextPart(text: String?) = text?.trim()?.takeIf { it.isNotBlank() }?.toRequestBody("text/plain".toMediaType())

    suspend fun tradeImports(session: Session, companyId: Long?, filter: String, q: String, page: Int): TradeImportList =
        if (session.sample) SampleData.tradeImports(companyId, filter, q)
        else call { it.tradeImports(companyId, filter.takeIf { f -> f != "all" }, q.trim().ifBlank { null }, page) }

    suspend fun tradeGoodsInForm(session: Session, companyId: Long?): TradeGoodsInForm =
        if (session.sample) SampleData.tradeGoodsInForm(companyId) else call { it.tradeGoodsInForm(companyId) }

    suspend fun saveTradeGoodsIn(session: Session, companyId: Long, body: TradeGoodsInBody): TradeImport =
        if (session.sample) sampleRefused() else tradeImportOf(call { it.tradeGoodsInStore(companyId, body) })

    suspend fun addTradeSupplier(session: Session, companyId: Long, name: String): TradeSupplierAdded =
        if (session.sample) sampleRefused() else call { it.tradeSupplierStore(companyId, TradeNameBody(name.trim())) }

    suspend fun tradeImport(session: Session, companyId: Long, id: Long): TradeImport =
        if (session.sample) TradeImport(SampleData.warehouseImportDetail(id), TradeImportExtra())
        else tradeImportOf(call { it.tradeImport(companyId, id) })

    suspend fun advanceTradeImport(session: Session, companyId: Long, id: Long, status: String, note: String?, date: String? = null, withoutBankCopy: Boolean = false): TradeImport =
        if (session.sample) sampleRefused()
        else tradeImportOf(call { it.tradeImportAdvance(companyId, id, AdvancePurchaseRequest(status, note?.trim()?.takeIf { n -> n.isNotBlank() }, date, true.takeIf { withoutBankCopy })) })

    suspend fun correctTradeImportStep(session: Session, companyId: Long, id: Long, step: String, date: String, note: String?): TradeImport =
        if (session.sample) sampleRefused()
        else tradeImportOf(call { it.tradeImportStepDate(companyId, id, AdvancePurchaseRequest(step, note?.trim()?.takeIf { n -> n.isNotBlank() }, date)) })

    suspend fun tradeImportArrived(session: Session, companyId: Long, id: Long): TradeImport =
        if (session.sample) sampleRefused() else tradeImportOf(call { it.tradeImportArrived(companyId, id) })

    suspend fun tradeImportLogistics(session: Session, companyId: Long, id: Long, body: UpdateImportLogisticsRequest): TradeImport =
        if (session.sample) sampleRefused() else tradeImportOf(call { it.tradeImportLogistics(companyId, id, body) })

    suspend fun tradeImportTransportMode(session: Session, companyId: Long, id: Long, mode: String): TradeImport =
        if (session.sample) sampleRefused() else tradeImportOf(call { it.tradeImportTransportMode(companyId, id, TransportModeRequest(mode)) })

    suspend fun tradeImportPaymentTerms(session: Session, companyId: Long, id: Long, route: String): TradeImport =
        if (session.sample) sampleRefused() else tradeImportOf(call { it.tradeImportPaymentTerms(companyId, id, PaymentTermsRequest(route)) })

    suspend fun uploadTradeImportPaper(session: Session, companyId: Long, id: Long, kind: String, filename: String, mime: String, bytes: ByteArray, label: String?): TradeImport {
        if (session.sample) sampleRefused()
        return tradeImportOf(call { it.tradeImportPaperUpload(companyId, id, filePart(filename, mime, bytes, "paper.pdf"), kind.toRequestBody("text/plain".toMediaType()), optionalTextPart(label)) })
    }

    suspend fun downloadTradeImportPaper(session: Session, companyId: Long, id: Long, paper: WarehouseImportPaper): DocFile =
        savePdfResponse(session, paper.filename.ifBlank { "purchase-$id-paper-${paper.id}.pdf" }) { it.tradeImportPaper(companyId, id, paper.id) }

    suspend fun downloadTradeImportDocument(session: Session, companyId: Long, id: Long, type: String, format: String = "pdf"): DocFile =
        savePdfResponse(session, "purchase-$id-$type.$format") { it.tradeImportDocument(companyId, id, type, format.takeIf { f -> f != "pdf" }) }

    /** Manager portal: the PI's own details (owner 2026-12-14, same as the CEO Warehouse). */
    suspend fun saveTradeImportPiDetails(session: Session, companyId: Long, id: Long, body: PiDetailsRequest): TradeImport =
        if (session.sample) sampleRefused() else tradeImportOf(call { it.tradeImportPiDetails(companyId, id, body) })

    /** Manager portal: the bank request letter (LC or TT), PDF or Word. */
    suspend fun downloadTradeBankLetter(session: Session, companyId: Long, id: Long, body: BankLetterRequest): DocFile =
        savePdfResponse(session, "bank-letter-$id.${body.format}") { it.tradeImportBankLetter(companyId, id, body) }

    suspend fun tradeLcFiles(session: Session, companyId: Long?, stage: String, q: String, page: Int): TradeLcList =
        if (session.sample) SampleData.tradeLcFiles(companyId, stage, q)
        else call { it.tradeLcFiles(companyId, stage.ifBlank { null }, q.trim().ifBlank { null }, page) }

    suspend fun tradeLcForm(session: Session, companyId: Long?): TradeLcForm =
        if (session.sample) SampleData.tradeLcForm(companyId) else call { it.tradeLcForm(companyId) }

    suspend fun saveTradeLc(session: Session, companyId: Long, id: Long?, body: kotlinx.serialization.json.JsonObject): TradeLc =
        if (session.sample) sampleRefused()
        else tradeLcOf(call { if (id == null) it.tradeLcStore(companyId, body) else it.tradeLcUpdate(companyId, id, body) })

    suspend fun tradeLc(session: Session, companyId: Long, id: Long): TradeLc =
        if (session.sample) TradeLc(SampleData.warehouseLcDetail(id), TradeLcExtra(title = SampleData.warehouseLcDetail(id).lcNumber.orEmpty()))
        else tradeLcOf(call { it.tradeLc(companyId, id) })

    suspend fun tradeLcNextStage(session: Session, companyId: Long, id: Long): TradeLc =
        if (session.sample) sampleRefused() else tradeLcOf(call { it.tradeLcNextStage(companyId, id) })

    suspend fun addTradeLcSerials(session: Session, companyId: Long, id: Long, productId: Long, serials: String): TradeLc =
        if (session.sample) sampleRefused() else tradeLcOf(call { it.tradeLcSerials(companyId, id, TradeSerialsAddBody(productId, serials)) })

    suspend fun uploadTradeLcScan(session: Session, companyId: Long, id: Long, filename: String, mime: String, bytes: ByteArray, label: String?): TradeLc {
        if (session.sample) sampleRefused()
        return tradeLcOf(call { it.tradeLcScanUpload(companyId, id, filePart(filename, mime, bytes, "lc-paper.pdf"), optionalTextPart(label)) })
    }

    suspend fun downloadTradeLcScan(session: Session, companyId: Long, id: Long, scan: WarehouseLcAttachment): DocFile =
        savePdfResponse(session, scan.filename.ifBlank { "lc-$id-scan-${scan.id}.pdf" }) { it.tradeLcScan(companyId, id, scan.id) }

    suspend fun downloadTradeLcPurchasePaper(session: Session, companyId: Long, id: Long, paper: TradePurchasePaper): DocFile =
        savePdfResponse(session, paper.filename.ifBlank { "lc-$id-paper-${paper.id}.pdf" }) { it.tradeLcPurchasePaper(companyId, id, paper.id) }

    suspend fun downloadTradeLcPaper(session: Session, companyId: Long, id: Long, document: String): DocFile =
        savePdfResponse(session, "lc-$id-$document.pdf") { it.tradeLcPaper(companyId, id, document) }

    suspend fun tradeLandedCost(session: Session, companyId: Long, lcId: Long): TradeLandedCost =
        if (session.sample) TradeLandedCost(SampleData.warehouseLandedCost, TradeLandedExtra(title = SampleData.warehouseLandedCost.lcNumber.orEmpty()))
        else tradeLandedOf(call { it.tradeLandedCost(companyId, lcId) })

    suspend fun addTradeLandedCost(session: Session, companyId: Long, lcId: Long, body: AddLandedCostLineRequest): TradeLandedCost =
        if (session.sample) sampleRefused() else tradeLandedOf(call { it.tradeLandedCostAdd(companyId, lcId, body) })

    suspend fun removeTradeLandedCost(session: Session, companyId: Long, lcId: Long, lineId: Long): TradeLandedCost =
        if (session.sample) sampleRefused() else tradeLandedOf(call { it.tradeLandedCostRemove(companyId, lcId, lineId) })

    suspend fun setTradeBankRate(session: Session, companyId: Long, lcId: Long, rate: String?): TradeLandedCost =
        if (session.sample) sampleRefused() else tradeLandedOf(call { it.tradeLandedCostRate(companyId, lcId, TradeRateBody(rate?.trim()?.ifBlank { null })) })

    suspend fun applyTradeLandedCost(session: Session, companyId: Long, lcId: Long): TradeLandedCost =
        if (session.sample) sampleRefused() else tradeLandedOf(call { it.tradeLandedCostApply(companyId, lcId) })

    suspend fun tradeSerials(session: Session, companyId: Long?, sold: String, q: String, page: Int): TradeSerialList =
        if (session.sample) SampleData.tradeSerials(companyId, sold, q)
        else call { it.tradeSerials(companyId, sold.takeIf { s -> s != "all" }, q.trim().ifBlank { null }, page) }

    // ---- Manager portal M4: Cash and bank accounts, Cash book, Balance sheet, Reports. Sample mode
    // reads sample figures and changes nothing; the report files are made only by the server.

    suspend fun tradeAccounts(session: Session, companyId: Long?): TradeMoneyAccountList =
        if (session.sample) SampleData.tradeAccounts(companyId) else call { it.tradeAccounts(companyId) }

    suspend fun saveTradeAccount(session: Session, companyId: Long, id: Long?, body: TradeMoneyAccountBody): TradeMoneyAccountSaved =
        if (session.sample) sampleRefused()
        else call { if (id == null) it.tradeAccountStore(companyId, body) else it.tradeAccountUpdate(companyId, id, body) }

    suspend fun tradeCashBook(session: Session, companyId: Long?, mode: String, date: String?): TradeCashBook =
        if (session.sample) SampleData.tradeCashBook(companyId, mode)
        else call { it.tradeCashBook(companyId, mode, date?.ifBlank { null }) }

    suspend fun tradeMoveMoney(session: Session, companyId: Long, body: TradeMoveMoneyBody): TradeDone =
        if (session.sample) sampleRefused() else call { it.tradeMoveMoney(companyId, body) }

    suspend fun tradePaySupplier(session: Session, companyId: Long, body: TradePaySupplierBody): TradeDone =
        if (session.sample) sampleRefused() else call { it.tradePaySupplier(companyId, body) }

    suspend fun tradeRecordCost(session: Session, companyId: Long, body: TradeCostBody): TradeDone =
        if (session.sample) sampleRefused() else call { it.tradeRecordCost(companyId, body) }

    suspend fun tradeBalanceSheet(session: Session, companyId: Long?): TradeBalanceSheet =
        if (session.sample) SampleData.tradeBalanceSheet(companyId) else call { it.tradeBalanceSheet(companyId) }

    suspend fun tradeReports(session: Session, companyId: Long?): TradeReportList =
        if (session.sample) SampleData.tradeReports(companyId) else call { it.tradeReports(companyId) }

    suspend fun tradeReport(session: Session, key: String, companyId: Long?, from: String?, to: String?): TradeReport =
        if (session.sample) SampleData.tradeReport(key, companyId)
        else call { it.tradeReport(key, companyId, from?.ifBlank { null }, to?.ifBlank { null }) }

    /** The report's PDF (English, as the web's) or Excel file, saved in the app's cache to open or share. */
    suspend fun downloadTradeReport(session: Session, companyId: Long, key: String, format: String, from: String?, to: String?): DocFile =
        savePdfResponse(session, "$key.$format") { it.tradeReportFile(companyId, key, format, from?.ifBlank { null }, to?.ifBlank { null }) }

    // ---- Manager portal M5: Bring in old data, Business profile. Sample mode shows sample
    // cards and a sample profile and changes nothing; the files are read only by the server.

    suspend fun tradeImportPage(session: Session, companyId: Long?): TradeImportPage =
        if (session.sample) SampleData.tradeImportPage(companyId) else call { it.tradeImportPage(companyId) }

    /** The web's sample file of one kind (CSV), saved in the app's cache to open or share. */
    suspend fun downloadTradeImportSample(session: Session, companyId: Long, kind: String): DocFile =
        savePdfResponse(session, "$kind-sample.csv") { it.tradeImportSample(companyId, kind) }

    suspend fun uploadTradeImport(session: Session, companyId: Long, kind: String, filename: String, mime: String, bytes: ByteArray): TradeImportDone =
        if (session.sample) sampleRefused()
        else call { it.tradeImportUpload(companyId, kind, MultipartBody.Part.createFormData("file", filename.ifBlank { "old-data.csv" }, bytes.toRequestBody(mime.ifBlank { "text/csv" }.toMediaType()))) }

    suspend fun tradeProfile(session: Session, companyId: Long?): TradeProfile =
        if (session.sample) SampleData.tradeProfile(companyId) else call { it.tradeProfile(companyId) }

    suspend fun saveTradeProfile(session: Session, companyId: Long, body: TradeProfileBody): TradeProfile =
        if (session.sample) sampleRefused() else call { it.tradeProfileSave(companyId, body) }

    /** The letterhead picture, or null when there is none (or it cannot be read). */
    suspend fun tradeLetterhead(session: Session, companyId: Long): ImageBitmap? {
        if (session.sample) return null
        val bytes = runCatching { withContext(IoDispatcher) { call { it.tradeLetterhead(companyId) }.use { it.bytes() } } }.getOrNull() ?: return null
        return withContext(IoDispatcher) { bytes.toImageBitmap() }
    }

    suspend fun uploadTradeLetterhead(session: Session, companyId: Long, filename: String, mime: String, bytes: ByteArray): TradeProfile =
        if (session.sample) sampleRefused()
        else call { it.tradeLetterheadUpload(companyId, MultipartBody.Part.createFormData("letterhead", filename.ifBlank { "letterhead.jpg" }, bytes.toRequestBody(mime.ifBlank { "image/jpeg" }.toMediaType()))) }

    suspend fun removeTradeLetterhead(session: Session, companyId: Long): TradeProfile =
        if (session.sample) sampleRefused() else call { it.tradeLetterheadRemove(companyId) }

    // CEO Accounts Center (owner 2026-12-26). The sample shows the pages; nothing is saved.
    suspend fun accountsImports(session: Session, companyId: Long?, filter: String): ImportMoneyList =
        if (session.sample) ImportMoneySamples.list(companyId, filter) else call { it.accountsImports(companyId, filter) }

    suspend fun purchaseSummary(session: Session, companyId: Long?, month: String?): PurchaseSummary =
        if (session.sample) PurchaseSummarySamples.page(companyId, month) else call { it.purchaseSummary(companyId, month) }

    suspend fun accountsImport(session: Session, companyId: Long, purchaseId: Long): ImportMoneyDetail =
        if (session.sample) ImportMoneySamples.detail(companyId, purchaseId) else call { it.accountsImport(companyId, purchaseId) }

    suspend fun accountsCenter(session: Session, companyId: Long?, period: String): AccountsCenter =
        if (session.sample) SampleData.accountsCenter(companyId) else call { it.accountsCenter(companyId, period) }

    suspend fun accountPage(session: Session, companyId: Long, accountId: Long, period: String): AccountPage =
        if (session.sample) SampleData.accountPage(companyId, accountId) else call { it.accountPage(companyId, accountId, period) }

    // Accounts Center phase 3: the waiting vouchers (sample mode shows samples and saves nothing).
    suspend fun accountsVouchers(session: Session, companyId: Long): WaitingVouchers =
        if (session.sample) VoucherSamples.waiting(companyId) else call { it.accountsVouchers(companyId) }

    /** action: verify / approve / reject (reject needs [reason]). */
    suspend fun decideVoucher(session: Session, companyId: Long, id: Long, action: String, reason: String? = null): VoucherDone =
        if (session.sample) sampleRefused()
        else call {
            when (action) {
                "verify" -> it.accountsVoucherVerify(companyId, id)
                "approve" -> it.accountsVoucherApprove(companyId, id)
                else -> it.accountsVoucherReject(companyId, id, VoucherRejectBody(reason.orEmpty().trim()))
            }
        }

    suspend fun accountsOptions(session: Session, companyId: Long): AccountsOptions =
        if (session.sample) SampleData.accountsOptions(companyId) else call { it.accountsOptions(companyId) }

    suspend fun accountsMove(session: Session, companyId: Long, body: TradeMoveMoneyBody): TradeDone =
        if (session.sample) sampleRefused() else call { it.accountsMove(companyId, body) }

    suspend fun accountsPaySupplier(session: Session, companyId: Long, body: TradePaySupplierBody): TradeDone =
        if (session.sample) sampleRefused() else call { it.accountsPaySupplier(companyId, body) }

    suspend fun accountsCost(session: Session, companyId: Long, body: TradeCostBody): TradeDone =
        if (session.sample) sampleRefused() else call { it.accountsCost(companyId, body) }

    /** Scan parcels (ERP audit A5): with no code, only the stages. */
    suspend fun scanParcelFind(session: Session, companyId: Long, code: String?): ScanParcelsFind =
        if (session.sample) { if (code.isNullOrBlank()) ScanParcelsSamples.find else sampleRefused() }
        else call { it.scanParcelFind(companyId, code?.trim()?.takeIf { c -> c.isNotEmpty() }) }

    suspend fun scanParcelsMove(session: Session, companyId: Long, body: ScanParcelsMove): ScanParcelsMoved =
        if (session.sample) sampleRefused() else call { it.scanParcelsMove(companyId, body) }

    suspend fun returnScanFind(session: Session, companyId: Long, code: String): ReturnScan =
        if (session.sample) sampleRefused() else call { it.returnScanFind(companyId, code.trim()) }

    suspend fun returnScanMark(session: Session, companyId: Long, orderId: Long, reason: String): ReturnScan =
        if (session.sample) sampleRefused() else call { it.returnScanMark(companyId, orderId, ReturnScanMark(reason.trim())) }

    suspend fun returnScanCount(session: Session, companyId: Long, orderId: Long, body: ReturnScanCount): ReturnScan =
        if (session.sample) sampleRefused() else call { it.returnScanCount(companyId, orderId, body) }

    suspend fun returnScanParcel(session: Session, companyId: Long, orderId: Long): ReturnScan =
        if (session.sample) sampleRefused() else call { it.returnScanParcel(companyId, orderId) }

    /** The receipt photo, upright and at most 2000 px on its longest side (enough to read small print). */
    suspend fun costScanRead(session: Session, companyId: Long, photo: Photo): CostScan {
        if (session.sample) sampleRefused()
        val part = MultipartBody.Part.createFormData("photo", "receipt.jpg", photo.bytes.toRequestBody(photo.type.toMediaType()))
        return call { it.costScanRead(companyId, part) }
    }

    suspend fun costScan(session: Session, companyId: Long, id: Long): CostScan =
        call { it.costScan(companyId, id) }

    suspend fun costScanSave(session: Session, companyId: Long, id: Long, body: CostScanSave): TradeDone =
        if (session.sample) sampleRefused() else call { it.costScanSave(companyId, id, body) }

    // "Money came in" (ERP audit A3); sample mode shows sample customers and saves nothing.
    suspend fun moneyInCustomers(session: Session, companyId: Long, q: String): MoneyInCustomers =
        if (session.sample) SampleData.moneyInCustomers(q) else call { it.moneyInCustomers(companyId, q) }

    suspend fun moneyInInvoices(session: Session, companyId: Long, customerId: Long): MoneyInInvoices =
        if (session.sample) SampleData.moneyInInvoices(customerId) else call { it.moneyInInvoices(companyId, customerId) }

    suspend fun moneyIn(session: Session, companyId: Long, body: MoneyInBody): VoucherDone =
        if (session.sample) sampleRefused() else call { it.moneyIn(companyId, body) }

    suspend fun accountsReport(session: Session, companyId: Long, type: String, period: String, format: String): DocFile =
        savePdfResponse(session, "$type.$format") { it.accountsReport(companyId, type, period, format) }

    suspend fun ceoQuotations(session: Session, companyId: Long?, period: String, status: String, q: String): CeoQuotations =
        if (session.sample) CeoQuotationSamples.page(companyId, period, status, q) else call { it.ceoQuotations(companyId, period, status, q) }

    suspend fun ceoQuotation(session: Session, companyId: Long, id: Long): CeoQuotationDetail =
        if (session.sample) CeoQuotationSamples.detail(companyId, id) else call { it.ceoQuotation(companyId, id) }

    suspend fun warehouseHome(session: Session, companyId: Long? = null): WarehouseHome =
        if (session.sample) SampleData.warehouseHome(companyId) else call { it.warehouseHome(companyId) }

    suspend fun warehouseImports(session: Session, filter: String = "in_transit", q: String = "", companyId: Long? = null): WarehouseImportList =
        if (session.sample) SampleData.warehouseImports(filter, q, companyId)
        else call { it.warehouseImports(filter, q.takeIf { s -> s.isNotBlank() }, companyId) }

    suspend fun warehouseImportCreateOptions(session: Session, companyId: Long? = null, q: String = ""): WarehousePurchaseCreateOptions =
        if (session.sample) SampleData.warehouseImportCreateOptions(companyId, q)
        else call { it.warehouseImportCreateOptions(companyId, q.takeIf { s -> s.isNotBlank() }) }

    suspend fun createWarehouseImport(session: Session, companyId: Long, body: CreateWarehousePurchaseRequest): WarehouseImportDetail =
        if (session.sample) throw AppException(AppError.Refused(Strings.get(com.zamzamint.ims.Res.string.sample_no_change)))
        else call { it.createWarehouseImport(companyId, body) }

    suspend fun warehouseImport(session: Session, company: Long, id: Long): WarehouseImportDetail =
        if (session.sample) SampleData.warehouseImportDetail(id) else call { it.warehouseImport(company, id) }

    suspend fun advanceWarehouseImport(session: Session, company: Long, id: Long, status: String, note: String? = null, date: String? = null, withoutBankCopy: Boolean = false): WarehouseImportDetail =
        if (session.sample) throw AppException(AppError.Refused(Strings.get(com.zamzamint.ims.Res.string.sample_no_change)))
        else call { it.advanceWarehouseImport(company, id, AdvancePurchaseRequest(status, note?.takeIf { s -> s.isNotBlank() }, date, true.takeIf { withoutBankCopy })) }

    suspend fun correctWarehouseImportStep(session: Session, company: Long, id: Long, step: String, date: String, note: String?): WarehouseImportDetail =
        if (session.sample) throw AppException(AppError.Refused(Strings.get(com.zamzamint.ims.Res.string.sample_no_change)))
        else call { it.correctWarehouseImportStep(company, id, AdvancePurchaseRequest(step, note?.takeIf { s -> s.isNotBlank() }, date)) }

    suspend fun updateWarehouseImportLogistics(session: Session, company: Long, id: Long, body: UpdateImportLogisticsRequest): WarehouseImportDetail =
        if (session.sample) throw AppException(AppError.Refused(Strings.get(com.zamzamint.ims.Res.string.sample_no_change)))
        else call { it.updateWarehouseImportLogistics(company, id, body) }

    suspend fun downloadImportDocument(session: Session, company: Long, id: Long, type: String, format: String = "pdf"): DocFile =
        savePdfResponse(session, "purchase-$id-$type.$format") { it.downloadImportDocument(company, id, type, format) }

    suspend fun saveImportPiDetails(session: Session, company: Long, id: Long, body: PiDetailsRequest): WarehouseImportDetail =
        if (session.sample) sampleRefused() else call { it.saveImportPiDetails(company, id, body) }

    suspend fun downloadBankLetter(session: Session, company: Long, id: Long, body: BankLetterRequest): DocFile =
        savePdfResponse(session, "bank-letter-$id.${body.format}") { it.downloadBankLetter(company, id, body) }

    // ---- Import journey (owner 2026-12-10): sea / air, LC or TT, papers, new supplier / item ----
    private fun sampleRefused(): Nothing = throw AppException(AppError.Refused(Strings.get(com.zamzamint.ims.Res.string.sample_no_change)))

    suspend fun changeImportTransportMode(session: Session, company: Long, id: Long, mode: String): WarehouseImportDetail =
        if (session.sample) sampleRefused() else call { it.changeImportTransportMode(company, id, TransportModeRequest(mode)) }

    suspend fun setImportPaymentTerms(session: Session, company: Long, id: Long, route: String): WarehouseImportDetail =
        if (session.sample) sampleRefused() else call { it.setImportPaymentTerms(company, id, PaymentTermsRequest(route)) }

    suspend fun uploadImportPaper(
        session: Session,
        company: Long,
        id: Long,
        kind: String,
        filename: String,
        mime: String,
        bytes: ByteArray,
        label: String? = null,
    ): WarehouseImportDetail {
        if (session.sample) sampleRefused()
        val part = MultipartBody.Part.createFormData("file", filename.ifBlank { "paper.pdf" }, bytes.toRequestBody(mime.ifBlank { "application/pdf" }.toMediaType()))
        val kindBody = kind.toRequestBody("text/plain".toMediaType())
        val labelBody = label?.trim()?.takeIf { it.isNotBlank() }?.toRequestBody("text/plain".toMediaType())
        return call { it.uploadImportPaper(company, id, part, kindBody, labelBody) }
    }

    suspend fun saveImportPaperFromEmail(session: Session, company: Long, id: Long, emailAttachmentId: Long, kind: String? = null): WarehouseImportDetail =
        if (session.sample) sampleRefused() else call { it.saveImportPaperFromEmail(company, id, PaperFromEmailRequest(emailAttachmentId, kind)) }

    suspend fun downloadImportPaper(session: Session, company: Long, id: Long, paper: WarehouseImportPaper): DocFile =
        savePdfResponse(session, paper.filename.ifBlank { "purchase-$id-paper-${paper.id}.pdf" }) { it.downloadImportPaper(company, id, paper.id) }

    suspend fun createQuickSupplier(session: Session, company: Long, body: CreateQuickSupplierRequest): WarehouseSupplierOption =
        if (session.sample) sampleRefused() else call { it.createQuickSupplier(company, body) }.supplier

    suspend fun createQuickProduct(session: Session, company: Long, body: CreateQuickProductRequest): WarehouseProductOption =
        if (session.sample) sampleRefused() else call { it.createQuickProduct(company, body) }.product

    suspend fun warehouseLcFiles(session: Session, stage: String = "", q: String = "", companyId: Long? = null): WarehouseLcList =
        if (session.sample) SampleData.warehouseLcList(stage, q, companyId)
        else call { it.warehouseLcFiles(stage.takeIf { s -> s.isNotBlank() }, q.takeIf { s -> s.isNotBlank() }, companyId) }

    suspend fun warehouseLcCreateOptions(session: Session, companyId: Long? = null): WarehouseLcCreateOptions =
        if (session.sample) SampleData.warehouseLcCreateOptions(companyId)
        else call { it.warehouseLcCreateOptions(companyId) }

    suspend fun createWarehouseLc(session: Session, companyId: Long, body: CreateWarehouseLcRequest): WarehouseLcDetail =
        if (session.sample) throw AppException(AppError.Refused(Strings.get(com.zamzamint.ims.Res.string.sample_no_change)))
        else call { it.createWarehouseLc(companyId, body) }

    suspend fun warehouseLc(session: Session, company: Long, id: Long): WarehouseLcDetail =
        if (session.sample) SampleData.warehouseLcDetail(id) else call { it.warehouseLc(company, id) }

    suspend fun updateWarehouseLc(session: Session, company: Long, id: Long, body: UpdateWarehouseLcRequest): WarehouseLcDetail =
        if (session.sample) throw AppException(AppError.Refused(Strings.get(com.zamzamint.ims.Res.string.sample_no_change)))
        else call { it.updateWarehouseLc(company, id, body) }

    suspend fun nextWarehouseLcStage(session: Session, company: Long, id: Long): WarehouseLcDetail =
        if (session.sample) throw AppException(AppError.Refused(Strings.get(com.zamzamint.ims.Res.string.sample_no_change)))
        else call { it.nextWarehouseLcStage(company, id) }

    suspend fun uploadLcAttachment(
        session: Session,
        company: Long,
        id: Long,
        filename: String,
        mime: String,
        bytes: ByteArray,
        label: String? = null,
    ): WarehouseLcDetail {
        if (session.sample) throw AppException(AppError.Refused(Strings.get(com.zamzamint.ims.Res.string.sample_no_change)))
        val safeName = filename.ifBlank { "lc-paper.pdf" }
        val part = MultipartBody.Part.createFormData("file", safeName, bytes.toRequestBody(mime.ifBlank { "application/pdf" }.toMediaType()))
        val labelBody = label?.trim()?.takeIf { it.isNotBlank() }?.toRequestBody("text/plain".toMediaType())
        return call { it.uploadLcAttachment(company, id, part, labelBody) }
    }

    suspend fun downloadLcAttachment(session: Session, company: Long, id: Long, attachmentId: Long, filename: String): DocFile =
        savePdfResponse(session, filename.ifBlank { "lc-$id-paper-$attachmentId.pdf" }) { it.downloadLcAttachment(company, id, attachmentId) }

    suspend fun downloadLcPaper(session: Session, company: Long, id: Long, document: String): DocFile =
        savePdfResponse(session, "lc-$id-$document.pdf") { it.downloadLcPaper(company, id, document) }

    suspend fun warehouseLandedCost(session: Session, company: Long, lcId: Long): WarehouseLandedCost =
        if (session.sample) SampleData.warehouseLandedCost else call { it.warehouseLandedCost(company, lcId) }

    suspend fun addLandedCostLine(session: Session, company: Long, lcId: Long, body: AddLandedCostLineRequest): WarehouseLandedCost =
        if (session.sample) throw AppException(AppError.Refused(Strings.get(com.zamzamint.ims.Res.string.sample_no_change))) else call { it.addLandedCostLine(company, lcId, body) }

    suspend fun deleteLandedCostLine(session: Session, company: Long, lcId: Long, lineId: Long): WarehouseLandedCost =
        if (session.sample) throw AppException(AppError.Refused(Strings.get(com.zamzamint.ims.Res.string.sample_no_change))) else call { it.deleteLandedCostLine(company, lcId, lineId) }

    suspend fun applyLandedCost(session: Session, company: Long, lcId: Long): WarehouseLandedCost =
        if (session.sample) throw AppException(AppError.Refused(Strings.get(com.zamzamint.ims.Res.string.sample_no_change))) else call { it.applyLandedCost(company, lcId) }

    suspend fun warehouseShipments(session: Session, q: String = "", companyId: Long? = null): WarehouseShipmentsResponse =
        if (session.sample) SampleData.warehouseShipments(q, companyId)
        else call { it.warehouseShipments(q.takeIf { s -> s.isNotBlank() }, companyId) }

    suspend fun updateShipmentStatus(session: Session, company: Long, id: Long, status: String): WarehouseShipmentRow? =
        if (session.sample) throw AppException(AppError.Refused(Strings.get(com.zamzamint.ims.Res.string.sample_no_change))) else call { it.updateShipmentStatus(company, id, StatusUpdateRequest(status)) }.shipment

    suspend fun updateContainerStatus(session: Session, company: Long, id: Long, status: String): WarehouseContainerRow? =
        if (session.sample) throw AppException(AppError.Refused(Strings.get(com.zamzamint.ims.Res.string.sample_no_change))) else call { it.updateContainerStatus(company, id, StatusUpdateRequest(status)) }.container

    suspend fun warehouseSuppliers(session: Session, q: String = "", companyId: Long? = null): WarehouseSuppliersResponse =
        if (session.sample) SampleData.warehouseSuppliers(q, companyId)
        else call { it.warehouseSuppliers(q.takeIf { s -> s.isNotBlank() }, companyId) }

    suspend fun warehouseSupplierAccount(session: Session, company: Long, supplier: Long): SupplierAccount =
        if (session.sample) SampleData.warehouseSupplierAccount(company, supplier)
        else call { it.warehouseSupplierAccount(company, supplier) }

    private suspend fun savePdfResponse(session: Session, fallbackName: String, fetch: suspend (ImsApi) -> Response<ResponseBody>): DocFile {
        if (session.sample) throw AppException(AppError.Refused(Strings.get(com.zamzamint.ims.Res.string.sample_no_change)))
        val response = call { fetch(it) }
        if (!response.isSuccessful) {
            val raw = runCatching { response.errorBody()?.string() }.getOrNull()
            val parsed = runCatching { raw?.let { ApiFactory.json.decodeFromString<ApiErrorBody>(it) } }.getOrNull()
            when {
                response.code() == 401 -> throw AppException(AppError.SignedOut)
                response.code() == 403 -> throw AppException(AppError.NoPermission)
                parsed?.error == "refused" && !parsed.message.isNullOrBlank() -> throw AppException(AppError.Refused(parsed.message))
                else -> throw AppException(AppError.Server(response.code()))
            }
        }
        val body = response.body() ?: throw AppException(AppError.Server(response.code()))
        val name = response.headers()["Content-Disposition"]
            ?.substringAfter("filename=", "")?.trim('"', ' ')?.substringAfterLast('/')?.takeIf { it.isNotBlank() }
            ?: fallbackName
        val safe = name.replace(Regex("[^A-Za-z0-9._-]"), "_")
        return DocFile(safe, body.bytes(), body.contentType?.substringBefore(';')?.trim()?.takeIf { it.isNotBlank() && it != "application/octet-stream" } ?: com.zamzamint.ims.platform.mimeFor(safe))
    }

    /** Saves the document in the app's private cache (never shared storage) and returns the file. */
    suspend fun downloadDocument(session: Session, doc: DocumentRow, office: Boolean = false): DocFile {
        if (session.sample) throw AppException(AppError.NoServer)
        val response = call { if (office) it.downloadOfficeDocument(doc.companyId, doc.id) else it.downloadDocument(doc.companyId, doc.id) }
        if (!response.isSuccessful) throw AppException(if (response.code() == 401) AppError.SignedOut else AppError.Server(response.code()))
        val body = response.body() ?: throw AppException(AppError.Server(response.code()))
        val name = response.headers()["Content-Disposition"]
            ?.substringAfter("filename=", "")?.trim('"', ' ')?.substringAfterLast('/')?.takeIf { it.isNotBlank() }
            ?: "document-${doc.id}"
        val safe = name.replace(Regex("[^A-Za-z0-9._-]"), "_")
        return DocFile(safe, body.bytes(), body.contentType?.substringBefore(';')?.trim()?.takeIf { it.isNotBlank() && it != "application/octet-stream" } ?: com.zamzamint.ims.platform.mimeFor(safe))
    }

    /**
     * Gives the ERP this phone's Firebase token so it can push news. Does nothing in a build without
     * google-services.json (Firebase is then not started) and never fails the screen it runs from.
     */
    suspend fun registerPush() {
        if (api == null || token == null) return
        runCatching {
            val fcm = platformPushToken() ?: return
            call { it.pushToken(PushTokenRequest(fcm)) }
        }
    }

    suspend fun signOut(session: Session) {
        if (!session.sample) runCatching { call { it.logout() } }
        clear()
    }

    suspend fun clear() {
        AppCache.clear()
        withContext(IoDispatcher) { runCatching { Prefs.put(SAVED_FILE, SAVED_CEO_HOME, null) } }
        CompanyFilter.selected = null
        token = null
        SessionStore.clear()
        // Downloaded papers belong to the person who signed out.
        com.zamzamint.ims.platform.clearDownloadedFiles()
    }

    private suspend fun save(r: AuthResponse): Session {
        r.deviceToken?.takeIf { it.isNotBlank() }?.let {
            deviceToken = it
            Prefs.put("device", "device_token", it)
        }
        AppCache.clear()
        token = r.token
        storeToken(r.token)
        SessionStore.write(mapOf(keyUser to ApiFactory.json.encodeToString(AppUser.serializer(), r.user)))
        return Session(r.token, r.user)
    }

    private suspend fun <T> cached(session: Session, key: String, ttlMs: Long = AppCache.FRESH_WINDOW_MS, fetch: suspend () -> T): T =
        AppCache.getOrFetch("${session.user.role}:${session.user.id}:${AppLanguage.activeTag}:$key", ttlMs, fetch)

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
            "refused", "unavailable", "website_only", "code_not_sent", "code_required", "sheet_conflict" -> AppError.Refused(body.message.orEmpty())
            "code_invalid" -> AppError.CodeInvalid
            "invite_invalid" -> AppError.InviteInvalid
            else -> when {
                e.code() == 401 -> AppError.SignedOut
                // A plain "too many requests" (no reason given): wait as long as the server says.
                e.code() == 429 -> AppError.TooMany(e.response()?.headers()?.get("Retry-After")?.toIntOrNull() ?: 60)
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
        companies = listOf(CompanyRef(1, "Sample Company"), CompanyRef(2, "Second Company")),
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
            "reports.view", "crm.view", "crm.update", "crm.manage", "ims.office.access",
            "quotations.access", "quotations.manage",
        ),
        companies = listOf(CompanyRef(1, "Sample Company")),
        quotationCompanies = listOf(CompanyRef(1, "Sample Company")),
    )
    val investorUser = AppUser(0, "Investor", AppRole.Investor, hasImsAccess = false)

    /** Manager portal sample: a Trade-only role in two Trade Portal companies. */
    val managerUser = AppUser(
        id = 0,
        name = "Sample Manager",
        role = AppRole.Office,
        isOwner = false,
        erpRole = "trade_owner",
        hasImsAccess = false,
        permissions = listOf(
            "trade.access", "trade.profile.manage", "trade.sales", "trade.purchases", "trade.stock", "trade.dues",
            "trade.import", "trade.cashbook", "trade.lc", "trade.reports", "trade.landed_cost", "trade.money_accounts",
        ),
        companies = listOf(CompanyRef(1, "Sample Trade Co"), CompanyRef(2, "Second Trade Co")),
        portal = "manager",
    )

    // ---- Quotations sample (clearly sample names and numbers; nothing is saved in sample mode).
    private val sampleQuoteCompany = QuoteCompany(1, "Sample Company", "BDT")

    val sampleQuote = PortalQuoteDetail(
        id = 1, companyId = 1, companyName = "Sample Company", number = "QT-SAMPLE-0001",
        status = "sent", statusLabel = "Sent", priceType = "wholesale", priceTypeLabel = "Wholesale",
        customerId = 1, customerName = "Sample Customer", customerPhone = "01700000000", customerAddress = "Sample Road, Dhaka",
        customerSource = "referral", customerSourceLabel = "Referral", referredBy = "Sample Installer",
        validUntil = "2027-01-10", createdAt = "2026-12-26", requiredBy = "Within 1 week",
        paymentTerms = "50% advance, balance on delivery", deliveryTerms = "Delivered to customer site",
        notes = "Sample quotation for the app's sample mode.", preparedBy = "Office Manager", isEditable = true, canConvert = true,
        items = listOf(
            PortalQuoteLine(1, 1, null, "Sample solar panel 550W", "SP-550", "pcs", 20, "13000.00", "260000.00"),
            PortalQuoteLine(2, null, null, "Sample mounting structure", null, "set", 2, "5000.00", "10000.00"),
            PortalQuoteLine(3, 3, null, "Sample LiFePO4 battery 100Ah", null, "pcs", 1, "0.00", "0.00", listOf("SAMPLE-QR-0001")),
        ),
        subtotal = "270000.00", discount = "1000.00", total = "269000.00",
        totalInWords = "Two Lakh Sixty Nine Thousand Taka Only",
        letterhead = QuoteLetterhead("Sample Company", "Sample Road, Dhaka", "01700000001", null, "example.com"),
    )

    fun portalQuotations(status: String?, priceType: String?, q: String): PortalQuoteList {
        val rows = listOf(
            PortalQuoteRow(1, "QT-SAMPLE-0001", "sent", "Sent", "wholesale", "Wholesale", "Sample Customer", "01700000000", "Sample Installer", "269000.00", "2027-01-10", "2026-12-26", 2),
            PortalQuoteRow(2, "QT-SAMPLE-0002", "draft", "Draft", "retail", "Retail", "Second Sample Customer", "01700000002", null, "85000.00", "2027-01-09", "2026-12-25", 1),
        ).filter { (status == null || it.status == status) && (priceType == null || it.priceType == priceType) && (q.isBlank() || it.customerName.contains(q, true) || it.number.contains(q, true)) }
        return PortalQuoteList(sampleQuoteCompany, listOf(CompanyRef(1, "Sample Company")), canManage = true, counts = mapOf("all" to 2, "draft" to 1, "sent" to 1), items = rows)
    }

    val quoteOptions = QuoteOptions(
        company = sampleQuoteCompany,
        statuses = listOf(QuoteChoice("draft", "Draft"), QuoteChoice("sent", "Sent"), QuoteChoice("accepted", "Accepted"), QuoteChoice("rejected", "Rejected"), QuoteChoice("expired", "Expired")),
        formStatuses = listOf(QuoteChoice("draft", "Draft"), QuoteChoice("sent", "Sent")),
        priceTypes = listOf(QuoteChoice("retail", "Retail"), QuoteChoice("wholesale", "Wholesale")),
        customerSources = listOf(QuoteChoice("walk_in", "Walk-in"), QuoteChoice("facebook", "Facebook"), QuoteChoice("website", "Website"), QuoteChoice("referral", "Referral"), QuoteChoice("phone_call", "Phone Call"), QuoteChoice("other", "Other")),
        units = listOf("pcs", "set", "kWp", "meter", "box", "container"),
        paymentTerms = listOf(QuoteChoice("100% advance with order", "100% advance with order"), QuoteChoice("As agreed", "As agreed")),
        deliveryTerms = listOf(QuoteChoice("Collection from our warehouse", "Collection from our warehouse"), QuoteChoice("As agreed", "As agreed")),
        requiredBy = listOf(QuoteChoice("Immediately", "Immediately"), QuoteChoice("Within 1 week", "Within 1 week")),
        products = listOf(
            QuoteProduct(1, "Sample solar panel 550W", "SP-550", "pcs", "14500.00", listOf(QuoteTier(10, "13000.00"))),
            QuoteProduct(3, "Sample LiFePO4 battery 100Ah", null, "pcs", "32000.00", needsSerial = true),
        ),
    )

    /** Example Trade Home figures (clearly sample names); the second company is quieter. */
    fun tradeHome(companyId: Long?): TradeHome {
        val second = companyId == 2L
        return TradeHome(
            companyId = if (second) 2 else 1,
            companyName = if (second) "Second Trade Co" else "Sample Trade Co",
            companies = managerUser.companies,
            greeting = "Good morning",
            name = managerUser.name,
            can = TradeCan(sales = true, dues = true, stock = true, purchases = true, lc = true, cashbook = true),
            quick = listOf("new_challan", "receive_money", "goods_in", "new_item"),
            sales = if (second) TradeSalesCard("0.00", 0) else TradeSalesCard("485000.00", 3),
            dues = if (second) TradeDuesCard("0.00", 0) else TradeDuesCard(
                "1250000.00", 3,
                listOf(TradeDueRow("Sample Knit Ltd.", "600000.00"), TradeDueRow("Example Textile", "450000.00"), TradeDueRow("Demo Garments", "200000.00")),
            ),
            lowStock = if (second) TradeLowStockCard(0) else TradeLowStockCard(
                2, listOf(TradeLowRow("Sample circular knitting machine", "1.00", "2.00"), TradeLowRow("Example needle set", "4.00", "10.00")),
            ),
            openLcs = if (second) TradeLcCard(0) else TradeLcCard(
                2,
                listOf(TradeLcRow("LC-SAMPLE-167", "Sample Machinery Co.", "02/12/2026", "Shipped (invoice received)"), TradeLcRow("LC-SAMPLE-163", "Example Parts Ltd.", "20/11/2026", "LC opened")),
            ),
            moneyShown = true,
            money = if (second) TradeMoneyCard(accounts = 0) else TradeMoneyCard("85000.00", "1915000.00", "2000000.00", 3),
        )
    }

    // ---- Manager portal M2 samples (clearly sample names; the second company has none).

    private fun tradeHead(companyId: Long?) = if (companyId == 2L) 2L to "Second Trade Co" else 1L to "Sample Trade Co"

    private val sampleAccounts = listOf(TradeAccount(1, "Cash box"), TradeAccount(2, "Sample Bank A/C"))

    private val sampleChallans = listOf(
        TradeChallanRow(3, "028", "Sample Knit Ltd.", "2026-12-10", "10 Dec 2026", "1500000.00", "600000.00", "given"),
        TradeChallanRow(2, "027", "Example Textile", "2026-12-04", "4 Dec 2026", "450000.00", "0.00", "given"),
        TradeChallanRow(1, "026", "Demo Garments", "2026-11-28", "28 Nov 2026", "200000.00", "0.00", "cancelled"),
    )

    fun tradeChallans(companyId: Long?, status: String, withDue: Boolean, q: String): TradeChallanList {
        val (id, name) = tradeHead(companyId)
        val rows = if (id == 2L) emptyList() else sampleChallans
            .filter { status == "all" || it.status == status }
            .filter { !withDue || (it.status == "given" && (it.due.toBigDecimalOrNull()?.signum() ?: 0) > 0) }
            .filter { q.isBlank() || it.buyerName.contains(q, true) || it.number.contains(q, true) }
        return TradeChallanList(id, name, "BDT", managerUser.companies, rows)
    }

    fun tradeChallanForm(companyId: Long?): TradeChallanForm {
        val (id, name) = tradeHead(companyId)
        return TradeChallanForm(
            id, name, "BDT", managerUser.companies, "029", com.zamzamint.ims.platform.time.LocalDate.now().toString(),
            "Sample Manager", "Manager", "01700000000",
            customers = listOf(TradeCustomerOption(1, "Sample Knit Ltd.", "01800000001", "Sample Road, Narayanganj"), TradeCustomerOption(2, "Example Textile")),
            products = listOf(
                TradeProductOption(1, "Sample circular knitting machine", "set", 3, "Sample circular knitting machine (3 set left)"),
                TradeProductOption(2, "Example needle set", "pcs", 400, "Example needle set (400 pcs left)"),
            ),
            accounts = sampleAccounts,
        )
    }

    fun tradeChallan(companyId: Long, id: Long): TradeChallan {
        val row = sampleChallans.firstOrNull { it.id == id } ?: sampleChallans.first()
        val cancelled = row.status == "cancelled"
        return TradeChallan(
            id = row.id, companyId = companyId, number = row.number, date = row.date, dateText = row.dateText, status = row.status,
            cancelledText = if (cancelled) "Cancelled on 29 Nov 2026: Sample reason" else null,
            buyerName = row.buyerName, buyerPhone = "01800000001", buyerAddress = "Sample Road, Narayanganj",
            items = listOf(
                TradeChallanItem("Sample circular knitting machine 34x72F", null, 2, "set", "750000.00", "1500000.00", "SN-SAMPLE-1, SN-SAMPLE-2"),
                TradeChallanItem("Example side stand", "Given with the machine", 2, "set"),
            ),
            total = row.total,
            payments = listOf(
                TradeChallanPayment("advance", "2026-12-08", "8 Dec 2026", "Cash box · Sample note", "100000.00"),
                TradeChallanPayment("received", "2026-12-10", "10 Dec 2026", "Cash box", "800000.00"),
            ),
            paidSoFar = "900000.00", dueNow = row.due, chequeNumber = "0000000", chequeBank = "Sample Bank", dueTerms = "Within the next 2 months.",
            authorisedName = "Sample Manager", authorisedDesignation = "Manager", authorisedPhone = "01700000000",
            can = TradeChallanCan(receive = !cancelled && row.due != "0.00", serials = !cancelled, cancel = !cancelled),
            cancelWarning = if (cancelled) null else "The goods go back to stock and the due is removed. Money already received (৳ 9,00,000) stays recorded; give it back by hand if needed.",
            serialOptions = if (cancelled) emptyList() else listOf(TradeSerialOption(1, "SN-SAMPLE-1 — Sample machine", true), TradeSerialOption(2, "SN-SAMPLE-2 — Sample machine", true), TradeSerialOption(3, "SN-SAMPLE-3 — Sample machine")),
            accounts = sampleAccounts,
        )
    }

    fun tradeDues(companyId: Long?, q: String): TradeDueList {
        val (id, name) = tradeHead(companyId)
        val rows = if (id == 2L) emptyList() else listOf(
            TradeDueLine(1, "Sample Knit Ltd.", "01800000001", "600000.00"),
            TradeDueLine(2, "Example Textile", null, "450000.00"),
            TradeDueLine(3, "Demo Garments", "01800000003", "200000.00"),
        ).filter { q.isBlank() || it.name.contains(q, true) || (it.phone ?: "").contains(q) }
        return TradeDueList(id, name, "BDT", managerUser.companies, if (id == 2L) "0.00" else "1250000.00", rows, accounts = sampleAccounts)
    }

    fun tradeDueOptions(customerId: Long): TradeDueOptions = TradeDueOptions(
        customerId, "Sample Knit Ltd.", "600000.00",
        listOf(TradeAgainst("3", "Challan 028 (10 Dec 2026) — due ৳ 5,00,000"), TradeAgainst("old", "Old due — ৳ 1,00,000")),
        sampleAccounts,
    )

    fun tradeStock(companyId: Long?, low: Boolean, q: String): TradeStockList {
        val (id, name) = tradeHead(companyId)
        val all = if (id == 2L) emptyList() else listOf(
            TradeStockRow(2, "Example needle set", 4, "pcs", "12.00", "8.00", 10, null, isLow = true),
            TradeStockRow(1, "Sample circular knitting machine", 1, "set", "750000.00", "600000.00", 2, "Sample details", isLow = true),
            TradeStockRow(3, "Sample side stand", 12, "set", "0.00", "0.00", 2),
        )
        val rows = all.filter { !low || it.isLow }.filter { q.isBlank() || it.name.contains(q, true) }.sortedBy { it.name }
        return TradeStockList(id, name, "BDT", managerUser.companies, all.count { it.isLow }, rows)
    }
    // The to-do lines match the sample lists they open (1 money, 1 KYC, 2 proposals, 2 payouts,
    // 1 capital return, 2 support, 2 requests); the pending count is their sum, as on the server.
    private fun daysAgo(days: Long) = com.zamzamint.ims.platform.time.LocalDate.now().minusDays(days).toString() + "T10:00:00+06:00"
    private val todo = listOf(
            TodoItem("pending_money", "Money to confirm (investments waiting)", 1, "warning", daysAgo(2)),
            TodoItem("kyc", "KYC waiting for review", 1, "warning", daysAgo(4)),
            TodoItem("proposals", "Profit proposals to approve", 2, "warning", daysAgo(1)),
            TodoItem("payouts", "Payouts still to send", 2, "warning", daysAgo(3)),
            TodoItem("capital_returns", "Capital to pay back (due within 7 days)", 1, "warning"),
            TodoItem("support", "Support messages to answer", 2, "info", daysAgo(0)),
            TodoItem("requests", "Investor requests to answer", 2, "info", daysAgo(1)),
        )
    // The same lines split over the two sample companies, so the Approvals company tabs can be seen;
    // each key adds up to the summed line above.
    private val todoByCompany = listOf(
        TodoCompany(
            1, "Sample Company",
            listOf(
                TodoItem("pending_money", "Money to confirm (investments waiting)", 1, "warning", daysAgo(2), 1, "Sample Company"),
                TodoItem("kyc", "KYC waiting for review", 1, "warning", daysAgo(4), 1, "Sample Company"),
                TodoItem("proposals", "Profit proposals to approve", 1, "warning", daysAgo(1), 1, "Sample Company"),
                TodoItem("payouts", "Payouts still to send", 2, "warning", daysAgo(3), 1, "Sample Company"),
                TodoItem("support", "Support messages to answer", 1, "info", daysAgo(0), 1, "Sample Company"),
            ),
        ),
        TodoCompany(
            2, "Second Company",
            listOf(
                TodoItem("proposals", "Profit proposals to approve", 1, "warning", daysAgo(0), 2, "Second Company"),
                TodoItem("capital_returns", "Capital to pay back (due within 7 days)", 1, "warning", null, 2, "Second Company"),
                TodoItem("support", "Support messages to answer", 1, "info", daysAgo(0), 2, "Second Company"),
                TodoItem("requests", "Investor requests to answer", 2, "info", daysAgo(1), 2, "Second Company"),
            ),
        ),
    )
    val ceoHome = CeoHome(
        investmentPool = "3200000.00",
        accounts = AccountsCard(companies = 3, total = "2843500.00", inToday = "186000.00", outToday = "74250.00"),
        officePending = todo.sumOf { it.count },
        todo = todo,
        todoByCompany = todoByCompany,
        warehouseInStock = true,
        warehouseInTransit = true,
        websiteOnline = true,
        quotations = CeoQuotationSamples.home,
        purchases = PurchaseSummarySamples.home(),
        // Same rules as the server (App\\Ims\\Warehouse\\ImportAlerts): PO-041 is 7 days at the port, PO-042 is 5 days past its ETA,
        // KYC (4 days) and payouts (3 days) waited past the 2-day target.
        health = BusinessHealth(
            status = "red",
            areas = mapOf("imports" to "red", "stock" to "amber", "approvals" to "red", "capital" to "amber"),
            alerts = listOf(
                HealthAlert("port_overdue", "red", 1, 7),
                HealthAlert("approvals_overdue", "red", 3, 4),
                HealthAlert("imports_late", "amber", 1, 5),
                HealthAlert("low_stock", "amber", 2),
                HealthAlert("capital_due", "amber", 1),
            ),
        ),
        salesToday = listOf(SalesToday("BDT", "184500.00", 12)),
        companies = 2,
        companyOptions = listOf(CompanyOption(1, "Sample Company"), CompanyOption(2, "Second Company")),
    )
    val investmentCenter = InvestmentCenter(
        totals = listOf(
            CurrencyTotals("BDT", "3800000.00", "3200000.00", "350000.00", "120000.00", "840000.00", 2),
            CurrencyTotals("USD", "120000.00", "90000.00", "0.00", "0.00", "0.00", 0),
        ),
        companies = listOf(CompanyFigures(1, "Sample Company", "BDT", "3200000.00", 2, todo.sumOf { it.count }), CompanyFigures(2, "Second Company", "USD", "90000.00", 0, 0)),
        runningGroups = 2,
        runningProjects = 2,
        companyOptions = listOf(CompanyOption(1, "Sample Company"), CompanyOption(2, "Second Company")),
    )
    // One sample investor whose figures agree on every page (INV-002): P-001 running (৳5,00,000 in),
    // P-002 open (৳2,00,000 in), P-000 settled (৳2,00,000 in, profit ৳2,40,000 paid, capital paid back).
    // P-001's first-cycle profit of ৳45,000 is approved and not paid yet.
    val investorHome = InvestorHome(
        name = "Investor",
        capitalAtWork = "700000.00",
        totalInvested = "900000.00",
        profitReceived = "240000.00",
        profitPending = "45000.00",
        paidOut = "440000.00",
        active = true,
        activeProjects = 2,
        projects = 3,
        nextSettlement = NextSettlement("P-001 — Solar fan import", "2026-12-31"),
    )

    val investors = listOf(
        InvestorRow(1, "Sample Company", "BDT", 1, "Rahim Uddin", "01700000001", "verified", "active", "500000.00", listOf(GroupTag(1, "G1"))),
        InvestorRow(1, "Sample Company", "BDT", 2, "Karima Begum", "01700000002", "pending", "pending", "0.00"),
        InvestorRow(1, "Sample Company", "BDT", 3, "Abdul Hakim", "01700000003", "verified", "active", "1200000.00", listOf(GroupTag(1, "G1"))),
        InvestorRow(1, "Sample Company", "BDT", 4, "Nusrat Jahan", "01700000004", "verified", "active", "350000.00", listOf(GroupTag(2, "G2"))),
        InvestorRow(1, "Sample Company", "BDT", 5, "Sajid Hasan", "01700000005", "rejected", "active", "150000.00", listOf(GroupTag(2, "G2"))),
        InvestorRow(1, "Sample Company", "BDT", 6, "Farhana Akter", "01700000006", "not_submitted", null, "0.00"),
        InvestorRow(1, "Sample Company", "BDT", 7, "Mizanur Rahman", "01700000007", "verified", "active", "800000.00", listOf(GroupTag(3, "G3"))),
        InvestorRow(1, "Sample Company", "BDT", 8, "Tania Sultana", "01700000008", "pending", "active", "200000.00", listOf(GroupTag(1, "G1"))),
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
            whatsappNumber = row.phone?.let { "0181" + it.takeLast(7) },
            investorId = "•••••••••4521", kycSubmittedAt = if (row.kycStatus == "not_submitted") null else "2026-11-20T10:00:00+06:00",
            kycCanOpen = row.kycStatus != "not_submitted",
            nominees = listOf(NomineeLine("Ayesha Begum", "Wife", 60.0), NomineeLine("Rafiq Uddin", "Son", 40.0)),
            bankAccounts = 2, canManage = true,
            payoutAccounts = listOf(
                PayoutAccount("bank", "City Bank, Mirpur", row.name, "•••• 7788", "approved", true),
                PayoutAccount("mfs", "bKash", null, "•••• ${row.phone?.takeLast(4) ?: "4521"}", "pending"),
            ),
            documents = listOf(
                DocumentRow(1, 1, "Sample Company", "Investor NID", row.name, "2026-11-20"),
                DocumentRow(1, 2, "Sample Company", "Signed contract", row.name, "2026-11-22"),
            ),
        )
    }
    val investorDetail get() = investorDetail(1)
    // Members of each sample group (investor ids); their money adds up to the group's deposits.
    private val groupMembers = mapOf(1L to listOf(1L, 3L, 8L), 2L to listOf(4L, 5L), 3L to listOf(7L))
    private fun cycleEnd(startMonths: Long) = com.zamzamint.ims.platform.time.YearMonth.now().plusMonths(startMonths + 1).atEndOfMonth().toString()
    val projects get() = listOf(
        ProjectRow(1, "Sample Company", "BDT", 1, "P-001", "Solar fan import", "running", "G1 — Gadget import", "1900000.00", "1900000.00", sampleDay(0), cycleEnd(0)),
        ProjectRow(1, "Sample Company", "BDT", 2, "P-002", "Gift items for Eid", "open", null, "2000000.00", "0.00", sampleDay(1), null),
        ProjectRow(1, "Sample Company", "BDT", 3, "P-003", "Power bank batch", "running", "G2 — Machine parts", "500000.00", "500000.00", sampleDay(-1), cycleEnd(-1)),
        ProjectRow(1, "Sample Company", "BDT", 4, "P-004", "Smart watch import", "closed", null, "1200000.00", "1200000.00", "2026-05-01", "2026-08-30"),
        ProjectRow(1, "Sample Company", "BDT", 5, "P-005", "LED bulb wholesale", "settled", null, "600000.00", "600000.00", "2026-03-01", "2026-06-15"),
    )
    fun projectDetail(id: Long): ProjectDetail {
        val p = projects.firstOrNull { it.id == id } ?: projects.first()
        val inGroup = p.group != null
        val groupId = if (inGroup) (if (p.id == 3L) 2L else 1L) else null
        val people = groupId?.let { g -> groupMembers.getValue(g).map { id -> investors.first { it.id == id } } } ?: emptyList()
        return ProjectDetail(
            1, "Sample Company", "BDT", p.id, p.code, p.name, p.status, p.group, p.target, p.invested, p.startDate, p.endDate,
            groupId = groupId, sequence = if (inGroup) (if (p.id == 1L) 3 else 2) else null,
            companyContribution = if (p.id == 1L) "500000.00" else "0.00",
            investorSharePercent = 40.0, partnerSharePercent = 10.0, companySharePercent = 50.0,
            investors = sampleShares(people, p.invested),
            investorCount = people.size,
            documents = listOf(DocumentRow(1, 3, "Sample Company", "Project contract", "${p.code} — ${p.name}", "2026-09-01")),
            canTrash = !inGroup && people.isEmpty(),
        )
    }
    val projectDetail get() = projectDetail(1)

    // O22 Investor groups (sample).
    private fun sampleDay(monthsFromNow: Long, day: Int = 1) = com.zamzamint.ims.platform.time.YearMonth.now().plusMonths(monthsFromNow).atDay(day).toString()
    private fun sampleCycle(seq: Int, startMonths: Long, status: String, invested: String, company: String = "0.00", id: Long = seq.toLong()) =
        GroupProjectLine(id, seq, status, sampleDay(startMonths), cycleEnd(startMonths), "P-%03d".format(id), invested, company, null, if (status == "closed") "confirmed" else null)
    val groups get() = listOf(
        GroupRow(
            1, "Sample Company", "BDT", 1, "G1", "Gadget import", "running", 2, true, sampleDay(-4), 3, 0, "1900000.00", 3, 40.0, 10.0, 50.0,
            sampleCycle(3, 0, "running", "1900000.00", "500000.00", 1),
            listOf(sampleCycle(1, -4, "closed", "1700000.00", id = 11), sampleCycle(2, -2, "closed", "1900000.00", "300000.00", 12), sampleCycle(3, 0, "running", "1900000.00", "500000.00", 1)),
        ),
        GroupRow(
            1, "Sample Company", "BDT", 2, "G2", "Machine parts", "running", 2, true, sampleDay(-3), 2, 0, "500000.00", 2, 40.0, 10.0, 50.0,
            sampleCycle(2, -1, "running", "500000.00", "0.00", 3),
            listOf(sampleCycle(1, -3, "closed", "450000.00", id = 13), sampleCycle(2, -1, "running", "500000.00", id = 3)),
        ),
        GroupRow(1, "Sample Company", "BDT", 3, "G3", "Eid gifts", "open", 2, false, null, 1, 0, "800000.00", 0, 40.0, 10.0, 50.0, null, emptyList()),
        GroupRow(
            1, "Sample Company", "BDT", 4, "G4", "Solar", "closed", 2, false, sampleDay(-14), 0, 0, "0.00", 5, 40.0, 10.0, 50.0, null,
            listOf(sampleCycle(5, -6, "closed", "2500000.00", id = 4)),
        ),
    )
    fun groupDetail(id: Long): GroupDetail {
        val g = groups.firstOrNull { it.id == id } ?: groups.first()
        val people = groupMembers[g.id].orEmpty().map { id -> investors.first { it.id == id } }
        return GroupDetail(
            g.companyId, g.company, g.currency, g.id, g.code, g.name, g.status, g.cycleMonths, g.autoCycle, g.runningSince,
            g.activeMembers, g.pendingMembers, g.activeDeposits, g.projectsCount, g.investorSharePercent, g.partnerSharePercent, g.companySharePercent,
            g.currentProject, notes = "Supplier: Shenzhen. Check the LC before the next cycle.", openedOn = sampleDay(-5),
            projects = g.timeline.reversed(),
            members = people.mapIndexed { i, r ->
                GroupMemberLine(
                    i + 1L, r.id, r.name, r.phone, r.kycStatus, r.lifetimeInvested,
                    "active",
                    leavesAfterSequence = if (g.status == "running" && i == 1) (g.currentProject?.sequence ?: 1) else null,
                )
            },
        )
    }

    private val samplePlaces get() = listOf(
        PlaceChoice(1, "group:1", "group", "G-001 — Gadget group"),
        PlaceChoice(1, "project:2", "project", "P-0002 — Gift items for Eid"),
    )

    val manageOptions = CompanyChoices(
        companies = listOf(Choice("1", "Sample Company")),
        durations = listOf(Choice("2_month", "2 months"), Choice("6_month", "6 months"), Choice("12_month", "12 months"), Choice("custom_days", "Custom days")),
        projectStatuses = listOf(Choice("open", "Open"), Choice("running", "Running"), Choice("closed", "Closed")),
        places = samplePlaces,
        paymentMethods = listOf(Choice("cash", "Cash"), Choice("bkash", "bKash"), Choice("bank", "Bank"), Choice("other", "Other")),
    )

    /** Splits a sample project's money between its investors so the shares add up to the project's total. */
    private fun sampleShares(people: List<InvestorRow>, total: String): List<ProjectInvestor> {
        val sum = total.toBigDecimal()
        val weights = people.map { it.lifetimeInvested.toBigDecimal() }
        val weightSum = weights.fold(com.zamzamint.ims.platform.DecimalZero) { a, b -> a + b }
        var left = sum
        return people.mapIndexed { i, r ->
            val share = if (i == people.lastIndex) left
            else sum.multiply(weights[i]).divide(weightSum, -4, com.zamzamint.ims.platform.RoundingMode.DOWN).setScale(2)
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
        MoneyRow(1, "Sample Company", "BDT", "investment", 1, "Karima Begum", "P-002 — Gift items for Eid", "250000.00", "bank", "TXN-123", "pending", null, true),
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
        RequestRow(1, "Sample Company", "BDT", 1, "withdrawal", "Withdrawal notice", "Rahim Uddin", "01700000001", "P-001 — Solar fan import", "I need the money in March.", null, "2026-12-02T09:00:00+06:00", true, true, false),
        RequestRow(1, "Sample Company", "BDT", 2, "top_up", "Add money (top-up)", "Karima Begum", "01700000002", "G-01 · ৳1,00,000 · Bank", null, "100000.00", "2026-12-03T11:00:00+06:00", true, false, false),
    )
    val drafts = listOf(
        DraftRow(1, "Sample Company", "BDT", 1, "Nasima Akter", "01700000003", null, "Investor portal sign-up", true, true, emptyList(), emptyList(), null, null, "2026-12-04T12:00:00+06:00"),
        DraftRow(1, "Sample Company", "BDT", 2, null, "01700000004", null, "Excel · Row 4", false, false, listOf("Name is missing."), emptyList(), "P-002", "50000.00", "2026-12-04T12:00:00+06:00"),
    )
    val proposals = ProposalList(
        items = listOf(
            ProposalRow(1, "Sample Company", "BDT", 1, "P-001 — Solar fan import", "2026-09-01", "2026-12-31", "1800000.00", "1500000.00", "300000.00", false, 0, true),
            ProposalRow(1, "Sample Company", "BDT", 2, "P-003 — Power bank batch", "2026-08-01", "2026-11-30", "400000.00", "450000.00", "-50000.00", true, 2, true),
        ),
        outcomes = listOf(Choice("loss_investor_borne", "Loss — borne by investors"), Choice("loss_manager_borne", "Loss — borne by company")),
    )
    val threads = listOf(
        ThreadRow(1, "Sample Company", 1, "When is the next payout?", "Rahim Uddin", "01700000001", "P-001 — Solar fan import", "open", true, "2026-12-05T10:00:00+06:00"),
        ThreadRow(1, "Sample Company", 2, "Change my bank account", "Karima Begum", "01700000002", null, "open", false, "2026-12-03T16:30:00+06:00"),
    )
    val thread = ThreadDetail(
        1, "Sample Company", 1, "When is the next payout?", "Rahim Uddin", "01700000001", "P-001 — Solar fan import", "open", true, true,
        listOf(
            SupportMessageRow(1, false, "Investor", "Assalamu alaikum. When will the profit of P-001 be paid?", "2026-12-04T09:15:00+06:00"),
            SupportMessageRow(2, true, "Office", "Wa alaikum assalam. The cycle ends on 31 December; payout follows after the settlement.", "2026-12-04T11:00:00+06:00"),
            SupportMessageRow(3, false, "Investor", "Thank you. Will I get an SMS?", "2026-12-05T10:00:00+06:00"),
        ),
    )
    val settlements = listOf(
        SettlementRow(1, "Sample Company", "BDT", 1, "Solar fan import", "P-001", "300000.00", "180000.00", "120000.00", "Profit", false, false, "confirmed", "Confirmed", "2026-12-01T10:00:00+06:00", 2, groupId = 1),
        SettlementRow(1, "Sample Company", "BDT", 2, "Power bank batch", "P-003", "-50000.00", "-50000.00", "0.00", "Loss — borne by investors", true, false, "draft", "Draft", null, 0),
    )
    val settlement = SettlementDetail(
        1, "Sample Company", "BDT", 1, "Solar fan import", "P-001", "300000.00", "180000.00", "120000.00", "Profit", false, false,
        "confirmed", "Confirmed", "2026-12-01T10:00:00+06:00", "1800000.00", "1500000.00", "0.00", null, false,
        listOf(
            SettlementPayoutRow(1, "Rahim Uddin", "500000.00", "60000.00", "0.00", "560000.00", "pending", null, null, true),
            SettlementPayoutRow(2, "Karima Begum", "250000.00", "30000.00", "0.00", "280000.00", "pending", null, "Batch #3", false),
            SettlementPayoutRow(3, "Nasima Akter", "750000.00", "90000.00", "0.00", "840000.00", "paid", "2026-12-03T12:00:00+06:00", null, false),
        ),
    )
    // Settling from the phone: one project waiting for its report, one ready to share, one in a group ready to settle.
    val finishedProjects = FinishedProjects(
        canSettle = true,
        items = listOf(
            FinishedProjectRow(1, "Sample Company", "BDT", 4, "G1-P02", "Solar fan import — cycle 2", "closed", "G1 — Solar group", 1, 2, "1500000.00", 40.0, "2026-10-01", "2026-11-30", canReport = true),
            FinishedProjectRow(1, "Sample Company", "BDT", 5, "G2-P01", "Power bank batch", "running", "G2 — Gadget group", 2, 1, "1000000.00", 40.0, "2026-10-10", "2026-12-09", true, "300000.00", 12000, canReport = true, canShare = true, canSettleMany = true),
        ),
    )
    val reportFigures = ReportFigures(
        purchaseTotal = "1000000.00", selling = "1350000.00", gross = "350000.00", grossPercent = 35.0, localTotal = "50000.00",
        net = "300000.00", netPercent = 30.0, investorPercent = 40.0, pool = "120000.00", poolPercent = 12.0, cycleDays = 60,
        yearlyPercent = 72.0, ratePerLac = 12000,
    )
    fun profitReport(id: Long): ProfitReportDetail {
        val row = finishedProjects.items.firstOrNull { it.id == id } ?: finishedProjects.items.last()
        return ProfitReportDetail(
            row.companyId, row.company, row.currency, row.id, row.code, row.name, row.group, row.invested, row.investorSharePercent,
            row.startDate, row.endDate, settled = false, canEdit = true, canShare = row.canShare,
            report = if (!row.hasReport) null else ProfitReportInput(
                "Power bank 20000 mAh",
                listOf(ReportItem("Goods from the factory", "900000.00"), ReportItem("Shipping and duty", "100000.00")),
                "1350000.00",
                listOf(ReportItem("Local transport", "30000.00"), ReportItem("Warehouse rent", "20000.00")),
            ),
            figures = if (row.hasReport) reportFigures else null,
            lines = if (!row.hasReport) emptyList() else listOf(
                ReportLine(1, "Rahim Uddin", "500000.00", 5.0, "60000.00"),
                ReportLine(2, "Karima Begum", "300000.00", 3.0, "36000.00"),
                ReportLine(3, "Nasima Akter", "200000.00", 2.0, "24000.00"),
            ),
        )
    }
    val capitalReturns = CapitalReturns(
        canPay = true,
        due = listOf(
            CapitalDueRow(1, "Sample Company", "BDT", "i:1", "Rahim Uddin", "P-001 — Solar fan import", "500000.00", "2026-12-06", true),
            CapitalDueRow(1, "Sample Company", "BDT", "i:2", "Karima Begum", "P-002 — Gift items for Eid", "250000.00", "2026-12-20", false),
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
            UpdateRow(1, "Sample Company", 2, "Solar fan import", "Ship left Dubai", "The goods are on the way to Chattogram. **Arrival in about 9 days.**\n• 400 cartons\n• Insurance done", null, false, 3, "2026-12-06", projectId = 1, group = "G1 — Gadget import", writtenAt = "2026-12-06T10:30:00+06:00", canDelete = true, investors = 3),
            UpdateRow(1, "Sample Company", 1, "Solar fan import", "Goods arrived", "All 400 cartons are in the warehouse. Sales start next week, _in sha Allah_.", null, true, 5, "2026-10-15", projectId = 1, group = "G1 — Gadget import", writtenAt = "2026-10-15T16:05:00+06:00", canDelete = true, investors = 3),
        ),
        projects = listOf(
            ProjectChoice(1, 1, "Solar fan import", "Sample Company", "G1-P03", "G1 — Gadget import", 3),
            ProjectChoice(1, 2, "Gift items for Eid", "Sample Company", "P-002", null, 0),
        ),
    )
    fun feedPost(id: Long): FeedPostDetail {
        val row = feed.items.firstOrNull { it.id == id } ?: feed.items.first()
        return FeedPostDetail(
            companyId = row.companyId, company = row.company, id = row.id, kind = row.kind, kindLabel = row.kind.replaceFirstChar { it.uppercase() },
            title = row.title, body = row.body, pinned = row.pinned, publishedAt = row.postedOn,
            seen = row.seen, likes = row.likes, commentsCount = 2, canHide = true,
            comments = listOf(
                FeedPostComment(1, "Rahim Uddin", "Alhamdulillah, great to hear!", false, "2026-12-07T11:00:00+06:00"),
                FeedPostComment(2, "Karim Ahmed", "When does the next cycle start?", false, "2026-12-07T12:15:00+06:00"),
            ),
        )
    }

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
        companies = listOf(InviteCompany(1, "Sample Company", true, true, samplePlaces)),
    )
    val companies = listOf(
        CompanyBoard(
            1, "Sample Company", "BDT", "3800000.00", "3200000.00", "350000.00", "120000.00", "840000.00", 2, 2,
            todo.map { WaitingLine(it.key, it.label, it.count, it.tone) },
            listOf(CompanyProject(1, "Solar fan import", "running", "1900000.00"), CompanyProject(3, "Power bank batch", "running", "500000.00"), CompanyProject(2, "Gift items for Eid", "open", "0.00")),
        ),
        CompanyBoard(2, "Second Company", "USD", "120000.00", "90000.00", "0.00", "0.00", "0.00", 0, 0, emptyList(), listOf(CompanyProject(3, "Dates import", "running", "90000.00"))),
    )
    // The sample investor's own messages only (INV-003).
    val investorNotifications = listOf(
        NotificationRow("i1", "Payment confirmed", "Your ৳5,00,000 for P-001 — Solar fan import was received and your investment is now running.", false, "2026-12-08T10:15:00"),
        NotificationRow("i2", "Profit sent", "৳60,000 profit for P-001 was sent to your City Bank account ending 7788.", false, "2026-12-01T12:00:00"),
        NotificationRow("i3", "Support reply", "The office answered your question about the next payout.", true, "2026-11-28T16:20:00"),
    )
    val notifications = listOf(
        NotificationRow("1", "Money received", "Karima Begum sent ৳2,50,000 for P-002 — Gift items for Eid. Confirm it in Approvals.", false, "2026-12-08T10:15:00", "approvals"),
        NotificationRow("2", "KYC document update", "Karima Begum sent her NID and selfie for review.", false, "2026-12-08T09:40:00", "approvals"),
        NotificationRow("3", "Profit proposal", "P-003 — Power bank batch has a profit proposal waiting.", false, "2026-12-08T08:05:00", "proposals"),
        NotificationRow("4", "Support message", "Rahim Uddin asked when the next payout is.", true, "2026-12-07T17:30:00", "approvals"),
    )
    val myProjects = listOf(
        MyProject(1, 1, "Sample Company", "P-001", "Solar fan import", "running", "BDT", "2026-09-01", "2026-12-31", "1:1", "500000.00", "45000.00"),
        MyProject(2, 1, "Sample Company", "P-002", "Gift items for Eid", "open", "BDT", "2027-01-01", "2027-04-30", "1:2", "200000.00", "0.00"),
        MyProject(3, 1, "Sample Company", "P-000", "Earlier project", "settled", "BDT", "2026-03-01", "2026-08-30", "1:3", "200000.00", "240000.00"),
    )
    /** Each sample project opens its own page (INV-001). Share = net profit × investors' part × your part of the capital. */
    fun myProjectDetail(id: Long): MyProjectDetail = when (id) {
        2L -> MyProjectDetail(
            1, ProjectPlan("P-002", "Gift items for Eid", "Gift items bought for the Eid season.", "open", "2027-01-01", "2027-04-30"), true,
            emptyList(),
            listOf(MilestoneRow("Money collected", "2026-12-31", null, false), MilestoneRow("Goods bought", "2027-01-20", null, false)),
            ProjectFigures(true, "200000.00", "0.00", "0.00", "0.00", investorSharePercent = 60.0, investorPool = "0.00", myCapitalPercent = 25.0),
        )
        3L -> MyProjectDetail(
            1, ProjectPlan("P-000", "Earlier project", "Settled. Profit and capital were paid back.", "settled", "2026-03-01", "2026-08-30"), true,
            listOf(ProjectUpdateRow(2, "Project settled", "All goods sold; profit shared and capital paid back.", "2026-08-30")),
            listOf(MilestoneRow("Goods bought", null, "2026-03-15", true), MilestoneRow("Sales finished", null, "2026-08-20", true)),
            ProjectFigures(false, "200000.00", "240000.00", "3000000.00", "800000.00", investorSharePercent = 60.0, investorPool = "480000.00", myCapitalPercent = 50.0),
        )
        else -> MyProjectDetail(
            1, ProjectPlan("P-001", "Solar fan import", null, "running", "2026-09-01", "2026-12-31"), true,
            listOf(ProjectUpdateRow(1, "Goods arrived", "Sample update.", "2026-10-15")),
            listOf(MilestoneRow("Goods bought", null, "2026-09-10", true), MilestoneRow("Sales finished", "2026-12-31", null, false)),
            ProjectFigures(true, "500000.00", "45000.00", "1800000.00", "300000.00", investorSharePercent = 60.0, investorPool = "180000.00", myCapitalPercent = 25.0, unitsSold = 120, unitsInStock = 40),
        )
    }
    val payouts = listOf(
        PayoutRow("1-2", "Sample Company", "BDT", "P-001 — Solar fan import", "1:1", "500000.00", "45000.00", "0", "45000.00", "pending", null),
        PayoutRow("1-1", "Sample Company", "BDT", "P-000 — Earlier project", "1:3", "200000.00", "60000.00", "200000.00", "260000.00", "paid", "2026-08-30", paymentReference = "CITY-TRX-88214"),
        PayoutRow("1-0", "Sample Company", "BDT", "P-000 — Earlier project", "1:3", "200000.00", "180000.00", "0", "180000.00", "paid", "2026-06-30", staysInvested = true, paymentReference = "CITY-TRX-71530"),
    )
    val statement = listOf(
        StatementLine("2026-12-01", "deposit", "Investment", "P-002 — Gift items for Eid", "Sample Company", "BDT", "200000.00", "1:2"),
        StatementLine("2026-09-01", "deposit", "Investment", "P-001 — Solar fan import", "Sample Company", "BDT", "500000.00", "1:1"),
        StatementLine("2026-08-30", "profit", "Profit share", "P-000 — Earlier project", "Sample Company", "BDT", "60000.00", "1:3"),
        StatementLine("2026-08-30", "payout", "Paid to you", "P-000 — Earlier project", "Sample Company", "BDT", "-260000.00", "1:3"),
        StatementLine("2026-06-30", "profit", "Profit share", "P-000 — Earlier project", "Sample Company", "BDT", "180000.00", "1:3"),
        StatementLine("2026-06-30", "payout", "Paid to you", "P-000 — Earlier project", "Sample Company", "BDT", "-180000.00", "1:3"),
        StatementLine("2026-03-01", "deposit", "Investment", "P-000 — Earlier project", "Sample Company", "BDT", "200000.00", "1:3"),
    )
    val documents = listOf(
        DocumentRow(1, 5, "Sample Company", "Investment certificate", "P-002 — Gift items for Eid", "2026-12-01"),
        DocumentRow(1, 1, "Sample Company", "Agreement", "P-001 — Solar fan import", "2026-09-01"),
        DocumentRow(1, 2, "Sample Company", "Investment certificate", "P-001 — Solar fan import", "2026-09-01"),
        DocumentRow(1, 4, "Sample Company", "Payout receipt", "P-000 — Earlier project", "2026-08-30"),
        DocumentRow(1, 3, "Sample Company", "Profit report", "P-000 — Earlier project", "2026-08-30"),
    )

    val businesses = listOf(
        BusinessRow(1, "Sample Company", "BDT", current = true, investor = true, capitalAtWork = "700000.00", totalInvested = "900000.00", profitReceived = "240000.00", profitPending = "45000.00"),
    )

    val myRequests = listOf(
        MyRequestRow(1, 2, "Sample Company", "BDT", "reinvest", "Payout choice (withdraw or reinvest)", "P-000 — Earlier project", "60000.00", "approved", "Approved", "Done, reinvested.", "2026-11-20", false),
        MyRequestRow(1, 3, "Sample Company", "BDT", "withdrawal", "Withdrawal notice", "P-001 — Solar fan import", null, "pending", "Pending", null, "2026-12-06", true),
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
        items = listOf(ThreadRow(1, "Sample Company", 1, "When will the profit be paid?", project = "P-001 — Solar fan import", status = "open", unread = true, lastMessageAt = "2026-12-05T10:00:00+06:00")),
        companies = listOf(Choice("1", "Sample Company")),
        projects = listOf(Choice("1:1", "P-001 — Solar fan import"), Choice("1:2", "P-002 — Gift items for Eid"), Choice("1:3", "P-000 — Earlier project")),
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
        targets = listOf(Choice("1:p2", "P-002 — Gift items for Eid")),
        withdrawalTargets = listOf(Choice("1:p1", "P-001 — Solar fan import")),
        payouts = listOf(Choice("1:7", "P-001 — Solar fan import — ৳ 45,000")),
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
            counts = OrderCounts(all = 3, waiting = 0, confirmed = 1, processing = 0, shipping = 1, completed = 1, cancelled = 0, returned = 0),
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
    // Quick sale & quotation sample (owner 2026-12-27): a Noor Solar letterhead, a lithium battery to scan.
    fun quoteCreateOptions(q: String) = QuoteCreateOptions(
        companyId = 1, companyName = "Noor Solar Energy", currency = "BDT",
        brand = QuoteBrand("Noor Solar Energy", null, "+880 1700-000000", "info@example.com", "example.com", "Uttara, Dhaka"),
        companies = listOf(OrderCompanyOption(1, "Noor Solar Energy", "BDT"), OrderCompanyOption(2, "Sample Company", "BDT")),
        products = listOf(
            QuoteProductOption(11, "LiFePO4 Lithium Battery 51.2V 100Ah", "NS-LB100", "Battery", "85000.00", 6, needsSerial = true),
            QuoteProductOption(12, "Mono Solar Panel 550W", "NS-P550", "Solar panel", "15000.00", 40),
            QuoteProductOption(13, "Hybrid Inverter 5kW", "NS-INV5", "Inverter", "95000.00", 4),
        ).filter { q.isBlank() || it.name.contains(q, true) },
        customers = listOf(OrderCustomerOption(1, "Karim Uddin", "01711000111", "Uttara, Dhaka")),
        canQuote = true, canSell = true, defaultValidUntil = null,
        deliveryMethods = listOf(Choice("pickup", "Pickup"), Choice("courier", "Courier")),
        paymentMethods = listOf(Choice("cash", "Cash"), Choice("bkash", "bKash")),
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
        ProductRow(1, "Sample Company", "BDT", 1, "Solar Table Fan", "SF-001", "Solar Fans", "950.00", "1800.00", 25, 10, false, "available", true, null, categoryId = 1),
        ProductRow(1, "Sample Company", "BDT", 2, "Mini Quran Lamp", "MQ-002", "Gift Items", "350.00", "750.00", 3, 10, true, "available", true, null, categoryId = 2),
        ProductRow(1, "Sample Company", "BDT", 3, "Rechargeable Blender", "RB-003", "Gadgets", "1100.00", "2100.00", 0, 5, true, "coming_soon", true, null, categoryId = 3),
        ProductRow(1, "Sample Company", "BDT", 4, "Solar Wall Fan", "SF-004", "Solar Fans", "1300.00", "2400.00", 14, 5, false, "available", true, null, categoryId = 1),
        ProductRow(2, "Second Company", "USD", 5, "Cotton Yarn 30s", "CY-030", "Yarn", "2.10", "2.80", 400, 100, false, "available", true, null, categoryId = 4),
    )
    fun products(q: String, status: String?, lowOnly: Boolean, company: Long? = null, category: Long? = null) = ProductList(
        canCreate = true, canUpdate = true,
        items = sampleProducts.filter { row ->
            (company == null || company <= 0 || row.companyId == company) &&
                (category == null || category <= 0 || row.categoryId == category) &&
                (status.isNullOrBlank() || status == "all" || row.status == status) &&
                (!lowOnly || row.isLowStock) &&
                (q.isBlank() || row.name.contains(q, true) || (row.sku?.contains(q, true) == true))
        },
    )
    val productCategories = ProductCategoriesResponse(
        companies = listOf(OrderCompanyOption(1, "Sample Company", "BDT"), OrderCompanyOption(2, "Second Company", "USD")),
        categories = listOf(CategoryOption(1, 1, "Solar Fans"), CategoryOption(1, 2, "Gift Items"), CategoryOption(1, 3, "Gadgets"), CategoryOption(2, 4, "Yarn")),
        statuses = listOf(Choice("available", "Available"), Choice("coming_soon", "Coming Soon")),
    )
    val productDetail = ProductDetail(
        1, "Sample Company", "BDT", 1, "Solar Table Fan", "সোলার টেবিল ফ্যান", "SF-001", null, "pcs", 1, "Solar Fans",
        "950.00", "1800.00", 25, 10, "available", "Available", true, "Rechargeable 12-inch solar fan with USB port.", null, true,
        listOf(ProductVariantDetail(1, "White", "SF-001-W", "1800.00", 15), ProductVariantDetail(2, "Black", "SF-001-B", "1850.00", 10)),
    )
    fun stockCard(warehouseId: Long?): StockCard {
        val all = listOf(
            StockCardMove(4, "2026-12-30", "04:10 PM", "sale", "Sale", -2, 25, "Main godown", reference = "Order ZZ-1042"),
            StockCardMove(3, "2026-12-28", "11:30 AM", "adjustment", "Warehouse transfer", 5, 27, "Chattogram", reason = "Warehouse transfer: Main godown → Chattogram"),
            StockCardMove(2, "2026-12-28", "11:30 AM", "adjustment", "Warehouse transfer", -5, 22, "Main godown", reason = "Warehouse transfer: Main godown → Chattogram"),
            StockCardMove(1, "2026-12-20", "10:00 AM", "purchase", "Purchase", 27, 27, "Main godown", reference = "Purchase PO-0031"),
        )
        val moves = when (warehouseId) {
            1L -> all.filter { it.warehouse == "Main godown" }.let { m -> var left = 20; m.map { it.copy(balanceAfter = left).also { r -> left -= r.quantity } } }
            2L -> all.filter { it.warehouse == "Chattogram" }.map { it.copy(balanceAfter = 5) }
            else -> all
        }
        return StockCard(
            companyId = 1, product = StockCardProduct(1, "Solar Table Fan", "SF-001", "pcs", 25, 10, false),
            hasBalance = true, warehouseId = warehouseId,
            warehouses = listOf(StockCardWarehouse(1, "Main godown", 20), StockCardWarehouse(2, "Chattogram", 5)),
            movements = moves,
        )
    }
    fun webLeads(company: Long?) = WebLeadList(sampleLeads.items.filter { company == null || company <= 0 || it.companyId == company })
    fun webContent(type: String, company: Long?): WebContentList {
        if (type != "blog_posts") return WebContentList()
        fun post(c: Long, co: String, id: Long, title: String, tags: String, published: Boolean) = kotlinx.serialization.json.buildJsonObject {
            put("company_id", kotlinx.serialization.json.JsonPrimitive(c)); put("company_name", kotlinx.serialization.json.JsonPrimitive(co))
            put("id", kotlinx.serialization.json.JsonPrimitive(id)); put("title", kotlinx.serialization.json.JsonPrimitive(title))
            put("tags", kotlinx.serialization.json.JsonPrimitive(tags)); put("is_published", kotlinx.serialization.json.JsonPrimitive(published))
        }
        val all = listOf(
            post(1, "Sample Company", 1, "How to pick a solar fan", "Solar, Guide", true),
            post(1, "Sample Company", 2, "Eid gift ideas 2026", "Gifts", true),
            post(1, "Sample Company", 3, "Caring for your blender", "Gadgets, Guide", false),
            post(2, "Second Company", 4, "Yarn counts explained", "Yarn", true),
        )
        return WebContentList(all.filter { company == null || company <= 0 || it["company_id"].toString() == company.toString() })
    }
    private val sampleLeads = WebLeadList(
        listOf(
            WebLeadRow(1, "Noor Solar", 1, "Q-2026-000101", "Rahim Uddin", "01711000000", source = "website", status = "new", statusLabel = "New", interest = "Solar panel 10 kW", createdAt = "2026-12-12T09:10:00+06:00"),
            WebLeadRow(1, "Noor Solar", 2, "Q-2026-000098", "Karim Traders", "01811000000", source = "website", status = "contacted", statusLabel = "Contacted", interest = "Inverter 5 kVA", contactAttempts = 1, nextFollowUpAt = "2026-12-12T00:00:00+06:00", followUpDue = true, createdAt = "2026-12-10T15:00:00+06:00"),
        ),
    )

    val website = WebsiteResponse(
        listOf(
            CompanyWebsite(
                1, "Sample Company", "BDT",
                sites = listOf(WebsiteSite("nextjs", "zamzamint.com", true, reachable = true), WebsiteSite("store", "zamzamgadgetbd.com", true, reachable = true)),
                ordersToday = 9, ordersTodayAmount = "21400.00", pendingOrders = 5, pendingAmount = "11800.00",
            ),
            // Every company with a site is listed, not only the first (CEO-019).
            CompanyWebsite(
                2, "Second Company", "USD",
                sites = listOf(WebsiteSite("store", "second.example", true, reachable = false)),
                ordersToday = 1, ordersTodayAmount = "450.00", pendingOrders = 0, pendingAmount = "0.00",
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
        canSend = true, unreadTotal = 4,
        // Two companies, so the company button switches between their mailboxes (CEO-018).
        mailboxes = listOf(
            MailboxOption(1, "Sample Company", 1, "Sales Inbox", "sales@zamzamint.com", canChangeNotify = true),
            MailboxOption(1, "Sample Company", 2, "Accounts", "accounts@zamzamint.com", notify = false, canChangeNotify = true),
            MailboxOption(2, "Second Company", 3, "Office", "office@second.example", canChangeNotify = true),
        ),
        items = listOf(
            EmailThreadRow(1, "Sample Company", 1, "Sales Inbox", "Wholesale order of 50 fans", "Please share your wholesale quote...", "Hasan Traders", "hasan@example.com", 1, "2026-12-08T10:00:00+06:00", mailboxId = 1),
            EmailThreadRow(1, "Sample Company", 2, "Accounts", "LC margin paid", "The bank has taken the LC margin for PI-2026-114.", "City Bank", "trade@citybank.example", 2, "2026-12-08T09:10:00+06:00", mailboxId = 2),
            EmailThreadRow(1, "Sample Company", 3, "Sales Inbox", "Courier pickup tomorrow", "Pickup is booked for 10 am.", "Steadfast", "support@steadfast.example", 0, "2026-12-07T17:40:00+06:00", mailboxId = 1),
            EmailThreadRow(2, "Second Company", 4, "Office", "Dates shipment papers", "The packing list for the dates container is attached.", "Gulf Dates LLC", "export@gulfdates.example", 1, "2026-12-08T08:30:00+06:00", mailboxId = 3),
        ).filter { q.isBlank() || it.subject.contains(q, true) || (it.contactName?.contains(q, true) == true) },
    )
    val emailThread = EmailThreadDetail(
        1, "Sample Company", 1, "Sales Inbox", "Wholesale order of 50 fans", "Hasan Traders", "hasan@example.com", true,
        listOf(EmailMessageRow(1, "in", "Hasan Traders", "hasan@example.com", "Assalamu alaikum, please share wholesale price for 50 solar table fans.", status = "received", sentAt = "2026-12-08T10:00:00+06:00")),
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

    // ---- Warehouse (W1–W6) Sample Data ----
    private val sampleWarehouseCompanies = listOf(
        WarehouseCompanySummary(1, "Tasnim Net Industry", "BDT", 2, 0, 2, 1, true),
        WarehouseCompanySummary(2, "Noor Solar", "BDT", 1, 0, 1, 1, true),
        WarehouseCompanySummary(3, "ZamZam International", "BDT", 1, 0, 1, 0, false),
        WarehouseCompanySummary(4, "ZamZam Gadget", "BDT", 0, 0, 0, 0, false),
    )

    private fun dayFromNow(days: Long) = com.zamzamint.ims.platform.time.LocalDate.now().plusDays(days).toString()
    private val sampleWarehouseImports get() = sampleWarehouseImportRows.map { row ->
        when (row.id) {
            41L -> row.copy(eta = dayFromNow(-9), atPortSince = dayFromNow(-7), daysAtPort = 7, portOverdue = true)
            42L -> row.copy(eta = dayFromNow(-5), late = true, daysLate = 5)
            43L -> row.copy(eta = dayFromNow(-12))
            44L -> row.copy(eta = dayFromNow(20))
            else -> row
        }
    }

    private val sampleWarehouseImportRows = listOf(
        WarehouseImportRow(1, "Tasnim Net Industry", "BDT", 41, "PO-2026-041", "Ningbo Machinery Co.", "2026-12-01", "chittagong_arrived", "Chittagong arrived", 4, 8, 50, true, true, "NINGBO, CHINA", "CHATTOGRAM SEAPORT", "LC-2026-009", 1, "port_clearance", "Port clearance", 3, "4520000.00", "900000.00"),
        WarehouseImportRow(2, "Noor Solar", "BDT", 42, "PO-2026-042", "Shenzhen Solar Tech Ltd.", "2026-12-04", "china_port_shipped", "China port shipped", 3, 8, 38, true, false, "SHENZHEN, CHINA", "CHATTOGRAM SEAPORT", "LC-2026-010", 2, "on_vessel", "On vessel", 2, "2180000.00", "2180000.00"),
        WarehouseImportRow(1, "Tasnim Net Industry", "BDT", 43, "PO-2026-043", "Guangzhou Textile Parts", "2026-11-22", "in_transit_to_warehouse", "On the way to warehouse", 6, 8, 75, true, false, "GUANGZHOU, CHINA", "CHATTOGRAM SEAPORT", null, null, null, null, 5, "1340000.00", "200000.00"),
        WarehouseImportRow(3, "ZamZam International", "BDT", 44, "PO-2026-044", "Yiwu Wholesale Supply", "2026-12-07", "factory_pickup", "Factory pickup", 2, 8, 25, true, false, "YIWU, CHINA", "CHATTOGRAM SEAPORT", null, null, null, null, 4, "890000.00", "890000.00"),
        WarehouseImportRow(1, "Tasnim Net Industry", "BDT", 39, "PO-2026-039", "Xiamen Industrial Co.", "2026-11-05", "received", "Received", 8, 8, 100, false, false, "XIAMEN, CHINA", "CHATTOGRAM SEAPORT", null, null, null, null, 2, "3200000.00", "0.00"),
    )

    // ---- CEO Accounts Center (sample) ----

    private val sampleMoneyAccounts = listOf(
        MoneyAccountRow(1, "DBBL — Current", "bank", "Bank", "1915000.00"),
        MoneyAccountRow(2, "City Bank — LC", "bank", "Bank", "640000.00"),
        MoneyAccountRow(3, "Cash box", "cash", "Cash", "85000.00"),
        MoneyAccountRow(4, "bKash Merchant", "mobile_banking", "Mobile Banking", "203500.00"),
    )

    fun accountsCenter(companyId: Long?): AccountsCenter {
        val company = sampleAccountsCompanies.firstOrNull { it.id == companyId } ?: sampleAccountsCompanies.first()
        val today = com.zamzamint.ims.platform.time.LocalDate.now().toString()
        return AccountsCenter(
            companyId = company.id, companyName = company.name, period = "today", from = today, to = today,
            money = AccountsMoney(total = "2843500.00", cash = "85000.00", bank = "2758500.00", moneyIn = "186000.00", moneyOut = "74250.00"),
            position = AccountsPosition(receivable = "412000.00", payable = "300000.00", stock = "5260000.00", net = "8215500.00"),
            profit = "38400.00",
            kinds = listOf(
                AccountsKind("sale", "Sales", "171000.00", "0.00"),
                AccountsKind("old_due", "Old dues received", "15000.00", "0.00"),
                AccountsKind("supplier", "Paid to suppliers", "0.00", "50000.00"),
                AccountsKind("cost", "Costs", "0.00", "24250.00"),
            ),
            costs = listOf(
                AccountsCost("Truck fare", "12000.00", 49.5),
                AccountsCost("Office rent", "8000.00", 33.0),
                AccountsCost("Bank charge", "4250.00", 17.5),
            ),
            accounts = sampleMoneyAccounts,
            attention = AccountsAttention(
                vouchers = AccountsVouchers(count = 2, amount = "45000.00", oldestDays = 3),
                suppliers = AccountsCount(count = 1, amount = "300000.00"),
                customers = AccountsCount(count = 6, amount = "412000.00"),
            ),
            can = AccountsCan(move = true, paySupplier = true, cost = true, moneyIn = true, export = true, costPrice = true),
            companies = sampleAccountsCompanies,
        )
    }

    private val sampleAccountsCompanies = listOf(
        AccountsCompany(1, "Tasnim Net Industry"),
        AccountsCompany(2, "Noor Solar"),
        AccountsCompany(3, "ZamZam International"),
    )

    fun accountPage(companyId: Long, accountId: Long): AccountPage {
        val account = sampleMoneyAccounts.firstOrNull { it.id == accountId } ?: sampleMoneyAccounts.first()
        val today = com.zamzamint.ims.platform.time.LocalDate.now().toString()
        return AccountPage(
            companyId = companyId, period = "today", from = today, to = today, account = account,
            opening = "1784000.00", closing = account.balance, moneyIn = "171000.00", moneyOut = "40000.00",
            lines = listOf(
                CashLine("sale", "Sale — challan CH-1042", "Rahman Traders", account.name, "in", "121000.00", today),
                CashLine("supplier", "Paid to supplier", "Hengli", account.name, "out", "40000.00", today),
                CashLine("move", "Moved from Cash box", "Deposit slip 12", account.name, "in", "50000.00", today),
            ),
        )
    }

    fun accountsOptions(companyId: Long): AccountsOptions = AccountsOptions(
        companyId = companyId,
        today = com.zamzamint.ims.platform.time.LocalDate.now().toString(),
        accounts = sampleMoneyAccounts,
        suppliers = listOf(TradeSupplierPick(1, "Hengli — owed ৳3,00,000")),
        costCategories = listOf(TradeCostKind(1, "Truck fare"), TradeCostKind(2, "Office rent")),
        confirmationSources = listOf(MoneyInSource("whatsapp", "WhatsApp"), MoneyInSource("sms", "SMS"), MoneyInSource("phone_call", "Phone Call"), MoneyInSource("manual", "Manual")),
        can = AccountsCan(move = true, paySupplier = true, cost = true, moneyIn = true, export = true, costPrice = true),
        canScan = true,
    )

    private val sampleMoneyInCustomers = listOf(
        MoneyInCustomer(1, "Rahim Store", "01711000001"),
        MoneyInCustomer(2, "Karim Traders", "01811000002"),
        MoneyInCustomer(3, "Nadia Gift House", "01911000003"),
    )

    fun moneyInCustomers(q: String): MoneyInCustomers = MoneyInCustomers(
        sampleMoneyInCustomers.filter { q.isBlank() || it.name.contains(q, ignoreCase = true) || (it.phone ?: "").contains(q) },
    )

    fun moneyInInvoices(customerId: Long): MoneyInInvoices = MoneyInInvoices(
        if (customerId == 1L) {
            listOf(MoneyInInvoice(12, "ZZ-1012", "2027-01-01", "18500.00", "8500.00"), MoneyInInvoice(9, "ZZ-1009", "2026-12-28", "6200.00", "0.00"))
        } else {
            listOf(MoneyInInvoice(11, "ZZ-1011", "2026-12-30", "4200.00", "4200.00"))
        },
    )

    /** Example figures for Warehouse → Selling, shown with the "SAMPLE DATA" badge only. */
    fun warehouseSelling(companyId: Long, period: String): SellingCenter {
        val company = sampleWarehouseCompanies.firstOrNull { it.id == companyId } ?: sampleWarehouseCompanies.first()
        val days = when {
            period == "week" -> 7
            period == "month" -> com.zamzamint.ims.platform.time.LocalDate.now().dayOfMonth
            period.startsWith("range:") -> 10
            else -> 1
        }
        val scale = days.coerceAtLeast(1)
        fun money(v: Double) = String.format(com.zamzamint.ims.platform.time.Locale.US, "%.2f", v)
        val sources = listOf(
            SellingSource("storefront:1", "storefront", 1, "Storefront", "zamzamint.com", 9 * scale, money(84500.0 * scale), 46.0),
            SellingSource("admin:0", "admin", null, "Admin", null, 6 * scale, money(52300.0 * scale), 28.5),
            SellingSource("reseller_portal:0", "reseller_portal", null, "Reseller portal", null, 4 * scale, money(31200.0 * scale), 17.0),
            SellingSource("trade_challan:0", "trade_challan", null, "Delivery Challan (Trade Portal)", null, 1 * scale, money(15600.0 * scale), 8.5),
        )
        val total = sources.sumOf { it.sales.toDouble() }
        val orders = sources.sumOf { it.orders }
        val today = com.zamzamint.ims.platform.time.LocalDate.now()
        val points = (days - 1 downTo 0).map { back ->
            val wave = 0.6 + ((back * 37) % 10) / 10.0
            SellingPoint(today.minusDays(back.toLong()).toString(), money(total / days * wave), (orders / days.coerceAtLeast(1)).coerceAtLeast(1))
        }
        return SellingCenter(
            companyId = company.id, companyName = company.name, currency = "BDT", period = if (period.startsWith("range:")) "range" else period,
            from = today.minusDays((days - 1).toLong()).toString(), to = today.toString(),
            totals = SellingTotals(money(total), orders, money(total * 0.62), money(total * 0.38), money(total / orders.coerceAtLeast(1))),
            sources = sources,
            trend = SellingTrend("day", points),
            products = sampleSellingProducts(scale),
            stages = SellingStages(waiting = 3, confirmed = 5, processing = 2, shipping = 4),
            can = SellingCan(orders = true, customers = true, createOrder = true, export = true, resellers = true, costPrice = true),
            previous = SellingPrevious(today.minusDays((2 * days - 1).toLong()).toString(), today.minusDays(days.toLong()).toString(), money(total * 0.88), 13.6),
            cancelled = SellingLost(1, money(4200.0 * scale)),
            returned = SellingLost(1, money(2600.0 * scale)),
            customerDue = SellingDueTotal(money(186500.0), 4),
            customers = listOf(
                SellingCustomer(1, "Rahim Uddin", "01711000111", 3, money(28400.0 * scale), money(12000.0)),
                SellingCustomer(2, "Karima Begum", "01722000222", 2, money(19800.0 * scale), "0.00"),
                SellingCustomer(3, "Selim Reza", "01733000333", 1, money(15600.0 * scale), money(5600.0)),
            ),
            resellers = listOf(
                SellingReseller(11, "Dhaka Solar House", 3 * scale, 0, 0, money(22800.0 * scale), money(2300.0 * scale), money(1500.0 * scale)),
                SellingReseller(12, "Chattogram Electric", 1 * scale, 1, 0, money(8400.0 * scale), money(900.0 * scale), "0.00"),
            ),
            attention = SellingAttention(
                loss = listOf(SellingAttentionRow(6, "Extension Board 4-way", "EB-4", null, 2 * scale, money(900.0 * scale), money(-180.0 * scale), 30, 5)),
                lowStock = listOf(SellingAttentionRow(4, "Inverter 1000VA", "IV-1000", null, 3 * scale, money(54000.0 * scale), money(9000.0 * scale), 3, 5)),
            ),
        ).let { c -> c.copy(totals = c.totals.copy(profit = money(total * 0.21), marginPercent = 21.0, collected = money(total * 0.55))) }
    }

    private fun sampleSellingProducts(scale: Int): List<SellingProduct> {
        fun money(v: Double) = String.format(com.zamzamint.ims.platform.time.Locale.US, "%.2f", v)
        return listOf(
            SellingProduct(1, "Solar Panel 200W", "SP-200", null, 14 * scale, 9 * scale, money(70000.0 * scale), money(15400.0 * scale)),
            SellingProduct(2, "Rechargeable Fan 16\"", "RF-16", null, 11 * scale, 8 * scale, money(38500.0 * scale), money(7700.0 * scale)),
            SellingProduct(3, "LED Bulb 12W (pack of 4)", "LB-12", null, 9 * scale, 6 * scale, money(10800.0 * scale), money(3240.0 * scale)),
            SellingProduct(4, "Inverter 1000VA", "IV-1000", null, 3 * scale, 3 * scale, money(54000.0 * scale), money(9000.0 * scale)),
            SellingProduct(5, "Gift Box Premium", "GB-01", null, 2 * scale, 2 * scale, money(10300.0 * scale), money(2100.0 * scale)),
            SellingProduct(6, "Extension Board 4-way", "EB-4", null, 1 * scale, 1 * scale, money(650.0 * scale), money(150.0 * scale)),
        )
    }

    fun warehouseSellingProducts(companyId: Long, period: String, q: String, sort: String = "quantity"): SellingProductList {
        val center = warehouseSelling(companyId, period)
        val sold = center.products.filter { q.isBlank() || it.name.contains(q, true) || (it.sku?.contains(q, true) == true) }
            .sortedByDescending {
                when (sort) {
                    "revenue" -> it.revenue.toDouble()
                    "profit" -> it.profit?.toDouble() ?: 0.0
                    else -> it.quantity.toDouble()
                }
            }
        val unsold = listOf(SellingProduct(7, "Electric Kettle 1.8L", "EK-18", null, sold = false))
            .filter { q.isNotBlank() && (it.name.contains(q, true) || (it.sku?.contains(q, true) == true)) }
        return SellingProductList(center.companyId, center.currency, center.period, center.from, center.to, sort, sold + unsold, SellingCan(costPrice = true))
    }

    fun warehouseSellingProduct(companyId: Long, productId: Long, period: String): SellingProductDetail {
        val center = warehouseSelling(companyId, period)
        val p = center.products.firstOrNull { it.productId == productId } ?: center.products.first()
        val qty = p.quantity.coerceAtLeast(1)
        val revenue = p.revenue.toDouble()
        fun money(v: Double) = String.format(com.zamzamint.ims.platform.time.Locale.US, "%.2f", v)
        val trend = center.trend.copy(points = center.trend.points.mapIndexed { i, pt ->
            val share = if (i % 3 == 1) 0.0 else 1.0
            pt.copy(sales = money(revenue / center.trend.points.size * share * 1.5), quantity = if (share > 0) (qty / center.trend.points.size).coerceAtLeast(1) else 0, orders = if (share > 0) 1 else 0)
        })
        return SellingProductDetail(
            center.companyId, center.currency, center.period, center.from, center.to,
            product = SellingProductInfo(p.productId ?: 0, p.name, p.sku, null, stock = if (p.productId == 4L) 3 else 42, reorderLevel = 5, lowStock = p.productId == 4L, lastSold = center.to),
            previous = SellingProductPrevious(center.previous.from, center.previous.to, (qty * 0.8).toInt(), money(revenue * 0.8), if ((qty * 0.8).toInt() > 0) 25.0 else null),
            totals = SellingProductTotals(p.quantity, p.orders, p.revenue, money(revenue - (p.profit?.toDouble() ?: 0.0)), p.profit, money(revenue / qty), money(revenue / qty * 0.9), money(revenue / qty * 1.1)),
            sources = listOf(
                SellingProductSource("storefront:1", "storefront", 1, "Storefront", "zamzamint.com", (qty * 0.6).toInt().coerceAtLeast(1), money(revenue * 0.6), 60.0),
                SellingProductSource("admin:0", "admin", null, "Admin", null, (qty * 0.4).toInt(), money(revenue * 0.4), 40.0),
            ),
            trend = trend,
            recent = listOf(
                SellingRecentOrder(center.companyId, 101, "ORD-2026-0101", center.to, "Rahim Uddin", 2, money(revenue / qty), money(revenue / qty * 2)),
                SellingRecentOrder(center.companyId, 102, "ORD-2026-0102", center.to, "Karima Begum", 1, money(revenue / qty * 1.1), money(revenue / qty * 1.1)),
            ),
            can = SellingCan(orders = true, costPrice = true),
        )
    }

    fun warehouseSellingDues(companyId: Long): SellingDues = SellingDues(
        companyId, "BDT", "186500.00", 4,
        listOf(
            SellingDueRow(companyId, 4, "Monir Traders", "01744000444", "120000.00"),
            SellingDueRow(companyId, 5, "Nadia Enterprise", "01755000555", "48900.00"),
            SellingDueRow(companyId, 1, "Rahim Uddin", "01711000111", "12000.00"),
            SellingDueRow(companyId, 3, "Selim Reza", "01733000333", "5600.00"),
        ),
        SellingCan(customers = true, export = true),
    )

    fun warehouseHome(companyId: Long? = null): WarehouseHome {
        val scoped = sampleWarehouseImports.filter { companyId == null || it.companyId == companyId }
        val scopedLcs = sampleLcFiles.filter { companyId == null || it.companyId == companyId }
        return WarehouseHome(
            selectedCompanyId = companyId,
            inTransitCount = scoped.count { it.inTransit },
            atPortCount = scoped.count { it.atPort },
            openLcCount = scopedLcs.count { it.stage != "cleared" },
            // Same figures as the Stock, Shipments and Imports pages open with.
            stockItemsCount = if (companyId == null) sampleStock.size else 0,
            lowStockCount = if (companyId == null) sampleStock.count { it.isLowStock } else 0,
            activeShipmentsCount = warehouseShipments("", companyId).activeShipmentsCount,
            lateCount = scoped.count { it.inTransit && it.late },
            portOverdueCount = scoped.count { it.inTransit && it.portOverdue },
            moneyInImports = listOf(MoneyAmount("BDT", String.format(com.zamzamint.ims.platform.time.Locale.US, "%.2f", scoped.filter { it.inTransit }.sumOf { it.totalAmount.toDouble() }))),
            canImports = true,
            canCreatePurchase = true,
            canLc = true,
            canCreateLc = true,
            canLandedCost = true,
            canShipments = true,
            canStock = true,
            canSuppliers = true,
            canSelling = true,
            canOrders = true,
            selling = companyId?.let { id -> warehouseSelling(id, "today").let { WarehouseSellingDoor(it.currency, it.totals.sales, it.totals.orders, it.stages?.waiting ?: 0) } },
            companies = sampleWarehouseCompanies,
            // Problems first, as on the server: stuck at the port, then late, then at the port.
            activeImports = scoped.filter { it.inTransit }.sortedWith(compareByDescending<WarehouseImportRow> { it.portOverdue }.thenByDescending { it.daysLate }.thenByDescending { it.atPort }),
        )
    }

    // ---- Manager portal M3 sample pages: the Warehouse sample imports and LC files, read only.
    private fun tradeCompany(companyId: Long?): CompanyRef = managerUser.companies.firstOrNull { it.id == companyId } ?: managerUser.companies.first()

    fun tradeImports(companyId: Long?, filter: String, q: String): TradeImportList {
        val company = tradeCompany(companyId)
        val all = warehouseImports("all", q).items
        val rows = all.filter { r ->
            when (filter) {
                "waiting" -> r.status == "draft"
                "on_the_way" -> r.inTransit
                "at_port" -> r.atPort
                "arrived" -> r.status == "received"
                else -> r.status != "cancelled"
            }
        }.map { r ->
            TradeImportRow(
                companyId = company.id, id = r.id, purchaseNumber = r.purchaseNumber, supplierName = r.supplierName, status = r.status,
                statusLabel = r.statusLabel, stepIndex = r.stepIndex, totalSteps = r.totalSteps, progressPercent = r.progressPercent,
                lcNumber = r.lcNumber, totalAmount = r.totalAmount, goods = "", dateText = r.purchaseDate.orEmpty(), late = r.late, daysLate = r.daysLate,
                portOverdue = r.portOverdue, daysAtPort = r.daysAtPort,
            )
        }
        return TradeImportList(
            companyId = company.id, companyName = company.name, companies = managerUser.companies, rows = rows,
            counts = TradeImportCounts(all.count { it.status == "draft" }, all.count { it.inTransit }, all.count { it.atPort }, all.count { it.status == "received" }),
        )
    }

    fun tradeGoodsInForm(companyId: Long?): TradeGoodsInForm {
        val company = tradeCompany(companyId)
        return TradeGoodsInForm(company.id, company.name, companies = managerUser.companies, purchaseDate = com.zamzamint.ims.platform.time.LocalDate.now().toString())
    }

    fun tradeLcFiles(companyId: Long?, stage: String, q: String): TradeLcList {
        val company = tradeCompany(companyId)
        val list = warehouseLcList(stage, q)
        return TradeLcList(
            companyId = company.id, companyName = company.name, companies = managerUser.companies,
            counts = TradeLcCounts(list.openCount, list.clearedCount, list.discrepancyCount),
            rows = list.items.map { it.copy(companyId = company.id) },
        )
    }

    fun tradeLcForm(companyId: Long?): TradeLcForm {
        val company = tradeCompany(companyId)
        return TradeLcForm(company.id, company.name, companies = managerUser.companies)
    }

    fun tradeSerials(companyId: Long?, sold: String, q: String): TradeSerialList {
        val company = tradeCompany(companyId)
        return TradeSerialList(company.id, company.name, companies = managerUser.companies)
    }

    // ---- Manager portal M4 samples (clearly sample names; the second company has no account yet).

    fun tradeAccounts(companyId: Long?): TradeMoneyAccountList {
        val company = tradeCompany(companyId)
        val rows = if (company.id == 2L) emptyList() else listOf(
            TradeMoneyAccount(1, "Cash box", "cash", "Cash", "50000.00", "85000.00"),
            TradeMoneyAccount(3, "Sample bKash", "mobile_banking", "Mobile Banking", "0.00", "15000.00"),
            TradeMoneyAccount(2, "Sample Bank A/C", "bank", "Bank", "1500000.00", "1900000.00"),
        )
        return TradeMoneyAccountList(
            company.id, company.name, "BDT", managerUser.companies,
            listOf(TradeKind("cash", "Cash"), TradeKind("bank", "Bank"), TradeKind("mobile_banking", "Mobile Banking")),
            rows, canCashBook = true,
        )
    }

    fun tradeCashBook(companyId: Long?, mode: String): TradeCashBook {
        val company = tradeCompany(companyId)
        val today = com.zamzamint.ims.platform.time.LocalDate.now()
        val has = company.id != 2L
        val month = mode == "month"
        return TradeCashBook(
            company.id, company.name, "BDT", managerUser.companies,
            hasAccounts = has,
            mode = if (month) "month" else "day",
            date = today.toString(),
            dateText = if (month) today.format(com.zamzamint.ims.platform.time.DateTimeFormatter.ofPattern("MMMM yyyy")) else today.format(com.zamzamint.ims.platform.time.DateTimeFormatter.ofPattern("dd/MM/yyyy")),
            atToday = true,
            prev = (if (month) today.minusMonths(1) else today.minusDays(1)).toString(),
            next = null,
            canReceiveMoney = true,
            canAccounts = true,
            day = if (!has || month) null else TradeBookDay(
                opening = "1950000.00",
                lines = listOf(
                    TradeBookLine("sale", "Sale — challan 028", "Sample Knit Ltd. · Cash box", "in", "60000.00"),
                    TradeBookLine("move", "Moved to Sample Bank A/C", "Slip 12 · Cash box", "out", "25000.00"),
                    TradeBookLine("move", "Moved from Cash box", "Slip 12 · Sample Bank A/C", "in", "25000.00"),
                    TradeBookLine("cost", "Truck fare", "Cash box", "out", "10000.00"),
                ),
                moneyIn = "60000.00", moneyOut = "10000.00", closing = "2000000.00",
                accounts = listOf(TradeBookAccount("Cash box", "cash", "85000.00"), TradeBookAccount("Sample bKash", "mobile_banking", "15000.00"), TradeBookAccount("Sample Bank A/C", "bank", "1900000.00")),
            ),
            month = if (!has || !month) null else TradeBookMonth(
                opening = "1700000.00", moneyIn = "485000.00", moneyOut = "185000.00", closing = "2000000.00",
                kinds = listOf(TradeBookKind("sale", "Sales received", "485000.00", "0.00"), TradeBookKind("supplier", "Paid to suppliers", "0.00", "150000.00"), TradeBookKind("cost", "Costs", "0.00", "35000.00")),
                costs = listOf(TradeBookCost("Shop rent", "25000.00"), TradeBookCost("Truck fare", "10000.00")),
                days = listOf(TradeBookDayRow(today.toString(), "Today", "60000.00", "10000.00")),
            ),
            accounts = if (has) sampleAccounts else emptyList(),
            suppliers = if (has) listOf(TradeSupplierPick(1, "Sample Machinery Co. — owed ৳ 3,00,000")) else emptyList(),
            categories = listOf(TradeCostKind(1, "Shop rent"), TradeCostKind(2, "Truck fare")),
        )
    }

    fun tradeBalanceSheet(companyId: Long?): TradeBalanceSheet {
        val company = tradeCompany(companyId)
        if (company.id == 2L) return TradeBalanceSheet(company.id, company.name, "BDT", managerUser.companies, "Today")
        return TradeBalanceSheet(
            company.id, company.name, "BDT", managerUser.companies, "Today",
            cash = "85000.00", bank = "1915000.00", stock = "3600000.00", receivable = "1250000.00", assets = "6850000.00",
            payable = "300000.00", net = "6550000.00",
            note = "What the business has, less what it owes. Bank loans and the LC margin are not in the system yet.",
        )
    }

    private val sampleReports = listOf(
        TradeReportRef("daily_sales", "Daily sales", "day"),
        TradeReportRef("monthly_sales", "Monthly sales", "month"),
        TradeReportRef("receivables_aging", "Dues by age", "none"),
        TradeReportRef("stock_ledger", "Stock ledger", "range"),
        TradeReportRef("supplier_payable", "Owed to suppliers", "none"),
        TradeReportRef("cash_bank", "Cash and bank", "range"),
        TradeReportRef("lc_status", "LC status", "none"),
        TradeReportRef("landed_cost", "Landed cost per shipment", "none"),
        TradeReportRef("shipment_advice_register", "Shipment advice and insurance register", "range"),
    )

    /** Manager M5 sample: the two "Bring in old data" cards (the web's words). */
    fun tradeImportPage(companyId: Long?): TradeImportPage {
        val company = tradeCompany(companyId)
        return TradeImportPage(
            company.id, company.name, managerUser.companies, listOf("csv", "txt", "xlsx", "ods"), 12288,
            listOf(
                TradeImportKind("buyers", "Buyers and old dues", "Columns: name, phone, address, opening_balance (the money they still owe from the old books). A buyer with the same phone is updated, not added twice.", "Bring in buyers and old dues", listOf("name", "phone", "address", "opening_balance")),
                TradeImportKind("items", "Items and stock", "Columns: name, unit, sale_price, cost_price, stock (how many are on the shelf now), reorder_level. The same item name brought in again is updated.", "Bring in items and stock", listOf("name", "unit", "sale_price", "cost_price", "stock", "reorder_level")),
            ),
        )
    }

    /** Manager M5 sample: a business profile with clearly sample details. */
    fun tradeProfile(companyId: Long?): TradeProfile {
        val company = tradeCompany(companyId)
        if (company.id == 2L) return TradeProfile(company.id, company.name, managerUser.companies)
        return TradeProfile(
            company.id, company.name, managerUser.companies,
            TradeProfileFields(
                registeredAddress = "Sample Road 1, Narayanganj", factoryAddress = "Sample Factory, Gazipur", phone = "01700000000", email = "sample@example.com",
                tinNumber = "000000000000", ircNumber = "IRC-SAMPLE", binNumber = "000000000-0000", challanBinNumber = "",
                signatoryName = "Sample Owner", signatoryTitle = "Proprietor", challanTerms = "Sample: goods once sold are not taken back.",
                bankAccounts = listOf(TradeProfileBank("Sample Bank", "Sample Branch", "Sample Trade Co", "0000000000")),
            ),
        )
    }

    fun tradeReports(companyId: Long?): TradeReportList {
        val company = tradeCompany(companyId)
        return TradeReportList(company.id, company.name, "BDT", managerUser.companies, sampleReports)
    }

    /** Every sample report shows the same small example table (sample data, never a real report). */
    fun tradeReport(key: String, companyId: Long?): TradeReport {
        val company = tradeCompany(companyId)
        val ref = sampleReports.firstOrNull { it.key == key } ?: sampleReports.first()
        val today = com.zamzamint.ims.platform.time.LocalDate.now()
        val empty = company.id == 2L
        return TradeReport(
            company.id, company.name, "BDT", managerUser.companies,
            key = ref.key, title = ref.title, kind = ref.kind,
            from = if (ref.kind == "range") today.withDayOfMonth(1).toString() else today.toString(),
            to = today.toString(),
            period = "Sample period",
            columns = listOf(
                TradeReportColumn("name", "Name"),
                TradeReportColumn("date", "Date", "date"),
                TradeReportColumn("amount", "Amount", "money", numeric = true),
            ),
            rows = if (empty) emptyList() else listOf(
                listOf("Sample Knit Ltd.", "10/12/2026", "৳ 15,00,000"),
                listOf("Example Textile", "04/12/2026", "৳ 4,50,000"),
            ),
            totals = if (empty) null else listOf("Total", "", "৳ 19,50,000"),
            notes = listOf("Sample figures only."),
        )
    }

    fun warehouseImports(filter: String, q: String, companyId: Long? = null): WarehouseImportList {
        val scoped = sampleWarehouseImports.filter { companyId == null || it.companyId == companyId }
        val filtered = scoped.filter { row ->
            val matchFilter = when (filter) {
                "in_transit" -> row.inTransit
                "at_port" -> row.atPort
                "received" -> row.status == "received"
                "draft" -> row.status == "draft"
                else -> true
            }
            val matchQ = q.isBlank() || row.purchaseNumber.contains(q, true) || row.supplierName.contains(q, true) || (row.lcNumber?.contains(q, true) == true)
            matchFilter && matchQ
        }
        return WarehouseImportList(
            selectedCompanyId = companyId,
            canCreate = true,
            totalCount = scoped.size,
            inTransitCount = scoped.count { it.inTransit },
            atPortCount = scoped.count { it.atPort },
            receivedCount = scoped.count { it.status == "received" },
            companies = sampleWarehouseCompanies,
            items = filtered,
        )
    }

    fun warehouseImportCreateOptions(companyId: Long? = null, q: String = ""): WarehousePurchaseCreateOptions {
        val comp = sampleWarehouseCompanies.firstOrNull { it.id == companyId } ?: sampleWarehouseCompanies.first()
        val products = listOf(
            WarehouseProductOption(1, "Circular Knitting Machine 30\"", "CKM-30", "850000.00", "pcs"),
            WarehouseProductOption(2, "Positive Feeder Spare Kit", "PF-KIT", "25000.00", "pcs"),
            WarehouseProductOption(3, "550W Mono Solar Panel", "NS-550", "16500.00", "pcs"),
        ).filter { q.isBlank() || it.name.contains(q, true) || (it.sku?.contains(q, true) == true) }
        return WarehousePurchaseCreateOptions(
            companyId = comp.id,
            companyName = comp.name,
            currency = comp.currency,
            defaultWarehouseId = 1,
            defaultPurchaseDate = "2026-12-10",
            companies = sampleWarehouseCompanies.map { WarehouseCompanyOption(it.id, it.name, it.currency) },
            suppliers = listOf(
                WarehouseSupplierOption(1, "Ningbo Machinery Co.", "Ningbo Machinery Ltd.", "+86 574 8888 1200"),
                WarehouseSupplierOption(2, "Shenzhen Solar Tech Ltd.", "Shenzhen Solar Tech", "+86 755 8899 2100"),
                WarehouseSupplierOption(3, "Yiwu Wholesale Supply", "Yiwu Supply Co.", "+86 579 8522 3300"),
            ),
            warehouses = listOf(
                WarehouseOptionItem(1, "Dhaka Main Warehouse", true),
                WarehouseOptionItem(2, "Chattogram Port Godown", false),
            ),
            products = products,
            statuses = listOf(
                Choice("china_purchased", "China purchased"),
                Choice("draft", "Draft"),
            ),
            categories = listOf(WarehouseOptionItem(1, "Machines"), WarehouseOptionItem(2, "Spare parts")),
            transportModes = listOf(Choice("sea", "By sea"), Choice("air", "By air")),
        )
    }

    fun warehouseImportDetail(id: Long): WarehouseImportDetail {
        val row = sampleWarehouseImports.firstOrNull { it.id == id } ?: sampleWarehouseImports.first()
        val steps = listOf(
            "china_purchased" to "China purchased",
            "factory_pickup" to "Factory pickup",
            "china_port_shipped" to "China port shipped",
            "chittagong_arrived" to "Chittagong arrived",
            "chittagong_unloaded" to "Chittagong unload / truck loading",
            "in_transit_to_warehouse" to "On the way to warehouse",
            "warehouse_unloaded" to "Warehouse unloaded",
            "received" to "Received",
        )
        val cur = row.stepIndex.coerceIn(1, 8)
        val next = steps.getOrNull(cur)
        val stepMeta = mapOf(
            "china_purchased" to Triple("Tariq (CEO)", "2026-11-18 11:20", "PI confirmed & advance sent"),
            "factory_pickup" to Triple("Rafiq (Ops)", "2026-11-24 14:05", "Loaded at Ningbo factory"),
            "china_port_shipped" to Triple("Rafiq (Ops)", "2026-11-28 16:40", "Container loaded on MV Bay Express"),
            "chittagong_arrived" to Triple("Kamal (C&F)", "2026-12-07 10:15", "Vessel berthed at NCT jetty 3"),
        )
        return WarehouseImportDetail(
            eta = row.eta, late = row.late, daysLate = row.daysLate, atPortSince = row.atPortSince, daysAtPort = row.daysAtPort, portOverdue = row.portOverdue,
            companyId = row.companyId,
            companyName = row.companyName,
            currency = row.currency,
            id = row.id,
            purchaseNumber = row.purchaseNumber,
            purchaseDate = row.purchaseDate,
            supplierName = row.supplierName,
            supplierPhone = "+86 574 8888 1200",
            warehouseName = "Dhaka Main Warehouse",
            status = row.status,
            statusLabel = row.statusLabel,
            stepIndex = cur,
            totalSteps = 8,
            progressPercent = row.progressPercent,
            transportMode = "sea",
            transportModeLabel = "By sea",
            transportModes = listOf(Choice("sea", "By sea"), Choice("air", "By air")),
            canChangeMode = cur <= 2,
            paymentMethodSummary = if (row.lcFileId != null) "100% LC at Sight" else null,
            paymentRoute = if (row.lcFileId != null) "lc" else null,
            attachments = if (row.lcFileId != null) listOf(
                WarehouseImportPaper(2, "factory_documents", "Factory documents", "Packing details from factory", "packing.pdf", "application/pdf", 182000, true, "Rafiq (Ops)", "2026-11-25 10:02"),
                WarehouseImportPaper(1, "lc_copy", "LC copy from the bank", "LC from NCC Bank", "lc-copy.pdf", "application/pdf", 240000, false, "Tariq (CEO)", "2026-11-19 12:30"),
            ) else emptyList(),
            countryOfOrigin = "CHINA",
            portOfLoading = row.portOfLoading ?: "NINGBO, CHINA",
            portOfDischarge = row.portOfDischarge ?: "CHATTOGRAM SEAPORT",
            deliveryTerms = "CFR CHATTOGRAM BY SEA",
            lcNumber = row.lcNumber,
            note = "Priority shipment for winter production.",
            subtotal = "3900000.00",
            chinaToBdCosts = "620000.00",
            totalAmount = row.totalAmount,
            paidAmount = "3620000.00",
            dueAmount = row.dueAmount,
            canUpdate = true,
            canEditLogistics = true,
            canEditLc = row.lcFileId != null,
            canCreateLc = row.lcFileId == null,
            canCancel = row.status != "received",
            nextStatus = next?.let { Choice(it.first, it.second) },
            allowedTransitions = listOfNotNull(next?.let { Choice(it.first, it.second) }),
            flow = steps.mapIndexed { idx, (k, l) ->
                val done = idx + 1 <= cur
                val m = if (done) stepMeta[k] else null
                val papers = when (k) {
                    "china_purchased" -> listOf("pi", "payment", "lc_copy", "tt_copy")
                    "factory_pickup" -> listOf("factory_documents")
                    "chittagong_arrived" -> listOf("pl")
                    else -> emptyList()
                }
                WarehouseFlowStep(idx + 1, k, l, done = done, current = idx + 1 == cur, changedBy = m?.first, changedAt = m?.second, note = m?.third, papers = papers)
            },
            history = listOf(
                WarehouseHistoryRow(3, "china_port_shipped", "China port shipped", "chittagong_arrived", "Chittagong arrived", "Vessel berthed at NCT jetty 3", "Kamal (C&F)", "2026-12-07 10:15"),
                WarehouseHistoryRow(2, "factory_pickup", "Factory pickup", "china_port_shipped", "China port shipped", "Container loaded on MV Bay Express", "Rafiq (Ops)", "2026-11-28 16:40"),
            ),
            documents = listOf(
                WarehousePurchaseDoc("pi", "Proforma Invoice (PI)", "${row.purchaseNumber}-PI", true, null),
                WarehousePurchaseDoc("ci", "Commercial Invoice (CI)", "${row.purchaseNumber}-CI", true, null),
                WarehousePurchaseDoc("pl", "Packing List (PL)", "${row.purchaseNumber}-PL", true, null),
            ),
            items = listOf(
                WarehouseImportItem(1, "Circular Knitting Machine 30\"", "CKM-30", 4, "850000.00", "980000.00"),
                WarehouseImportItem(2, "Positive Feeder Spare Kit", "PF-KIT", 20, "25000.00", "30000.00"),
            ),
            shipments = listOf(
                WarehouseImportShipment(1, "SHP-2026-041", "MAERSK", "sea", 1, "MSKU-445566", "customs", "Customs", "2026-11-28", "2026-12-10"),
            ),
            lcFile = row.lcFileId?.let {
                WarehouseLcSummary(it, row.lcNumber, row.lcStage ?: "port_clearance", row.lcStageLabel ?: "Port clearance", "released", "Released", "NCC Bank Gulshan Branch", "35600.00", "MAERSK", "MV BAY EXPRESS", "BL-998877", "2026-11-28", "MSKU-445566", "2026-11-28", "2026-12-10", true)
            },
        )
    }

    private val sampleLcFiles = listOf(
        WarehouseLcRow(1, "Tasnim Net Industry", "BDT", 1, 41, "PO-2026-041", "LC-2026-009", "Ningbo Machinery Co.", "port_clearance", "Port clearance", 5, 6, "released", "Released", "NCC Bank Gulshan Branch", "35600.00", "MV BAY EXPRESS", "2026-12-10"),
        WarehouseLcRow(2, "Noor Solar", "BDT", 2, 42, "PO-2026-042", "LC-2026-010", "Shenzhen Solar Tech Ltd.", "on_vessel", "On vessel", 4, 6, "awaiting_docs", "Awaiting docs", "Islami Bank Head Office", "18400.00", "MV ORIENT STAR", "2026-12-18"),
    )

    fun warehouseLcList(stage: String, q: String, companyId: Long? = null): WarehouseLcList {
        val scoped = sampleLcFiles.filter { companyId == null || it.companyId == companyId }
        val list = scoped.filter {
            (stage.isBlank() || it.stage == stage) &&
                (q.isBlank() || (it.lcNumber?.contains(q, true) == true) || it.supplierName.contains(q, true))
        }
        return WarehouseLcList(
            selectedCompanyId = companyId,
            canCreate = true,
            totalCount = scoped.size,
            openCount = scoped.count { it.stage != "cleared" },
            clearedCount = scoped.count { it.stage == "cleared" },
            discrepancyCount = scoped.count { it.docStatus == "discrepancy_pending" },
            companies = sampleWarehouseCompanies.filter { it.hasTradePortal },
            items = list,
        )
    }

    fun warehouseLcCreateOptions(companyId: Long? = null): WarehouseLcCreateOptions {
        val tradeCos = sampleWarehouseCompanies.filter { it.hasTradePortal }
        val comp = tradeCos.firstOrNull { it.id == companyId } ?: tradeCos.first()
        return WarehouseLcCreateOptions(
            companyId = comp.id,
            companyName = comp.name,
            currency = comp.currency,
            companies = tradeCos.map { WarehouseCompanyOption(it.id, it.name, it.currency) },
            purchases = listOf(
                WarehouseLcPurchaseOption(43, "PO-2026-043", "Guangzhou Textile Parts", "2026-11-22", null, "PO-2026-043-PI", "1340000.00"),
            ),
            stages = listOf(
                Choice("pi_received", "PI received"),
                Choice("lc_opened", "LC opened"),
                Choice("under_inspection", "Under inspection"),
                Choice("on_vessel", "On vessel"),
                Choice("port_clearance", "Port clearance"),
                Choice("cleared", "Cleared"),
            ),
            docStatuses = listOf(
                Choice("awaiting_docs", "Awaiting docs"),
                Choice("discrepancy_pending", "Discrepancy pending"),
                Choice("released", "Released"),
            ),
        )
    }

    fun warehouseLcDetail(id: Long): WarehouseLcDetail {
        val row = sampleLcFiles.firstOrNull { it.id == id } ?: sampleLcFiles.first()
        val stages = listOf(
            "pi_received" to "PI received",
            "lc_opened" to "LC opened",
            "under_inspection" to "Under inspection",
            "on_vessel" to "On vessel",
            "port_clearance" to "Port clearance",
            "cleared" to "Cleared",
        )
        val cur = row.stepIndex.coerceIn(1, 6)
        val next = stages.getOrNull(cur)
        return WarehouseLcDetail(
            companyId = row.companyId, companyName = row.companyName, currency = row.currency, id = row.id,
            purchaseId = row.purchaseId, purchaseNumber = row.purchaseNumber, lcNumber = row.lcNumber,
            lcDate = "2026-11-18", piNumber = "${row.purchaseNumber}-PI", supplierName = row.supplierName,
            stage = row.stage, stageLabel = row.stageLabel, docStatus = row.docStatus, docStatusLabel = row.docStatusLabel,
            nextStage = next?.let { Choice(it.first, it.second) },
            stages = stages.mapIndexed { i, (k, l) -> WarehouseFlowStep(i + 1, k, l, done = i + 1 <= cur, current = i + 1 == cur) },
            lcBank = row.lcBank, lcValueUsd = row.lcValueUsd, marginPercent = "25.00", marginAmountBdt = "1068000.00",
            insurerName = "Green Delta Insurance", coverNoteNumber = "CN-2026-881", psiAgency = "Intertek",
            carrier = "MAERSK", vesselName = row.vesselName, portOfShipment = "NINGBO, CHINA", portOfDischarge = "CHATTOGRAM SEAPORT",
            blNumber = "BL-998877", blDate = "2026-11-28", containerNumber = "MSKU-445566", etd = "2026-11-28", eta = row.eta,
            canEdit = true, canLandedCost = true, landedCostAppliedAt = null,
            stageOptions = stages.map { Choice(it.first, it.second) },
            docStatusOptions = listOf(
                Choice("awaiting_docs", "Awaiting docs"),
                Choice("discrepancy_pending", "Discrepancy pending"),
                Choice("released", "Released"),
            ),
            papers = listOf(
                WarehouseLcPaper("opening-letter", "LC Opening Letter", true, emptyList()),
                WarehouseLcPaper("beneficiary-certificate", "Beneficiary's Certificate", true, emptyList()),
                WarehouseLcPaper("detail-packing-list", "Detail Packing List", true, emptyList()),
                WarehouseLcPaper("shipment-advice", "Shipment Advice", false, listOf("Insurance cover note date")),
                WarehouseLcPaper("drl", "Discrepancy Release Letter (DRL)", true, emptyList()),
            ),
            attachments = listOf(
                WarehouseLcAttachment(1, "Signed LC Copy", "lc-2026-009-bank.pdf", "application/pdf", 245000, "Operations", "2026-11-19 14:20"),
            ),
        )
    }

    val warehouseLandedCost = WarehouseLandedCost(
        companyId = 1, companyName = "Tasnim Net Industry", currency = "BDT", lcFileId = 1,
        purchaseNumber = "PO-2026-041", lcNumber = "LC-2026-009", supplierName = "Ningbo Machinery Co.",
        // Same goods value (৳39,00,000) and China-to-BD costs (৳6,20,000) as PO-2026-041 shows.
        rate = "120.0000", goodsUsd = "32500.00", goodsBdt = "3900000.00", goodsFrom = "rate",
        costs = "620000.00", total = "4520000.00", quantity = 24, perUnit = "188333.33",
        appliedAt = null, canApply = true,
        lines = listOf(
            WarehouseLandedCostLine(1, "duty", "Customs duty, AIT, ATV, RD", "cnf_agent", "C&F agent", "470000.00", "2026-12-07", "Chattogram custom bill"),
            WarehouseLandedCostLine(2, "cnf", "C&F agent commission and clearing", "cnf_agent", "C&F agent", "70000.00", "2026-12-07", null),
            WarehouseLandedCostLine(3, "truck", "Truck fare", "owner", "Owner", "80000.00", "2026-12-08", "2 covered vans to Dhaka"),
        ),
        items = listOf(
            WarehouseLandedCostItem("Circular Knitting Machine 30\"", 4, "87.18", "3940512.82", "985128.21", "850000.00"),
            WarehouseLandedCostItem("Positive Feeder Spare Kit", 20, "12.82", "579487.18", "28974.36", "25000.00"),
        ),
        kindOptions = listOf(
            LandedCostKindOption("bank", "Bank charges, LC commission, SWIFT", "bank"),
            LandedCostKindOption("insurance", "Marine insurance premium", "cnf_agent"),
            LandedCostKindOption("duty", "Customs duty, AIT, ATV, RD", "cnf_agent"),
            LandedCostKindOption("port", "Port and shipping line charges", "cnf_agent"),
            LandedCostKindOption("cnf", "C&F agent commission and clearing", "cnf_agent"),
            LandedCostKindOption("psi", "Inspection (PSI) fee", "other"),
            LandedCostKindOption("truck", "Truck fare", "owner"),
            LandedCostKindOption("loading", "Loading and unloading", "owner"),
            LandedCostKindOption("other", "Other cost", "other"),
        ),
        sourceOptions = listOf(
            Choice("cnf_agent", "C&F agent"),
            Choice("owner", "Owner"),
            Choice("bank", "Bank"),
            Choice("other", "Other"),
        ),
    )

    fun warehouseShipments(q: String, companyId: Long? = null): WarehouseShipmentsResponse {
        val ships = listOf(
            WarehouseShipmentRow(1, "Tasnim Net Industry", "BDT", 1, "SHP-2026-041", "MAERSK", "sea", "customs", "Customs", 41, "PO-2026-041", "MSKU-445566", "2026-11-28", "2026-12-10", null),
            WarehouseShipmentRow(2, "Noor Solar", "BDT", 2, "SHP-2026-042", "COSCO", "sea", "in_transit", "In Transit", 42, "PO-2026-042", "CSNU-778899", "2026-12-04", "2026-12-18", null),
        ).filter { (companyId == null || it.companyId == companyId) && (q.isBlank() || it.trackingNumber.contains(q, true) || (it.purchaseNumber?.contains(q, true) == true)) }
        val conts = listOf(
            WarehouseContainerRow(1, "Tasnim Net Industry", "BDT", 1, "MSKU-445566", "MAERSK", "Ningbo", "Chattogram", "customs", "Customs", 1, "2026-11-28", "2026-12-10", null),
            WarehouseContainerRow(2, "Noor Solar", "BDT", 2, "CSNU-778899", "COSCO", "Shenzhen", "Chattogram", "in_transit", "In Transit", 1, "2026-12-04", "2026-12-18", null),
        ).filter { (companyId == null || it.companyId == companyId) && (q.isBlank() || it.containerNumber.contains(q, true)) }
        return WarehouseShipmentsResponse(
            canUpdate = true, activeShipmentsCount = ships.size, activeContainersCount = conts.size,
            shipmentStatuses = listOf(Choice("planned", "Planned"), Choice("booked", "Booked"), Choice("shipped", "Shipped"), Choice("in_transit", "In Transit"), Choice("customs", "Customs"), Choice("received", "Received"), Choice("cancelled", "Cancelled")),
            containerStatuses = listOf(Choice("planned", "Planned"), Choice("booked", "Booked"), Choice("in_transit", "In Transit"), Choice("customs", "Customs"), Choice("arrived", "Arrived"), Choice("released", "Released"), Choice("cancelled", "Cancelled")),
            shipments = ships, containers = conts,
        )
    }

    // Every supplier of a running import, with the same due as its purchase order.
    private val sampleSuppliers = listOf(
        SupplierRow(1, "Tasnim Net Industry", "BDT", 1, "Ningbo Machinery Co.", "Ningbo Machinery Ltd.", "+86 574 8888 1200", null, "900000.00"),
        SupplierRow(2, "Noor Solar", "BDT", 2, "Shenzhen Solar Tech Ltd.", "Shenzhen Solar Tech", "+86 755 8899 2100", null, "2180000.00"),
        SupplierRow(1, "Tasnim Net Industry", "BDT", 4, "Guangzhou Textile Parts", "Guangzhou Textile Parts Co.", "+86 20 8765 4400", null, "200000.00"),
        SupplierRow(3, "ZamZam International", "BDT", 3, "Yiwu Wholesale Supply", "Yiwu Supply Co.", "+86 579 8522 3300", null, "890000.00"),
    )

    fun warehouseSuppliers(q: String, companyId: Long? = null): WarehouseSuppliersResponse {
        val list = sampleSuppliers.filter { (companyId == null || it.companyId == companyId) && (q.isBlank() || it.name.contains(q, true)) }
        return warehouseSuppliersOf(list, q, companyId)
    }

    fun warehouseSupplierAccount(company: Long, supplier: Long): SupplierAccount =
        SupplierAccountSamples.of(sampleSuppliers.firstOrNull { it.companyId == company && it.id == supplier })

    private fun warehouseSuppliersOf(list: List<SupplierRow>, q: String, companyId: Long?) = WarehouseSuppliersResponse(
        totalPayable = list.sumOfDecimal { it.balance.toBigDecimal() }.setScale(2).toPlainString(),
        supplierCount = list.size,
        suppliers = list,
        payments = listOf(
            WarehouseSupplierPaymentRow(1, "Tasnim Net Industry", "BDT", 1, "SPAY-2026-001", "Ningbo Machinery Co.", "1500000.00", "2026-12-02", "Bank Transfer", "LC-2026-009 Margin"),
            WarehouseSupplierPaymentRow(2, "Noor Solar", "BDT", 2, "SPAY-2026-002", "Shenzhen Solar Tech Ltd.", "400000.00", "2026-11-29", "Bank Transfer", "TT-7744"),
        ).filter { (companyId == null || it.companyId == companyId) && (q.isBlank() || it.supplierName.contains(q, true) || it.paymentNumber.contains(q, true)) },
    )
}
