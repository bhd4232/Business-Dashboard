package com.zamzamint.ims.data

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable

/**
 * Warehouse → Purchasing → Suppliers → one supplier (ERP audit A6 + A9): the web's Supplier Account
 * (App\Reports\SupplierStatement, worked out by SupplierAccountService), the goods receipts (GRN) it reads
 * from, and the payments. Every figure and label is the server's.
 */
@Serializable
data class SupplierAccount(
    @SerialName("company_id") val companyId: Long = 0,
    @SerialName("company_name") val companyName: String = "",
    val currency: String = "BDT",
    @SerialName("as_of") val asOf: String = "",
    val supplier: SupplierAccountHead = SupplierAccountHead(),
    val balance: String = "0.00",
    @SerialName("balance_note") val balanceNote: String = "",
    @SerialName("is_final") val isFinal: Boolean = true,
    val lines: List<SupplierAccountLine> = emptyList(),
    val products: List<SupplierAccountProduct> = emptyList(),
    @SerialName("more_products") val moreProducts: Int = 0,
    val receipts: List<SupplierReceipt> = emptyList(),
    @SerialName("receipts_total") val receiptsTotal: Int = 0,
    val payments: List<SupplierAccountPayment> = emptyList(),
)

@Serializable
data class SupplierAccountHead(
    val id: Long = 0,
    val name: String = "",
    @SerialName("company_label") val companyLabel: String? = null,
    val phone: String? = null,
)

@Serializable
data class SupplierAccountLine(val label: String = "", val value: String = "0.00", val strong: Boolean = false)

@Serializable
data class SupplierAccountProduct(
    val name: String = "",
    val received: Int = 0,
    val short: Int = 0,
    val damage: Int = 0,
    val sold: Int = 0,
    val outside: Int = 0,
    val taken: Int = 0,
    val stock: Int = 0,
    val value: String = "0.00",
    val difference: Int = 0,
)

/** One goods receipt (GRN): a delivery on one date. */
@Serializable
data class SupplierReceipt(
    val id: Long = 0,
    val number: String = "",
    val date: String? = null,
    val reference: String? = null,
    val lines: Int = 0,
    val pieces: Int = 0,
    val short: Int = 0,
    val damage: Int = 0,
    val value: String = "0.00",
    val opening: Boolean = false,
)

@Serializable
data class SupplierAccountPayment(
    val id: Long = 0,
    val number: String = "",
    val date: String? = null,
    val amount: String = "0.00",
    val method: String = "",
    val reference: String? = null,
)

/** Made-up figures for sample mode (shown with the "SAMPLE DATA" badge); the balance matches the list's. */
object SupplierAccountSamples {
    fun of(row: SupplierRow?): SupplierAccount {
        val balance = row?.balance?.toDoubleOrNull() ?: 0.0
        val given = 500000.0
        val value = balance + given
        fun m(v: Double) = ((kotlin.math.round(v * 100)) / 100.0).let { val s = it.toString(); if ('.' in s) s.substringBefore('.') + "." + s.substringAfter('.').padEnd(2, '0').take(2) else "$s.00" }
        return SupplierAccount(
            companyId = row?.companyId ?: 1, companyName = row?.companyName.orEmpty(), currency = row?.currency ?: "BDT", asOf = "",
            supplier = SupplierAccountHead(row?.id ?: 1, row?.name ?: "Supplier", row?.companyLabel, row?.phone),
            balance = m(balance),
            balanceNote = if (balance > 0) "We still owe the supplier" else "Settled",
            lines = listOf(
                SupplierAccountLine("Value of goods received", m(value)),
                SupplierAccountLine("Less: goods the supplier took from our stock", "0.00"),
                SupplierAccountLine("Less: customer advance the supplier collected", "0.00"),
                SupplierAccountLine("Value after deductions", m(value), strong = true),
                SupplierAccountLine("Cash we gave", m(given)),
                SupplierAccountLine("Shipping we paid", "0.00"),
                SupplierAccountLine("Ad cost we paid", "0.00"),
                SupplierAccountLine("Total we gave", m(given), strong = true),
                SupplierAccountLine("Supplier still gets from us", m(balance), strong = true),
            ),
            products = listOf(
                SupplierAccountProduct("Sample product A", received = 400, short = 6, damage = 3, sold = 310, stock = 81, value = m(value * 0.7)),
                SupplierAccountProduct("Sample product B", received = 120, short = 0, damage = 1, sold = 90, stock = 29, value = m(value * 0.3)),
            ),
            receipts = listOf(
                SupplierReceipt(2, "GRN-2026-0012", "2026-12-20", "Challan 118", lines = 2, pieces = 220, short = 2, damage = 1, value = m(value * 0.45)),
                SupplierReceipt(1, "GRN-2026-0007", "2026-11-28", null, lines = 2, pieces = 300, short = 4, damage = 3, value = m(value * 0.55)),
            ),
            receiptsTotal = 2,
            payments = listOf(SupplierAccountPayment(1, "SPAY-2026-014", "2026-12-21", m(given), "Bank Transfer", "TT-5521")),
        )
    }
}
