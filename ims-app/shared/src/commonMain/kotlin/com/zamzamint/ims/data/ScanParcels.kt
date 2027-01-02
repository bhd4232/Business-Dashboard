package com.zamzamint.ims.data

import com.zamzamint.ims.*
import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable

/** Orders → scan parcels (ERP audit A5): the website's Scan parcels lookup and batch move. */
@Serializable
data class ScanParcelsFind(
    val stages: List<ScanStage> = emptyList(),
    val order: ScanParcelRow? = null,
)

@Serializable
data class ScanStage(val key: String, val label: String)

@Serializable
data class ScanParcelRow(
    val id: Long,
    @SerialName("order_number") val orderNumber: String = "",
    @SerialName("customer_name") val customerName: String = "",
    val stage: String = "",
    @SerialName("stage_label") val stageLabel: String = "",
    @SerialName("total_amount") val totalAmount: String = "0.00",
)

@Serializable
data class ScanParcelsMove(@SerialName("order_ids") val orderIds: List<Long>, val stage: String)

@Serializable
data class ScanParcelsMoved(
    val message: String? = null,
    val moved: List<Long> = emptyList(),
    val skipped: List<String> = emptyList(),
)

/** Sample mode: the stages only (a scan or a move is refused, as every change is in sample mode). */
object ScanParcelsSamples {
    val find: ScanParcelsFind
        get() = ScanParcelsFind(
            stages = listOf(
                ScanStage("confirmed", com.zamzamint.ims.platform.Strings.get(Res.string.stat_confirmed)),
                ScanStage("processing", com.zamzamint.ims.platform.Strings.get(Res.string.staff_stage_processing)),
                ScanStage("shipping", com.zamzamint.ims.platform.Strings.get(Res.string.stat_shipping)),
                ScanStage("completed", com.zamzamint.ims.platform.Strings.get(Res.string.stat_completed)),
            ),
        )
}

/**
 * Orders → scan → Returned (ERP audit A5, part 2): the website's Scan returns. [state]: check (count the pieces),
 * mark (mark it Returned with a reason first), checked / cancelled (only the parcel to confirm), closed (nothing to do).
 */
@Serializable
data class ReturnScan(
    val order: ScanParcelRow,
    val state: String = "closed",
    val lines: List<ReturnScanLine> = emptyList(),
    @SerialName("expected_parcels") val expectedParcels: Int = 0,
    @SerialName("can_stock") val canStock: Boolean = false,
    val message: String? = null,
)

@Serializable
data class ReturnScanLine(
    @SerialName("item_id") val itemId: Long,
    val label: String = "",
    val sold: Int = 0,
    val back: Int = 0,
    val remaining: Int = 0,
)

@Serializable
data class ReturnScanMark(val reason: String)

@Serializable
data class ReturnScanCount(val lines: List<ReturnScanCounted>)

@Serializable
data class ReturnScanCounted(@SerialName("item_id") val itemId: Long, val good: Int, val damaged: Int)
