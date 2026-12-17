package com.zamzamint.ims.data

import com.zamzamint.ims.platform.*

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable
import kotlinx.serialization.json.JsonElement
import kotlinx.serialization.json.JsonNull
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.JsonPrimitive
import kotlinx.serialization.json.booleanOrNull
import kotlinx.serialization.json.contentOrNull
import kotlinx.serialization.json.longOrNull

/*
 * Website-admin move, step 4 (docs/website-admin-move/PLAN.md): what the app gets from
 * api/v1/app/office/websites/… (TRD.md). The website content kinds are described by the
 * server (fields, pictures, who may do what), so a new field needs no app release; their
 * items are therefore plain JSON objects here.
 */

@Serializable
data class WebOption(val value: String, val label: String)

// ---------------------------------------------------------------- leads

@Serializable
data class WebLeadRow(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val id: Long,
    val reference: String? = null,
    val name: String = "",
    val phone: String? = null,
    val email: String? = null,
    val source: String? = null,
    val status: String = "",
    @SerialName("status_label") val statusLabel: String = "",
    val interest: String? = null,
    @SerialName("contact_attempts") val contactAttempts: Int = 0,
    @SerialName("last_contacted_at") val lastContactedAt: String? = null,
    @SerialName("next_follow_up_at") val nextFollowUpAt: String? = null,
    @SerialName("follow_up_due") val followUpDue: Boolean = false,
    @SerialName("created_at") val createdAt: String? = null,
)

@Serializable
data class WebLeadList(val items: List<WebLeadRow> = emptyList())

@Serializable
data class WebLeadItem(val name: String = "", val model: String? = null, val quantity: JsonElement? = null, @SerialName("unit_note") val unitNote: String? = null)

@Serializable
data class WebActivity(
    val id: Long = 0,
    val type: String = "",
    @SerialName("type_label") val typeLabel: String = "",
    val outcome: String? = null,
    @SerialName("outcome_label") val outcomeLabel: String? = null,
    val note: String? = null,
    val by: String? = null,
    val at: String? = null,
)

@Serializable
data class WebLeadDetail(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val id: Long,
    val reference: String? = null,
    val name: String = "",
    val phone: String? = null,
    val email: String? = null,
    val source: String? = null,
    val status: String = "",
    @SerialName("status_label") val statusLabel: String = "",
    val interest: String? = null,
    @SerialName("contact_attempts") val contactAttempts: Int = 0,
    @SerialName("last_contacted_at") val lastContactedAt: String? = null,
    @SerialName("next_follow_up_at") val nextFollowUpAt: String? = null,
    @SerialName("follow_up_due") val followUpDue: Boolean = false,
    @SerialName("created_at") val createdAt: String? = null,
    @SerialName("company_name_of_buyer") val buyerCompany: String? = null,
    val location: String? = null,
    @SerialName("quantity_note") val quantityNote: String? = null,
    val note: String? = null,
    @SerialName("source_page") val sourcePage: String? = null,
    @SerialName("assigned_to") val assignedTo: String? = null,
    val items: List<WebLeadItem> = emptyList(),
    val activities: List<WebActivity> = emptyList(),
    @SerialName("can_manage") val canManage: Boolean = false,
    val statuses: List<WebOption> = emptyList(),
    val channels: List<WebOption> = emptyList(),
    val outcomes: List<WebOption> = emptyList(),
)

@Serializable
data class WebLeadResponse(val lead: WebLeadDetail)

@Serializable
data class WebContactRequest(
    val channel: String,
    val outcome: String,
    val note: String? = null,
    @SerialName("follow_up_at") val followUpAt: String? = null,
)

@Serializable
data class WebFollowUpRequest(@SerialName("follow_up_at") val followUpAt: String?)

@Serializable
data class WebStatusRequest(val status: String, val note: String? = null)

// ---------------------------------------------------------------- unfinished forms

@Serializable
data class WebFormRow(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val id: Long,
    val name: String = "",
    val phone: String? = null,
    val email: String? = null,
    val location: String? = null,
    @SerialName("form_label") val formLabel: String = "",
    @SerialName("product_name") val productName: String? = null,
    @SerialName("page_path") val pagePath: String? = null,
    val status: String = "",
    @SerialName("status_label") val statusLabel: String = "",
    @SerialName("known_customer") val knownCustomer: Boolean = false,
    val note: String? = null,
    @SerialName("lead_id") val leadId: Long? = null,
    @SerialName("updated_at") val updatedAt: String? = null,
    @SerialName("can_set_status") val canSetStatus: Boolean = false,
    @SerialName("can_convert") val canConvert: Boolean = false,
)

