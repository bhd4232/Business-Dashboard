package com.zamzamint.ims.data

import kotlinx.serialization.json.Json
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

class ApiJsonRoleSplitTest {

    // Exact same Json configuration used by ApiFactory in Api.kt.
    private val json = Json {
        ignoreUnknownKeys = true
        explicitNulls = false
        coerceInputValues = true
    }

    @Test
    fun decodesAppUserWithRoleSplitFields() {
        val payload = """
            {
              "id": 7,
              "name": "Tariqul Islam",
              "role": "office",
              "is_owner": true,
              "erp_role": "Managing Director",
              "has_ims_access": false,
              "permissions": ["orders.view", "inventory.edit"],
              "companies": [
                {"id": 1, "name": "ZamZam International"}
              ]
            }
        """.trimIndent()

        val user = json.decodeFromString<AppUser>(payload)

        assertEquals(7L, user.id)
        assertEquals("Tariqul Islam", user.name)
        assertEquals(AppRole.Office, user.role)
        assertTrue(user.isOwner)
        assertEquals("Managing Director", user.erpRole)
        assertFalse(user.hasImsAccess)
        assertEquals(listOf("orders.view", "inventory.edit"), user.permissions)
        assertEquals(listOf(CompanyRef(1L, "ZamZam International")), user.companies)
    }

    @Test
    fun decodesLegacyMinimalAppUserWithoutRoleSplitFields() {
        val payload = """
            {
              "id": 12,
              "name": "Karim Uddin",
              "role": "investor"
            }
        """.trimIndent()

        val user = json.decodeFromString<AppUser>(payload)

        assertEquals(12L, user.id)
        assertEquals("Karim Uddin", user.name)
        assertEquals(AppRole.Investor, user.role)
        assertFalse(user.isOwner)
        assertNull(user.erpRole)
        assertTrue(user.hasImsAccess)
        assertTrue(user.permissions.isEmpty())
        assertTrue(user.companies.isEmpty())
    }

    @Test
    fun canOpenExecutiveDependsOnOfficeRoleAndOwnerOrImsAccess() {
        val ownerOnly = AppUser(
            id = 1L,
            name = "Owner",
            role = AppRole.Office,
            isOwner = true,
            hasImsAccess = false,
        )
        val staffWithIms = AppUser(
            id = 2L,
            name = "IMS Staff",
            role = AppRole.Office,
            isOwner = false,
            hasImsAccess = true,
        )
        val staffWithoutIms = AppUser(
            id = 3L,
            name = "ERP Staff",
            role = AppRole.Office,
            isOwner = false,
            hasImsAccess = false,
        )
        val investorWithFlags = AppUser(
            id = 4L,
            name = "Investor",
            role = AppRole.Investor,
            isOwner = true,
            hasImsAccess = true,
        )

        assertTrue(ownerOnly.canOpenExecutive)
        assertTrue(staffWithIms.canOpenExecutive)
        assertFalse(staffWithoutIms.canOpenExecutive)
        assertFalse(investorWithFlags.canOpenExecutive)
    }

    @Test
    fun hasPermissionSupportsOwnerWildcardAndExplicitPermissions() {
        val owner = AppUser(
            id = 1L,
            name = "Owner",
            role = AppRole.Office,
            isOwner = true,
            permissions = emptyList(),
        )
        val wildcardStaff = AppUser(
            id = 2L,
            name = "Admin Staff",
            role = AppRole.Office,
            isOwner = false,
            permissions = listOf("*"),
        )
        val scopedStaff = AppUser(
            id = 3L,
            name = "Sales Staff",
            role = AppRole.Office,
            isOwner = false,
            permissions = listOf("orders.view", "customers.edit"),
        )

        assertTrue(owner.hasPermission("orders.approve"))
        assertTrue(owner.hasPermission("anything.else"))

        assertTrue(wildcardStaff.hasPermission("orders.approve"))
        assertTrue(wildcardStaff.hasPermission("reports.export"))

        assertTrue(scopedStaff.hasPermission("orders.view"))
        assertTrue(scopedStaff.hasPermission("customers.edit"))
        assertFalse(scopedStaff.hasPermission("orders.approve"))
    }

    @Test
    fun decodesProfileInfoWithAndWithoutRoleSplitFields() {
        val fullPayload = """
            {
              "name": "Nadia Islam",
              "role": "office",
              "is_owner": true,
              "erp_role": "Director",
              "phone": "01711000111",
              "email": "nadia@example.com"
            }
        """.trimIndent()

        val minimalPayload = """
            {
              "name": "Rahim Mia",
              "role": "investor"
            }
        """.trimIndent()

        val fullProfile = json.decodeFromString<ProfileInfo>(fullPayload)
        assertEquals("Nadia Islam", fullProfile.name)
        assertEquals(AppRole.Office, fullProfile.role)
        assertTrue(fullProfile.isOwner)
        assertEquals("Director", fullProfile.erpRole)
        assertEquals("01711000111", fullProfile.phone)
        assertEquals("nadia@example.com", fullProfile.email)

        val minimalProfile = json.decodeFromString<ProfileInfo>(minimalPayload)
        assertEquals("Rahim Mia", minimalProfile.name)
        assertEquals(AppRole.Investor, minimalProfile.role)
        assertFalse(minimalProfile.isOwner)
        assertNull(minimalProfile.erpRole)
        assertNull(minimalProfile.phone)
        assertNull(minimalProfile.email)
    }
}
