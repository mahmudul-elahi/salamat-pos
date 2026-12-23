<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Two corrections to TEKZO's search engine texts:
 *
 * - "VOLTME Hako 600W" carried the texts of the "VOLTME Revo 30 Duo CC" charger. The new ones are
 *   written from the product's own specifications. Texts someone has corrected since are kept.
 * - The website's News page had no page record, so it had no title or description.
 */
return new class extends Migration
{
    private const string WRONG_PRODUCT = '%Revo 30 Duo CC%';

    private const string LONG_DESCRIPTION = <<<'HTML'
        <p>The VOLTME Hako 600W is a portable power station for home backup, travel and outdoor work. It delivers up to 600 watts of continuous power from a 577.2Wh (156,000mAh) LiFePO4 battery with an advanced battery management system.</p>
        <p>It charges and runs several devices at the same time through 2 AC ports, 2 DC ports, 2 USB-A ports, 2 USB-C ports and a car power outlet, with Power Delivery and Quick Charge support for phones, tablets and laptops.</p>
        <p>Protection against overload, short circuit and high temperature is built in, the always-on display shows its status, and the carry handle makes it easy to move.</p>
        <p>In the box: Hako 600 Portable Power Station, car charger cable, solar charger cable, accessory pouch, user manual and thanks card.</p>
        HTML;

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $tenantId = DB::table('tenants')->where('is_ecommerce', true)->where('slug', 'tekzo')->value('id');

        if (! $tenantId) {
            return;
        }

        $this->correctHako600w($tenantId);
        $this->addNewsPage($tenantId);
    }

    /**
     * The old texts belonged to another product and the page was missing, so there is nothing to bring back.
     */
    public function down(): void
    {
        //
    }

    private function correctHako600w(int $tenantId): void
    {
        $product = [
            'tenant_id' => $tenantId,
            'model_type' => 'App\Models\Pos\Product\Product',
            'model_id' => DB::table('products')->where('slug', 'voltme-hako-600w')->value('id'),
        ];

        DB::table('seo')->where($product)->whereLike('title', self::WRONG_PRODUCT)->update([
            'title' => 'VOLTME Hako 600W Portable Power Station in Bangladesh',
            'description' => 'Buy the VOLTME Hako 600W portable power station at TEKZO. 577Wh LiFePO4 battery with AC, DC, USB-A and USB-C ports for home backup and travel.',
            'tags' => 'VOLTME Hako 600W, portable power station Bangladesh, VOLTME power station, 600W power station, LiFePO4 power station',
            'updated_at' => now(),
        ]);

        DB::table('long_descriptions')->where($product)->whereLike('description', self::WRONG_PRODUCT)->update([
            'description' => self::LONG_DESCRIPTION,
            'updated_at' => now(),
        ]);
    }

    private function addNewsPage(int $tenantId): void
    {
        $exists = DB::table('pages')->where('tenant_id', $tenantId)->where('slug', 'news')->whereNull('deleted_at')->exists();

        if ($exists) {
            return;
        }

        $timestamps = ['created_at' => now(), 'updated_at' => now()];

        $pageId = DB::table('pages')->insertGetId([
            'title' => 'News',
            'slug' => 'news',
            'tenant_id' => $tenantId,
            ...$timestamps,
        ]);

        DB::table('seo')->insert([
            'tenant_id' => $tenantId,
            'model_type' => 'App\Models\Pos\Page\Page',
            'model_id' => $pageId,
            'title' => 'Tech News & Gadget Updates in Bangladesh | TEKZO',
            'description' => 'Read the latest smartphone launches, gadget news and store updates from TEKZO, your tech shop in Bangladesh.',
            'tags' => 'tech news Bangladesh, smartphone news, gadget news, TEKZO news',
            ...$timestamps,
        ]);
    }
};