@Serializable
data class WebFormList(val items: List<WebFormRow> = emptyList(), val statuses: List<WebOption> = emptyList())

// ---------------------------------------------------------------- stock desk

@Serializable
data class WebPeriod(val amount: Double = 0.0, val units: Int = 0, val count: Int = 0, val profit: Double? = null)

@Serializable
data class WebLowStock(val id: Long, val name: String = "", val stock: Int = 0, val unit: String? = null, @SerialName("low_stock_level") val level: Int = 0)

@Serializable
data class WebTopSeller(@SerialName("product_id") val productId: Long, val name: String = "", val units: Int = 0)

@Serializable
data class WebStockSummary(
    val today: WebPeriod = WebPeriod(),
    val month: WebPeriod = WebPeriod(),
    @SerialName("low_stock") val lowStock: List<WebLowStock> = emptyList(),
    @SerialName("low_stock_count") val lowStockCount: Int = 0,
    @SerialName("stock_value") val stockValue: Double? = null,
    @SerialName("top_selling") val topSelling: List<WebTopSeller> = emptyList(),
)

@Serializable
data class WebLedgerRow(
    val id: Long,
    val type: String = "",
    @SerialName("type_label") val typeLabel: String = "",
    @SerialName("product_name") val productName: String = "",
    val unit: String? = null,
    val quantity: Int = 0,
    @SerialName("unit_price") val unitPrice: String? = null,
    @SerialName("customer_name") val customerName: String? = null,
    val note: String? = null,
    val at: String? = null,
)

@Serializable
data class WebStockCompany(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val currency: String = "BDT",
    val summary: WebStockSummary = WebStockSummary(),
    val ledger: List<WebLedgerRow> = emptyList(),
    @SerialName("can_record") val canRecord: List<String> = emptyList(),
)

@Serializable
data class WebStockResponse(val companies: List<WebStockCompany> = emptyList(), val kinds: List<WebOption> = emptyList())

@Serializable
data class WebStockRequest(
    @SerialName("product_id") val productId: Long,
    val kind: String,
    val quantity: Int? = null,
    val counted: Int? = null,
    @SerialName("unit_price") val unitPrice: String? = null,
    @SerialName("customer_name") val customerName: String? = null,
    @SerialName("customer_phone") val customerPhone: String? = null,
    val note: String? = null,
)

// ---------------------------------------------------------------- blog comments

@Serializable
data class WebCommentRow(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val id: Long,
    @SerialName("post_title") val postTitle: String = "",
    @SerialName("author_name") val authorName: String = "",
    @SerialName("author_email") val authorEmail: String? = null,
    val content: String = "",
    @SerialName("is_reply") val isReply: Boolean = false,
    val likes: Int = 0,
    val status: String = "",
    @SerialName("status_label") val statusLabel: String = "",
    @SerialName("created_at") val createdAt: String? = null,
)

@Serializable
data class WebCommentList(val items: List<WebCommentRow> = emptyList(), val statuses: List<WebOption> = emptyList())

// ---------------------------------------------------------------- website content

/** One field of a content kind, as the server describes it. kind: text, long, int, bool, date, url, email, enum. */
@Serializable
data class WebField(
    val name: String,
    val kind: String = "text",
    val max: Int? = null,
    val min: Int? = null,
    val required: Boolean = false,
    val options: List<String>? = null,
    val bangla: Boolean = false,
)

@Serializable
data class WebContentType(
    val type: String,
    val label: String = "",
    @SerialName("title_field") val titleField: String = "title",
    @SerialName("can_create") val canCreate: Boolean = false,
    val fields: List<WebField> = emptyList(),
    val pictures: List<String> = emptyList(),
    val readonly: List<String> = emptyList(),
)

@Serializable
data class WebContentTypes(val types: List<WebContentType> = emptyList())

@Serializable
data class WebContentList(val items: List<JsonObject> = emptyList())

@Serializable
data class WebContentItemResponse(
    val item: JsonObject = JsonObject(emptyMap()),
    @SerialName("can_edit") val canEdit: Boolean = false,
    @SerialName("can_delete") val canDelete: Boolean = false,
    val message: String? = null,
)

@Serializable
data class WebConfirmRequest(val confirm: String)

