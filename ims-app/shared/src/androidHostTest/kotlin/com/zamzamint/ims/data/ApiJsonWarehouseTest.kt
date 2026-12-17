package com.zamzamint.ims.data

import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNotNull
import org.junit.Assert.assertTrue
import org.junit.Test

class ApiJsonWarehouseTest {
    private val json = ApiFactory.json

    @Test
    fun decodesWarehouseHomeAndImportDetail() {
        val home = json.decodeFromString<WarehouseHome>(
            """
            {
              "ok": true,
              "in_transit_count": 4,
              "at_port_count": 1,
              "open_lc_count": 2,
              "stock_items_count": 142,
              "low_stock_count": 5,
              "active_shipments_count": 3,
              "can_imports": true,
              "can_lc": true,
              "can_landed_cost": true,
              "can_shipments": true,
              "can_stock": true,
              "can_suppliers": true,
              "active_imports": [
                {
                  "company_id": 1,
                  "company_name": "Tasneem",
                  "currency": "BDT",
                  "id": 41,
                  "purchase_number": "PO-2026-041",
                  "supplier_name": "Ningbo Machinery",
                  "status": "chittagong_arrived",
                  "status_label": "Chittagong arrived",
                  "step_index": 4,
                  "total_steps": 8,
                  "progress_percent": 50,
                  "in_transit": true,
                  "at_port": true
                }
              ]
            }
            """.trimIndent(),
        )
        assertEquals(4, home.inTransitCount)
        assertEquals(1, home.activeImports.size)
        assertEquals(50, home.activeImports.first().progressPercent)

        val detail = json.decodeFromString<WarehouseImportDetail>(
            """
            {
              "ok": true,
              "company_id": 1,
              "id": 41,
              "purchase_number": "PO-2026-041",
              "supplier_name": "Ningbo Machinery",
              "status": "chittagong_arrived",
              "step_index": 4,
              "total_steps": 8,
              "progress_percent": 50,
              "transport_mode": "sea",
              "can_update": true,
              "can_cancel": true,
              "next_status": {"key": "chittagong_unloaded", "label": "Port Unload"},
              "flow": [{"step_number": 4, "key": "chittagong_arrived", "label": "Chittagong arrived", "done": true, "current": true}],
              "documents": [{"type": "pi", "title": "Proforma Invoice (PI)", "ready": true}],
              "lc_file": {"id": 9, "lc_number": "LC-2026-009", "stage": "on_vessel", "stage_label": "On vessel", "can_landed_cost": true}
            }
            """.trimIndent(),
        )
        assertEquals("chittagong_unloaded", detail.nextStatus?.key)
        assertEquals(1, detail.documents.size)
        assertNotNull(detail.lcFile)
        assertTrue(detail.lcFile!!.canLandedCost)
    }

    @Test
    fun decodesLcDetailLandedCostAndShipments() {
        val lc = json.decodeFromString<WarehouseLcDetail>(
            """
            {
              "company_id": 1,
              "id": 9,
              "purchase_id": 41,
              "purchase_number": "PO-2026-041",
              "lc_number": "LC-2026-009",
              "stage": "on_vessel",
              "stage_label": "On vessel",
              "doc_status": "awaiting_docs",
              "doc_status_label": "Awaiting docs",
              "next_stage": {"key": "port_clearance", "label": "Port clearance"},
              "lc_value_usd": "35600.00",
              "can_landed_cost": true,
              "papers": [
                {"key": "drl", "title": "DRL", "ready": true, "missing": []},
                {"key": "shipment-advice", "title": "Shipment Advice", "ready": false, "missing": ["Cover note date"]}
              ]
            }
            """.trimIndent(),
        )
        assertEquals("port_clearance", lc.nextStage?.key)
        assertFalse(lc.papers[1].ready)
        assertEquals(1, lc.papers[1].missing.size)

        val landed = json.decodeFromString<WarehouseLandedCost>(
            """
            {
              "company_id": 1,
              "lc_file_id": 9,
              "goods_usd": "35600.00",
              "goods_bdt": "4289800.00",
              "costs": "50000.00",
              "total": "4339800.00",
              "quantity": 10,
              "per_unit": "433980.00",
              "can_apply": true,
              "lines": [{"id": 3, "kind": "duty", "label": "Customs duty", "source": "cnf_agent", "source_label": "C&F agent", "amount": "50000.00"}],
              "items": [{"product": "Knitting Machine", "quantity": 10, "share": "100.00", "landed_total": "4339800.00", "landed_unit": "433980.00", "current_cost": "1000.00"}]
            }
            """.trimIndent(),
        )
        assertTrue(landed.canApply)
        assertEquals("433980.00", landed.items.first().landedUnit)

        val ships = json.decodeFromString<WarehouseShipmentsResponse>(
            """
            {
              "can_update": true,
              "active_shipments_count": 1,
              "active_containers_count": 1,
              "shipments": [{"company_id": 1, "id": 5, "tracking_number": "SHP-1", "status": "in_transit", "status_label": "In Transit"}],
              "containers": [{"company_id": 1, "id": 6, "container_number": "MSKU-1", "status": "customs", "status_label": "Customs", "shipments_count": 1}]
            }
            """.trimIndent(),
        )
        assertEquals("SHP-1", ships.shipments.first().trackingNumber)
        assertEquals("MSKU-1", ships.containers.first().containerNumber)
    }
}
