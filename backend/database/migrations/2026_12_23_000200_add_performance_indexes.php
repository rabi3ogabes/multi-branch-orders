<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 9: composite indexes for the hot queries found in the load review.
 *
 * Foreign keys get no index of their own on PostgreSQL or SQLite, so the
 * child tables read by parent (order items by order, options by group…)
 * get one here. Every index is a plain B-tree that SQLite and PostgreSQL
 * both build. The PostGIS GiST indexes (branch location and zone) stay in
 * 2026_12_16_000200; live driver search uses Redis GEO in production and a
 * bounding box on the B-tree below otherwise, so no further GiST is needed.
 */
return new class extends Migration
{
    /**
     * table => [index name => columns, …]
     *
     * @var array<string, array<string, list<string>>>
     */
    private const INDEXES = [
        'orders' => [
            // Branch order lists newest first, report date windows
            // (branch_id IN … AND created_at range), control tower snapshot.
            'orders_branch_created_index' => ['branch_id', 'created_at'],
            // HQ and brand-manager lists and company-wide scans by time.
            'orders_company_created_index' => ['company_id', 'created_at'],
            'orders_brand_created_index' => ['brand_id', 'created_at'],
            // Trip stops in route order (offer cascade, trip flow, tracking).
            'orders_trip_sequence_index' => ['trip_id', 'trip_sequence'],
            // SLA monitor and dispatch planning: open orders by ready time.
            'orders_status_ready_index' => ['status', 'ready_at'],
            // Rating requests and delivered-today counts.
            'orders_status_delivered_index' => ['status', 'delivered_at'],
            // A driver's orders (driver app history, driver reports).
            'orders_driver_created_index' => ['driver_id', 'created_at'],
        ],
        'order_items' => [
            'order_items_order_index' => ['order_id'],
        ],
        'order_item_options' => [
            'order_item_options_item_index' => ['order_item_id'],
        ],
        'option_groups' => [
            'option_groups_product_sort_index' => ['product_id', 'sort'],
        ],
        'options' => [
            'options_group_sort_index' => ['option_group_id', 'sort'],
        ],
        'addresses' => [
            'addresses_customer_index' => ['customer_id'],
        ],
        'drivers' => [
            // Candidate search on the database locator: live drivers of a company.
            'drivers_company_status_seen_index' => ['company_id', 'status', 'last_seen_at'],
        ],
        'notification_logs' => [
            // SLA monitor anti-join (orders already alerted for an event).
            'notification_logs_event_order_index' => ['event', 'order_id'],
            // Daily summary "already sent today" check.
            'notification_logs_event_branch_created_index' => ['event', 'branch_id', 'created_at'],
        ],
        'control_tower_alerts' => [
            // Brand managers' feed.
            'control_tower_alerts_brand_created_index' => ['brand_id', 'created_at'],
        ],
        'customers' => [
            // Marketing audiences: a company's customers by recency.
            'customers_company_last_order_index' => ['company_id', 'last_order_at'],
        ],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            Schema::table($table, function (Blueprint $blueprint) use ($indexes) {
                foreach ($indexes as $name => $columns) {
                    $blueprint->index($columns, $name);
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            Schema::table($table, function (Blueprint $blueprint) use ($indexes) {
                foreach (array_keys($indexes) as $name) {
                    $blueprint->dropIndex($name);
                }
            });
        }
    }
};
