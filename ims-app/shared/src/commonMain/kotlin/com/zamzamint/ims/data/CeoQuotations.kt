package com.zamzamint.ims.data

import com.zamzamint.ims.platform.format
import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable

// ---------------------------------------------------------------- CEO Quotations (docs/mobile-app/CEO-QUOTATIONS-PLAN.md)

/** The CEO home card: open quotations now and this month's figures, over every company; null without crm.view. */
@Serializable
data class CeoQuotationsHome(
    @SerialName("open_count") val openCount: Int = 0,
    @SerialName("month_count") val monthCount: Int = 0,
    @SerialName("month_won_count") val monthWonCount: Int = 0,
    @SerialName("month_won_amount") val monthWonAmount: String = "0.00",
    val currency: String = "BDT",
)

/** What the person may do: open quotations, make one (crm.manage), open the order it became (sales.view). */
@Serializable
data class CeoQuotationCan(
    val view: Boolean = true,
    val create: Boolean = false,
    val orders: Boolean = false,
)

@Serializable
data class CeoQuotationCompany(
    val id: Long,
    val name: String,
    @SerialName("open_count") val openCount: Int = 0,
    /** A quotation can be made here (quotations.manage, Quotation portal on). */
    @SerialName("can_create") val canCreate: Boolean = false,
)

/** Retail (খুচরা) or wholesale (পাইকারি): how much was quoted and sold each way. */
@Serializable
data class CeoQuotationPriceType(
    val key: String,
    val label: String = "",
    val count: Int = 0,
    val amount: String = "0.00",
    @SerialName("won_count") val wonCount: Int = 0,
    @SerialName("sold_amount") val soldAmount: String = "0.00",
)

@Serializable
data class CeoQuotationTotals(
    val count: Int = 0,
    val amount: String = "0.00",
    @SerialName("waiting_count") val waitingCount: Int = 0,
    @SerialName("waiting_amount") val waitingAmount: String = "0.00",
    @SerialName("accepted_count") val acceptedCount: Int = 0,
    @SerialName("won_count") val wonCount: Int = 0,
    @SerialName("won_amount") val wonAmount: String = "0.00",
    @SerialName("lost_count") val lostCount: Int = 0,
    @SerialName("sold_amount") val soldAmount: String = "0.00",
    /** Became a sale ÷ (became a sale + lost); null until one got an answer. */
    @SerialName("win_percent") val winPercent: Double? = null,
)

/** One maker in "Who is making them". */
@Serializable
data class CeoQuotationMaker(
    val id: Long? = null,
    val name: String,
    val count: Int = 0,
    val amount: String = "0.00",
    @SerialName("won_count") val wonCount: Int = 0,
)

/** The order a quotation became (the ERP's "Convert to order"). */
@Serializable
data class CeoQuotationOrder(
    val id: Long,
    val number: String,
    val status: String,
    val total: String = "0.00",
)

@Serializable
data class CeoQuotationRow(
    val id: Long,
    val number: String,
    /** draft / sent / accepted / rejected / expired, or "won" once it became an order. */
    val status: String,
    @SerialName("status_label") val statusLabel: String = "",
    @SerialName("customer_name") val customerName: String? = null,
    val phone: String? = null,
    /** Who sent the customer (the staff portal's Reference). */
    val reference: String? = null,
    @SerialName("price_type") val priceType: String = "retail",
    @SerialName("price_type_label") val priceTypeLabel: String = "",
    val total: String = "0.00",
    @SerialName("created_at") val createdAt: String? = null,
    @SerialName("created_on") val createdOn: String = "",
    @SerialName("valid_until") val validUntil: String = "",
    @SerialName("created_by") val createdBy: String? = null,
    val order: CeoQuotationOrder? = null,
)

/** The CEO Quotations page: one company, the days picked. */
@Serializable
data class CeoQuotations(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String,
    val currency: String = "BDT",
    val companies: List<CeoQuotationCompany> = emptyList(),
    val period: String = "month",
    val from: String = "",
    val to: String = "",
    val status: String = "all",
    val can: CeoQuotationCan = CeoQuotationCan(),
    val totals: CeoQuotationTotals = CeoQuotationTotals(),
    @SerialName("by_price_type") val byPriceType: List<CeoQuotationPriceType> = emptyList(),
    @SerialName("by_staff") val byStaff: List<CeoQuotationMaker> = emptyList(),
    val items: List<CeoQuotationRow> = emptyList(),
)

