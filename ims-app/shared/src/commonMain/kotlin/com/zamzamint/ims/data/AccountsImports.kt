package com.zamzamint.ims.data

import com.zamzamint.ims.platform.format
import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable

// ---------------------------------------------------------------- Accounts phase 2: import money (ACCOUNTS-PLAN.md "ধাপ ২")

@Serializable
data class ImportMoneyCan(
    /** Buying price and cost per piece are cost-price figures (User::canSeeCostPrice()). */
    @SerialName("cost_price") val costPrice: Boolean = false,
)

@Serializable
data class ImportMoneyCompany(val id: Long, val name: String)

@Serializable
data class ImportMoneyTotals(
    @SerialName("open_count") val openCount: Int = 0,
    @SerialName("open_total") val openTotal: String = "0.00",
    val paid: String = "0.00",
    val due: String = "0.00",
    @SerialName("due_count") val dueCount: Int = 0,
)

@Serializable
data class ImportMoneyRow(
    val id: Long,
    val number: String,
    val supplier: String? = null,
    val date: String = "",
    val status: String = "",
    @SerialName("status_label") val statusLabel: String = "",
    @SerialName("lc_stage_label") val lcStageLabel: String? = null,
    val total: String = "0.00",
    val paid: String = "0.00",
    val due: String = "0.00",
)

/** Accounts → Import money: the imports of one company with what each costs, what was paid and what is due. */
@Serializable
data class ImportMoneyList(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String,
    val currency: String = "BDT",
    val companies: List<ImportMoneyCompany> = emptyList(),
    /** open (on the way), due (money still owed), all (not cancelled). */
    val filter: String = "open",
    val can: ImportMoneyCan = ImportMoneyCan(),
    val totals: ImportMoneyTotals = ImportMoneyTotals(),
    val items: List<ImportMoneyRow> = emptyList(),
)

@Serializable
data class ImportMoneyFigures(
    val subtotal: String = "0.00",
    val discount: String = "0.00",
    val vat: String = "0.00",
    val total: String = "0.00",
    val paid: String = "0.00",
    val due: String = "0.00",
)

@Serializable
data class ImportCostLine(val label: String, val amount: String = "0.00")

@Serializable
data class ImportLcLine(
    val label: String,
    @SerialName("paid_by") val paidBy: String = "",
    val amount: String = "0.00",
    @SerialName("paid_on") val paidOn: String = "",
)

/** The LC file's landed-cost sheet (the web Trade "Landed cost" page). */
@Serializable
data class ImportLcSheet(
    val id: Long,
    val stage: String = "",
    @SerialName("stage_label") val stageLabel: String = "",
    val rate: Double? = null,
    @SerialName("goods_usd") val goodsUsd: String = "0.00",
    @SerialName("goods_bdt") val goodsBdt: String = "0.00",
    val lines: List<ImportLcLine> = emptyList(),
    val costs: String = "0.00",
    val total: String = "0.00",
    /** Null without the cost-price permission. */
    @SerialName("per_unit") val perUnit: String? = null,
    val applied: Boolean = false,
)

@Serializable
data class ImportItemMoney(
    val id: Long,
    val product: String,
    val quantity: Int = 0,
    /** The next three are null without the cost-price permission. */
    @SerialName("unit_cost") val unitCost: String? = null,
    @SerialName("landed_unit_cost") val landedUnitCost: String? = null,
    @SerialName("lc_landed_unit") val lcLandedUnit: String? = null,
    @SerialName("selling_price") val sellingPrice: String? = null,
)

@Serializable
data class ImportMoneyDetail(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String,
    val currency: String = "BDT",
    val can: ImportMoneyCan = ImportMoneyCan(),
    val id: Long,
    val number: String,
    val supplier: String? = null,
    val date: String = "",
    val status: String = "",
    @SerialName("status_label") val statusLabel: String = "",
    @SerialName("lc_stage_label") val lcStageLabel: String? = null,
    @SerialName("payment_method") val paymentMethod: String? = null,
    val money: ImportMoneyFigures = ImportMoneyFigures(),
    val costs: List<ImportCostLine> = emptyList(),
    @SerialName("costs_total") val costsTotal: String = "0.00",
    @SerialName("landed_total") val landedTotal: String = "0.00",
    val lc: ImportLcSheet? = null,
    val items: List<ImportItemMoney> = emptyList(),
)

