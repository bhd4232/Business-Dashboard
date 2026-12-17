<?php

namespace App\Support\StorefrontApi;

/**
 * The fixed labels of a machine's specification rows (`product_specs`) for the Tasneem Knit website (Tasneem move,
 * step 2a, docs/website-admin-move/tasneem-mapping.md). The website's old Machine model had a column for each; in the
 * ERP each one is a specification row with exactly this English label, so the website (and `GET /products?spec[…]=…`)
 * finds a row by its label, matched without regard to letter case. The website prints its own interface label for
 * each key in Bangla or English; a row's Bangla *value* is the row's own translation. Brand stays the product's own
 * `brand` column and availability its `availability_mode`.
 *
 * The import (`tasneem:import`, step 2b) writes the rows in this order; a field the old machine left empty gets no row.
 */
final class MachineSpecLabels
{
    /** Old Machine column => the label of its specification row. */
    public const LABELS = [
        'manufacturer' => 'Manufacturer',
        'machineType' => 'Machine type',
        'cylinderDiameter' => 'Cylinder diameter',
        'gauge' => 'Gauge',
        'feeders' => 'Feeders',
        'numberOfSystems' => 'Number of systems',
        'machineSpeed' => 'Machine speed',
        'fabricType' => 'Fabric type',
        'productionCapacity' => 'Production capacity',
        'application' => 'Application',
        'powerRequirement' => 'Power requirement',
        'dimensions' => 'Dimensions',
        'weight' => 'Weight',
        'origin' => 'Country of origin',
        'warranty' => 'Warranty',
    ];

    /** The rows a list of values is joined into (one item per line), e.g. the old `application` list. */
    public const LIST_SEPARATOR = "\n";
}