@Serializable
data class CeoQuotationLine(
    val id: Long,
    val product: String,
    val sku: String? = null,
    val model: String? = null,
    val unit: String? = null,
    val variant: String? = null,
    val quantity: Int = 0,
    @SerialName("unit_price") val unitPrice: String = "0.00",
    val subtotal: String = "0.00",
)

@Serializable
data class CeoQuotationDetail(
    @SerialName("company_id") val companyId: Long,
    @SerialName("company_name") val companyName: String,
    val currency: String = "BDT",
    val can: CeoQuotationCan = CeoQuotationCan(),
    val id: Long,
    val number: String,
    val status: String,
    @SerialName("status_label") val statusLabel: String = "",
    @SerialName("customer_name") val customerName: String? = null,
    val phone: String? = null,
    val email: String? = null,
    val reference: String? = null,
    @SerialName("price_type") val priceType: String = "retail",
    @SerialName("price_type_label") val priceTypeLabel: String = "",
    @SerialName("customer_company") val customerCompany: String? = null,
    @SerialName("customer_address") val customerAddress: String? = null,
    @SerialName("customer_source_label") val customerSourceLabel: String? = null,
    @SerialName("required_by") val requiredBy: String? = null,
    @SerialName("payment_terms") val paymentTerms: String? = null,
    @SerialName("delivery_terms") val deliveryTerms: String? = null,
    val notes: String? = null,
    @SerialName("sent_on") val sentOn: String = "",
    val total: String = "0.00",
    @SerialName("created_on") val createdOn: String = "",
    @SerialName("valid_until") val validUntil: String = "",
    @SerialName("created_by") val createdBy: String? = null,
    val order: CeoQuotationOrder? = null,
    val discount: String = "0.00",
    val subtotal: String = "0.00",
    val lines: List<CeoQuotationLine> = emptyList(),
)

/** The days chip value the app keeps ("today", "week", "month", "range:2026-12-01:2026-12-26") as the server's query. */
internal fun quotationPeriodQuery(period: String): List<Pair<String, Any?>> {
    if (!period.startsWith("range:")) return listOf("period" to period)
    val parts = period.split(':')
    return if (parts.size == 3) listOf("period" to "range", "from" to parts[1], "to" to parts[2]) else listOf("period" to "month")
}

/** The sample pages ("Sample preview → Open as CEO"), with the server's rules on made-up quotations. */
internal object CeoQuotationSamples {
    private val companies = listOf(CeoQuotationCompany(2, "Noor Solar", 3, canCreate = true), CeoQuotationCompany(1, "ZamZam International", 1))

    private fun row(id: Long, number: String, status: String, label: String, name: String, phone: String, total: String, on: String, valid: String, by: String, ref: String?, type: String, order: CeoQuotationOrder? = null) =
        CeoQuotationRow(id, number, status, label, name, phone, ref, type, if (type == "wholesale") "Wholesale" else "Retail", total, null, on, valid, by, order)

    private val rows = listOf(
        row(11, "QT-20261226-0011", "sent", "Sent", "Abdul Karim", "01711000001", "185000.00", "26 Dec 2026", "05 Jan 2027", "Sumaiya", "Engineer Kamal", "retail"),
        row(10, "QT-20261225-0010", "won", "Became a sale", "Rahim Traders", "01811000002", "420000.00", "25 Dec 2026", "04 Jan 2027", "Sumaiya", null, "wholesale", CeoQuotationOrder(301, "NS-20261225-04", "confirmed", "420000.00")),
        row(9, "QT-20261224-0009", "draft", "Draft", "Salma Begum", "01911000003", "36500.00", "24 Dec 2026", "", "Rafiq", "Facebook page", "retail"),
        row(8, "QT-20261222-0008", "accepted", "Accepted", "Green Agro Farm", "01611000004", "910000.00", "22 Dec 2026", "01 Jan 2027", "Rafiq", "Mr. Habib (dealer)", "wholesale"),
        row(7, "QT-20261220-0007", "won", "Became a sale", "Hasan Electric", "01511000005", "128000.00", "20 Dec 2026", "30 Dec 2026", "Sumaiya", null, "retail", CeoQuotationOrder(288, "NS-20261221-02", "completed", "126500.00")),
        row(6, "QT-20261218-0006", "rejected", "Rejected", "Mitu Store", "01311000006", "54000.00", "18 Dec 2026", "28 Dec 2026", "Rafiq", null, "wholesale"),
        row(5, "QT-20261210-0005", "sent", "Sent", "Kamal Hossain", "01711000007", "72000.00", "10 Dec 2026", "20 Dec 2026", "Sumaiya", null, "retail"),
    )