/** Sample pages ("Sample preview → Open as CEO"), figures shaped as the server's. */
internal object ImportMoneySamples {
    private val companies = listOf(ImportMoneyCompany(1, "Tasnim Net Industry"), ImportMoneyCompany(2, "Noor Solar"))

    private val rows = listOf(
        ImportMoneyRow(41, "PO-2026-041", "Ningbo Machinery Co.", "01 Dec 2026", "chittagong_arrived", "Chittagong arrived", "Port clearance", "4520000.00", "3620000.00", "900000.00"),
        ImportMoneyRow(43, "PO-2026-043", "Guangzhou Textile Parts", "22 Nov 2026", "in_transit_to_warehouse", "On the way to warehouse", null, "1340000.00", "1140000.00", "200000.00"),
        ImportMoneyRow(39, "PO-2026-039", "Xiamen Industrial Co.", "05 Nov 2026", "received", "Received", "Cleared", "3200000.00", "3200000.00", "0.00"),
    )

    fun list(companyId: Long?, filter: String): ImportMoneyList {
        val company = companies.firstOrNull { it.id == companyId } ?: companies.first()
        val all = if (company.id == 1L) rows else emptyList()
        val open = all.filter { it.status != "received" }
        val shown = when (filter) {
            "due" -> all.filter { (it.due.toDoubleOrNull() ?: 0.0) > 0.0 }
            "all" -> all
            else -> open
        }
        fun sum(list: List<ImportMoneyRow>, f: (ImportMoneyRow) -> String) = money(list.sumOf { f(it).toDouble() })
        return ImportMoneyList(
            companyId = company.id, companyName = company.name, companies = companies, filter = filter,
            can = ImportMoneyCan(costPrice = true),
            totals = ImportMoneyTotals(open.size, sum(open) { it.total }, sum(open) { it.paid }, sum(all) { it.due }, all.count { (it.due.toDoubleOrNull() ?: 0.0) > 0.0 }),
            items = shown,
        )
    }

    fun detail(companyId: Long, id: Long): ImportMoneyDetail {
        val company = companies.firstOrNull { it.id == companyId } ?: companies.first()
        val r = rows.firstOrNull { it.id == id } ?: rows.first()
        return ImportMoneyDetail(
            companyId = company.id, companyName = company.name, can = ImportMoneyCan(costPrice = true),
            id = r.id, number = r.number, supplier = r.supplier, date = r.date, status = r.status, statusLabel = r.statusLabel,
            lcStageLabel = r.lcStageLabel, paymentMethod = "LC at sight",
            money = ImportMoneyFigures("4200000.00", "0.00", "0.00", r.total, r.paid, r.due),
            costs = listOf(ImportCostLine("Duty", "210000.00"), ImportCostLine("C&F", "65000.00"), ImportCostLine("Truck", "30000.00"), ImportCostLine("Load & Unload", "15000.00")),
            costsTotal = "320000.00",
            landedTotal = r.total,
            lc = ImportLcSheet(
                id = 9, stage = "port_clearance", stageLabel = "Port clearance", rate = 120.0, goodsUsd = "35000.00", goodsBdt = "4200000.00",
                lines = listOf(
                    ImportLcLine("Bank charges, LC commission, SWIFT", "Bank", "42000.00", "03 Dec 2026"),
                    ImportLcLine("Customs duty, AIT, ATV, RD", "C&F agent", "210000.00", "18 Dec 2026"),
                    ImportLcLine("Truck fare", "Owner", "30000.00", ""),
                ),
                costs = "282000.00", total = "4482000.00", perUnit = "448200.00", applied = false,
            ),
            items = listOf(
                ImportItemMoney(1, "Circular Knitting Machine 30\"", 6, "420000.00", "452000.00", "448200.00", "560000.00"),
                ImportItemMoney(2, "Positive Feeder Set", 4, "420000.00", "452000.00", "448200.00", "520000.00"),
            ),
        )
    }

    private fun money(v: Double): String = String.format(com.zamzamint.ims.platform.time.Locale.US, "%.2f", v)
}
