<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('currency', 3)->default('SAR');
            $table->string('timezone', 64)->default('Asia/Riyadh');
            $table->timestamps();
        });

        Schema::create('brands', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('slug')->unique();
            $table->string('name_en');
            $table->string('name_ar');
            $table->string('tagline_en')->nullable();
            $table->string('tagline_ar')->nullable();
            $table->string('logo_path')->nullable();
            // {"primary": "#C8102E", "secondary": "#1B1B1B"}: drives the apps' brand theme.
            $table->json('colors')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            // Denormalised for fast tenant scoping without joins.
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $table->string('slug')->unique();
            $table->string('name_en');
            $table->string('name_ar');
            $table->string('phone', 20)->nullable();
            $table->string('address_en')->nullable();
            $table->string('address_ar')->nullable();
            $table->decimal('lat', 10, 7);
            $table->decimal('lng', 10, 7);
            // GeoJSON Polygon: the portable source of truth for the delivery zone.
            $table->json('delivery_zone')->nullable();
            // Bounding box of the zone, kept in sync on save: a cheap index-friendly
            // prefilter on every database before the exact point-in-polygon test.
            $table->decimal('zone_min_lat', 10, 7)->nullable();
            $table->decimal('zone_max_lat', 10, 7)->nullable();
            $table->decimal('zone_min_lng', 10, 7)->nullable();
            $table->decimal('zone_max_lng', 10, 7)->nullable();
            $table->string('timezone', 64)->default('Asia/Riyadh');
            // {"mon": [["09:00","23:30"]], "fri": [["13:00","02:00"]], ...}; past-midnight allowed.
            $table->json('opening_hours')->nullable();
            // open | busy | paused | closed (see BranchStatus).
            $table->string('status', 12)->default('open');
            $table->timestamp('paused_until')->nullable();
            $table->unsignedSmallInteger('busy_extra_minutes')->default(15);
            $table->boolean('auto_accept')->default(false);
            $table->unsignedSmallInteger('max_parallel_orders')->default(12);
            $table->string('google_review_url')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['brand_id', 'is_active']);
            $table->index(['zone_min_lat', 'zone_max_lat', 'zone_min_lng', 'zone_max_lng'], 'branches_zone_bbox_index');
        });

        if (DB::getDriverName() === 'pgsql') {
            // PostGIS columns generated from the portable columns, so they can
            // never drift. GiST indexes make "which branch covers this address"
            // and "nearest branch" fast.
            DB::statement('CREATE EXTENSION IF NOT EXISTS postgis');
            DB::statement(<<<'SQL'
                ALTER TABLE branches
                ADD COLUMN location geography(Point, 4326)
                    GENERATED ALWAYS AS (ST_SetSRID(ST_MakePoint(lng::double precision, lat::double precision), 4326)::geography) STORED,
                ADD COLUMN zone geometry(Polygon, 4326)
                    GENERATED ALWAYS AS (
                        CASE WHEN delivery_zone IS NULL THEN NULL
                        ELSE ST_SetSRID(ST_GeomFromGeoJSON(delivery_zone::text), 4326) END
                    ) STORED
            SQL);
            DB::statement('CREATE INDEX branches_location_gist ON branches USING GIST (location)');
            DB::statement('CREATE INDEX branches_zone_gist ON branches USING GIST (zone)');
        }

        Schema::create('branch_hour_exceptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            // Local date in the branch's timezone.
            $table->date('date');
            // Null hours + is_closed = closed all day; otherwise these hours replace the weekly ones.
            $table->boolean('is_closed')->default(true);
            $table->json('hours')->nullable();
            $table->string('note')->nullable();
            $table->timestamps();

            $table->unique(['branch_id', 'date']);
        });

        Schema::create('brand_user', function (Blueprint $table) {
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['brand_id', 'user_id']);
        });

        Schema::create('branch_user', function (Blueprint $table) {
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // branch_manager | branch_staff
            $table->string('role', 20)->default('branch_staff');
            $table->timestamps();
            $table->primary(['branch_id', 'user_id']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_user');
        Schema::dropIfExists('brand_user');
        Schema::dropIfExists('branch_hour_exceptions');
        Schema::dropIfExists('branches');
        Schema::dropIfExists('brands');
        Schema::dropIfExists('companies');
    }
};