    fun page(companyId: Long?, period: String, status: String, q: String): CeoQuotations {
        val company = companies.firstOrNull { it.id == companyId } ?: companies.first()
        val all = if (company.id == 2L) rows else rows.take(1).map { it.copy(id = 21, number = "QT-20261226-0021", customerName = "Nadia Gift House", phone = "01711000099", total = "15000.00") }
        val inDays = when (period) {
            "today" -> all.filter { it.createdOn == "26 Dec 2026" }
            "week" -> all.filter { it.id >= 9 || it.id == 21L }
            else -> all
        }
        val waiting = inDays.filter { it.status == "draft" || it.status == "sent" }
        val won = inDays.filter { it.status == "won" }
        val lost = inDays.filter { it.status == "rejected" || it.status == "expired" }
        val filtered = when (status) {
            "waiting" -> waiting
            "accepted" -> inDays.filter { it.status == "accepted" }
            "won" -> won
            "lost" -> lost
            else -> inDays
        }.filter { q.isBlank() || listOf(it.number, it.customerName.orEmpty(), it.phone.orEmpty()).any { f -> f.contains(q, ignoreCase = true) } }
        fun sum(list: List<CeoQuotationRow>) = money(list.sumOf { it.total.toDouble() })
        val answered = won.size + lost.size
        return CeoQuotations(
            companyId = company.id,
            companyName = company.name,
            companies = companies,
            period = if (period.startsWith("range:")) "range" else period,
            status = status,
            can = CeoQuotationCan(view = true, create = true, orders = true),
            totals = CeoQuotationTotals(
                count = inDays.size,
                amount = sum(inDays),
                waitingCount = waiting.size,
                waitingAmount = sum(waiting),
                acceptedCount = inDays.count { it.status == "accepted" },
                wonCount = won.size,
                wonAmount = sum(won),
                lostCount = lost.size,
                soldAmount = money(won.sumOf { it.order?.total?.toDouble() ?: 0.0 }),
                winPercent = if (answered > 0) won.size * 100.0 / answered else null,
            ),
            byPriceType = listOf("retail" to "Retail", "wholesale" to "Wholesale").map { (key, label) ->
                val list = inDays.filter { it.priceType == key }
                val sold = list.filter { it.status == "won" }
                CeoQuotationPriceType(key, label, list.size, sum(list), sold.size, money(sold.sumOf { it.order?.total?.toDouble() ?: 0.0 }))
            },
            byStaff = inDays.groupBy { it.createdBy ?: "—" }.map { (name, list) ->
                CeoQuotationMaker(null, name, list.size, sum(list), list.count { it.status == "won" })
            }.sortedByDescending { it.amount.toDouble() },
            items = filtered,
        )
    }

    fun detail(companyId: Long, id: Long): CeoQuotationDetail {
        val company = companies.firstOrNull { it.id == companyId } ?: companies.first()
        val row = rows.firstOrNull { it.id == id } ?: rows.first()
        val total = row.total.toDouble()
        val lines = listOf(
            CeoQuotationLine(1, "Solar Panel 550W Mono", "SP-550", "Mono PERC", "pcs", null, 4, money(total * 0.6 / 4), money(total * 0.6)),
            CeoQuotationLine(2, "Hybrid Inverter 5kW", "INV-5K", null, "pcs", null, 1, money(total * 0.3), money(total * 0.3)),
            CeoQuotationLine(3, "Lithium Battery 100Ah", "BAT-100", null, "pcs", "48V", 1, money(total * 0.1), money(total * 0.1)),
        )
        return CeoQuotationDetail(
            companyId = company.id, companyName = company.name, can = CeoQuotationCan(true, true, true),
            id = row.id, number = row.number, status = row.status, statusLabel = row.statusLabel,
            customerName = row.customerName, phone = row.phone, reference = row.reference, priceType = row.priceType, priceTypeLabel = row.priceTypeLabel,
            paymentTerms = "50% advance, balance on delivery", deliveryTerms = "Delivered to customer site", requiredBy = "Within 2 weeks",
            total = row.total, createdOn = row.createdOn,
            validUntil = row.validUntil, createdBy = row.createdBy, order = row.order,
            discount = "0.00", subtotal = row.total, lines = lines,
        )
    }

    val home = CeoQuotationsHome(openCount = 4, monthCount = 7, monthWonCount = 2, monthWonAmount = "546500.00")

    private fun money(v: Double): String = String.format(com.zamzamint.ims.platform.time.Locale.US, "%.2f", v)
}
