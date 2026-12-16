<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The two staff roles of the Noor Solar website's own admin, as ERP roles (Noor Solar move, step 1b part 2;
 * `src/lib/mobile/permissions.ts` of the website):
 *
 *  - "Website sales" (website role SALES): leads and unfinished forms, the e-mail inbox, the stock (see it, record
 *    sales and returns on the stock desk), customers, and the staff sheets. Not goods in, count corrections, product
 *    edits, buying prices, reviews or staff.
 *  - "Blog writer" (website role WRITER): the blog posts of the website and nothing else.
 *
 * The roles are added only when no role of that slug exists, so an owner's own edits survive. The Manager role gets
 * the new `sheets.use` too (as in User::ROLE_PERMISSIONS); nothing else of any row is changed.
 */
return new class extends Migration
{
    private const ROLES = [
        'website_sales' => [
            'name' => 'Website sales',
            'permissions' => ['dashboard.view', 'crm.view', 'crm.manage', 'inventory.view', 'inventory.sell', 'sales.view', 'sheets.use'],
        ],
        'blog_writer' => [
            'name' => 'Blog writer',
            'permissions' => ['website.blog'],
        ],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('user_roles')) {
            return;
        }

        foreach (self::ROLES as $slug => $role) {
            if (DB::table('user_roles')->where('slug', $slug)->exists()) {
                continue;
            }

            DB::table('user_roles')->insert([
                'name' => $role['name'],
                'slug' => $slug,
                'permissions' => json_encode($role['permissions']),
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $manager = DB::table('user_roles')->where('slug', 'manager')->first();
        $permissions = $manager === null ? null : json_decode((string) $manager->permissions, true);

        if (is_array($permissions) && ! in_array('sheets.use', $permissions, true)) {
            $permissions[] = 'sheets.use';
            DB::table('user_roles')->where('slug', 'manager')->update(['permissions' => json_encode(array_values($permissions)), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        //
    }
};