@Serializable
data class WebSettingsResponse(
    @SerialName("company_id") val companyId: Long = 0,
    @SerialName("company_name") val companyName: String = "",
    val settings: JsonObject = JsonObject(emptyMap()),
    val fields: List<WebField> = emptyList(),
    @SerialName("can_edit") val canEdit: Boolean = false,
)

// ---------------------------------------------------------------- staff sheets

@Serializable
data class WebSheet(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val id: Long,
    val title: String = "",
    val visibility: String = "team",
    @SerialName("visibility_label") val visibilityLabel: String = "",
    val rows: Int = 0,
    val cols: Int = 0,
    @SerialName("owner_name") val ownerName: String? = null,
    @SerialName("updated_by_name") val updatedByName: String? = null,
    @SerialName("is_mine") val isMine: Boolean = false,
    @SerialName("can_delete") val canDelete: Boolean = false,
    @SerialName("updated_at") val updatedAt: String = "",
    /** The grid as the website keeps it: {columns: [...], data: [[...]], ...}. Only on one sheet. */
    val data: JsonObject? = null,
)

@Serializable
data class WebSheetList(
    val items: List<WebSheet> = emptyList(),
    val templates: List<WebOption> = emptyList(),
    val visibilities: List<WebOption> = emptyList(),
)

@Serializable
data class WebSheetResponse(val sheet: WebSheet)

@Serializable
data class WebNewSheetRequest(val title: String, val template: String, val visibility: String)

// ---------------------------------------------------------------- JSON helpers

/** The text of a JSON value as a form shows it ("" for null). */
fun JsonObject.text(key: String): String = when (val v = this[key]) {
    null, is JsonNull -> ""
    is JsonPrimitive -> v.contentOrNull.orEmpty()
    else -> v.toString()
}

fun JsonObject.flag(key: String): Boolean = (this[key] as? JsonPrimitive)?.booleanOrNull ?: false

fun JsonObject.long(key: String): Long = (this[key] as? JsonPrimitive)?.longOrNull ?: 0L

fun JsonElement?.plain(): String = when (this) {
    null, is JsonNull -> ""
    is JsonPrimitive -> contentOrNull.orEmpty()
    else -> toString()
}

// ================================================================ a product's website part (websites/products/…)

@Serializable
data class WebSpec(
    val label: String = "",
    @SerialName("label_bn") val labelBn: String? = null,
    val value: String = "",
    @SerialName("value_bn") val valueBn: String? = null,
)

@Serializable
data class WebGalleryPicture(val path: String = "", val url: String? = null)

@Serializable
data class WebProductDocument(val title: String = "", val kind: String = "")

@Serializable
data class WebProduct(
    @SerialName("company_id") val companyId: Long = 0,
    @SerialName("company_name") val companyName: String = "",
    val id: Long = 0,
    val name: String = "",
    val slug: String? = null,
    val brand: String? = null,
    @SerialName("model_number") val modelNumber: String? = null,
    @SerialName("availability_mode") val availabilityMode: String = "auto",
    @SerialName("availability_options") val availabilityOptions: List<WebOption> = emptyList(),
    @SerialName("show_price") val showPrice: Boolean = true,
    @SerialName("is_preorder") val isPreorder: Boolean = false,
    @SerialName("short_description") val shortDescription: String? = null,
    @SerialName("short_description_bn") val shortDescriptionBn: String? = null,
    @SerialName("lead_time") val leadTime: String? = null,
    @SerialName("lead_time_bn") val leadTimeBn: String? = null,
    @SerialName("moq_text") val moqText: String? = null,
    @SerialName("moq_text_bn") val moqTextBn: String? = null,
    @SerialName("meta_title") val metaTitle: String? = null,
    @SerialName("meta_title_bn") val metaTitleBn: String? = null,
    @SerialName("meta_description") val metaDescription: String? = null,
    @SerialName("meta_description_bn") val metaDescriptionBn: String? = null,
    val specs: List<WebSpec> = emptyList(),
    val gallery: List<WebGalleryPicture> = emptyList(),
    @SerialName("max_gallery") val maxGallery: Int = 10,
    val documents: List<WebProductDocument> = emptyList(),
    @SerialName("can_update") val canUpdate: Boolean = false,
    val message: String? = null,
)

/** The address of a picture put inside a blog article (websites/content/blog_posts/…/inline-picture). */
@Serializable
data class WebInlinePicture(val url: String = "", val message: String? = null)
