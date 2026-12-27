package com.zamzamint.ims.data

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable

/*
 * Accounts Center phase 3 (docs/mobile-app/ACCOUNTS-PLAN.md "ধাপ ৩: Voucher"): the vouchers waiting for a
 * decision and the web Voucher list's Verify / Approve / Reject (OfficeAccountsVouchersController).
 * Every amount is the server's; `can` says which buttons the ERP allows for this person and this voucher.
 */

@Serializable
data class VoucherCan(val verify: Boolean = false, val approve: Boolean = false, val reject: Boolean = false)

@Serializable
data class WaitingVoucher(
    val id: Long,
    val number: String = "",
    val type: String = "debit",
    @SerialName("type_label") val typeLabel: String = "",
    val status: String = "pending",
    @SerialName("status_label") val statusLabel: String = "",
    @SerialName("transaction_type") val transactionType: String? = null,
    @SerialName("transaction_type_label") val transactionTypeLabel: String? = null,
    val amount: String = "0.00",
    val account: String? = null,
    val party: String? = null,
    @SerialName("expense_category") val expenseCategory: String? = null,
    val purpose: String? = null,
    val remarks: String? = null,
    @SerialName("payment_method") val paymentMethod: String? = null,
    @SerialName("transaction_id") val transactionId: String? = null,
    @SerialName("submitted_by") val submittedBy: String? = null,
    @SerialName("verified_by") val verifiedBy: String? = null,
    @SerialName("created_at") val createdAt: String? = null,
    val attachments: Int = 0,
    @SerialName("rejection_reason") val rejectionReason: String? = null,
    /** A reseller's withdrawal: approved under Resellers → withdrawal requests, where its paying account is picked. */
    @SerialName("reseller_payout") val resellerPayout: Boolean = false,
    val can: VoucherCan = VoucherCan(),
) {
    val isCredit: Boolean get() = type == "credit"
    val isOpen: Boolean get() = status == "pending" || status == "verified"
}

@Serializable
data class WaitingVouchers(
    @SerialName("company_id") val companyId: Long = 0,
    @SerialName("company_name") val companyName: String = "",
    val currency: String = "BDT",
    val count: Int = 0,
    val amount: String = "0.00",
    val items: List<WaitingVoucher> = emptyList(),
)

@Serializable
data class VoucherDone(val message: String? = null, val voucher: WaitingVoucher)

@Serializable
data class VoucherRejectBody(val reason: String)

/** Clearly marked sample vouchers for the app's sample mode (nothing is saved there). */
object VoucherSamples {
    fun waiting(companyId: Long): WaitingVouchers = WaitingVouchers(
        companyId = companyId,
        companyName = "Sample Company",
        count = 2,
        amount = "45000.00",
        items = listOf(
            WaitingVoucher(
                2, "CV-SAMPLE-0002", "credit", "Credit Voucher", "pending", "Pending", "capital_investment", "Capital Investment",
                "25000.00", "Sample bank", null, null, "Sample owner's capital", null, "Bank", "SAMPLE-TXN-1",
                "Sample Accountant", null, "2026-12-23", 0, can = VoucherCan(verify = true, approve = false, reject = true),
            ),
            WaitingVoucher(
                3, "DV-SAMPLE-0003", "debit", "Debit Voucher", "verified", "Verified", "supplier_payment", "Supplier Payment",
                "20000.00", "Sample bKash", "Sample Supplier Ltd.", null, "Sample supplier payment", null, "Bkash", null,
                "Sample Accountant", "Sample Manager", "2026-12-26", 2, can = VoucherCan(verify = false, approve = true, reject = true),
            ),
        ),
    )
}
