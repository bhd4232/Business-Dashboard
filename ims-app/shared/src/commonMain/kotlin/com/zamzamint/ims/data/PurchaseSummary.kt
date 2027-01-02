package com.zamzamint.ims.data

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable

/*
 * "ক্রয় সামারি" (owner 2027-01-02): one month's buying, in the style of the one-page purchase report the
 * CEO liked — one big figure, a few picture cards, a small table. GET office/accounts/purchase-summary
 * (OfficeAccountsImportsController::summary, App\Ims\Accounts\PurchaseSummary). Every figure is the server's:
 * goods = item subtotal, import cost = the ERP's allocated China-to-BD cost, total = both.
 */

@Serializable
data class PurchaseSummary(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String = "",
    val companies: List<ImportMoneyCompany> = emptyList(),
    val currency: String = "BDT",
    /** Y-m of the month shown. */
    val month: String = "",
    /** Months to pick from (Y-m, newest first). */
    val months: List<String> = emptyList(),
    val total: String = "0.00",
    val goods: String = "0.00",
    val extra: String = "0.00",
    @SerialName("purchase_count") val purchaseCount: Int = 0,
    @SerialName("on_the_way") val onTheWay: Int = 0,
    val purchases: List<String> = emptyList(),
    val groups: List<PurchaseGroup> = emptyList(),
)

/** One card: things of one category (or the smaller ones put together, key "rest"). */
@Serializable
data class PurchaseGroup(
    val key: String,
    val name: String = "",
    val kinds: Int = 0,
    val pieces: Int = 0,
    val goods: String = "0.00",
    val extra: String = "0.00",
    val total: String = "0.00",
    @SerialName("image_url") val imageUrl: String? = null,
    val items: List<PurchaseGroupItem> = emptyList(),
    val costs: List<PurchaseGroupCost> = emptyList(),
)

@Serializable
data class PurchaseGroupItem(
    val name: String = "",
    val unit: String = "pcs",
    val quantity: Int = 0,
    val amount: String = "0.00",
    @SerialName("image_url") val imageUrl: String? = null,
)

@Serializable
data class PurchaseGroupCost(val label: String = "", val amount: String = "0.00")

/**
 * The "ক্রয় সামারি" card on the CEO home (owner 2027-01-02): this month's buying over every company the person
 * opens in the home's currency. Null in CeoHome for someone who may not see buying prices.
 */
@Serializable
data class PurchaseHomeCard(
    val month: String = "",
    val total: String = "0.00",
    @SerialName("purchase_count") val purchaseCount: Int = 0,
    @SerialName("on_the_way") val onTheWay: Int = 0,
    val companies: Int = 0,
)

/** Made-up figures for sample mode (shown with the "SAMPLE DATA" badge); never a real company's. */
object PurchaseSummarySamples {
    /** The home card: the same money as this month's sample page, so the card and the page agree. */
    fun home(): PurchaseHomeCard {
        val now = com.zamzamint.ims.platform.time.LocalDate.now()
        return PurchaseHomeCard("${now.year}-${now.monthValue.toString().padStart(2, '0')}", "2643050.00", purchaseCount = 3, onTheWay = 1, companies = 1)
    }

    fun page(companyId: Long?, month: String?): PurchaseSummary {
        val now = com.zamzamint.ims.platform.time.LocalDate.now()
        val thisMonth = "${now.year}-${now.monthValue.toString().padStart(2, '0')}"
        val months = (0 until 4).map { back ->
            var y = now.year
            var m = now.monthValue - back
            while (m < 1) { m += 12; y -= 1 }
            "$y-${m.toString().padStart(2, '0')}"
        }
        val shown = month?.takeIf { it in months } ?: thisMonth
        val groups = listOf(
            PurchaseGroup(
                "c1", "Solar panels", kinds = 2, pieces = 120, goods = "1440000.00", extra = "312500.00", total = "1752500.00",
                items = listOf(
                    PurchaseGroupItem("Mono panel 550 W", quantity = 80, amount = "1040000.00"),
                    PurchaseGroupItem("Mono panel 450 W", quantity = 40, amount = "400000.00"),
                ),
                costs = listOf(PurchaseGroupCost("C&F", "296000.00"), PurchaseGroupCost("Truck", "16500.00")),
            ),
            PurchaseGroup(
                "c2", "Inverters", kinds = 1, pieces = 25, goods = "625000.00", extra = "94000.00", total = "719000.00",
                items = listOf(PurchaseGroupItem("Hybrid inverter 5 kW", quantity = 25, amount = "625000.00")),
                costs = listOf(PurchaseGroupCost("Duty", "94000.00")),
            ),
            PurchaseGroup(
                "c3", "Cables and connectors", kinds = 6, pieces = 900, goods = "118000.00", extra = "7200.00", total = "125200.00",
                items = listOf(
                    PurchaseGroupItem("Solar cable 6 mm", unit = "m", quantity = 500, amount = "60000.00"),
                    PurchaseGroupItem("MC4 connector", quantity = 300, amount = "30000.00"),
                    PurchaseGroupItem("Cable tie pack", quantity = 60, amount = "9000.00"),
                    PurchaseGroupItem("Fuse holder", quantity = 20, amount = "8000.00"),
                    PurchaseGroupItem("Breaker 32 A", quantity = 12, amount = "7800.00"),
                    PurchaseGroupItem("Earthing rod", quantity = 8, amount = "3200.00"),
                ),
                costs = listOf(PurchaseGroupCost("C&F", "7200.00")),
            ),
            PurchaseGroup(
                "rest", "Other things", kinds = 14, pieces = 74, goods = "46350.00", extra = "0.00", total = "46350.00",
                items = listOf(PurchaseGroupItem("Tool kit", quantity = 10, amount = "18000.00"), PurchaseGroupItem("Safety gloves", quantity = 64, amount = "28350.00")),
            ),
        )
        return PurchaseSummary(
            companyId = companyId ?: 1, companyName = "ZamZam International", currency = "BDT",
            month = shown, months = months,
            total = "2643050.00", goods = "2229350.00", extra = "413700.00",
            purchaseCount = 3, onTheWay = 1, purchases = listOf("PO-2027-001", "PO-2027-002", "PO-2027-003"),
            groups = if (shown == thisMonth) groups else groups.take(2),
        ).let { if (shown == thisMonth) it else it.copy(total = "2471500.00", goods = "2065000.00", extra = "406500.00", purchaseCount = 2, onTheWay = 0) }
    }
}
