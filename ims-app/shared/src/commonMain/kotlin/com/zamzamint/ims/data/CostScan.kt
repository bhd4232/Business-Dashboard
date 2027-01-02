package com.zamzamint.ims.data

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable

/**
 * Accounts → "Record a cost" read from a receipt photo (ERP audit A4): the website's Smart Scan. [status] is
 * pending / processing (ask again), ready ([lines] read), failed ([error] says why) or published (already saved).
 */
@Serializable
data class CostScan(
    val id: Long = 0,
    val status: String = "pending",
    val error: String? = null,
    val lines: List<CostScanLine> = emptyList(),
) {
    val reading: Boolean get() = status == "pending" || status == "processing"
    val ready: Boolean get() = status == "ready" && lines.isNotEmpty()
}

@Serializable
data class CostScanLine(
    val date: String? = null,
    val description: String? = null,
    val amount: String? = null,
    @SerialName("category_id") val categoryId: Long? = null,
    @SerialName("new_category") val newCategory: String? = null,
    val reference: String? = null,
    val note: String? = null,
)

/** Saving: every line paid from [accountId]; a one-line scan also takes the form's own fields. */
@Serializable
data class CostScanSave(
    @SerialName("account_id") val accountId: Long?,
    val amount: String? = null,
    val date: String? = null,
    @SerialName("expense_category_id") val categoryId: Long? = null,
    @SerialName("new_category") val newCategory: String? = null,
    val note: String? = null,
)
