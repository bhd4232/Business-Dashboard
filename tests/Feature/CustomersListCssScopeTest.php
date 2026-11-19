<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Owner report 2026-11-18: on a computer the Customers LIST showed blank rows (no header, no cells). The rules that turn the
 * Order History on a customer's page into a card list (hide the table header, hide every cell, make rows blocks) were written
 * for `.fi-resource-customers`, which is the whole Customers resource, so they hid the list table as well. They belong to the
 * relation manager only.
 */
class CustomersListCssScopeTest extends TestCase
{
    public function test_the_order_history_card_rules_never_reach_the_customers_list_table(): void
    {
        $css = (string) file_get_contents(resource_path('css/filament/admin/theme.css'));

        // `.fi-resource-customers .fi-ta-…` (with or without `.dark` in front) would match the list page too.
        $this->assertSame(
            0,
            preg_match_all('/^\s*(?:\.dark )?\.fi-resource-customers \.fi-ta-/m', $css, $matches),
            'A Customers rule on a table part that is not scoped: '.json_encode($matches[0] ?? []),
        );

        // The order-history rules are still there, scoped to the relation manager.
        $this->assertStringContainsString('.fi-resource-customers .fi-resource-relation-manager .fi-ta-row > td {', $css);
        $this->assertStringContainsString('.fi-resource-customers .fi-resource-relation-manager .fi-ta-table > thead', $css);
    }
}
