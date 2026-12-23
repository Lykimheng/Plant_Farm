<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The perk cards near the end of Home, managed from the admin panel. */
return new class extends Migration
{
    // the three cards the app has always shown, so nothing changes until an admin edits them
    private const CURRENT = [
        [
            'icon'        => 'checkmark.seal.fill',
            'title'       => 'Membership',
            'title_km'    => 'សមាជិកភាព',
            'subtitle'    => '20% off every purchase.',
            'subtitle_km' => 'បញ្ចុះ 20% គ្រប់ការទិញ។',
        ],
        [
            'icon'        => 'ticket',
            'title'       => 'Five free coupons',
            'title_km'    => 'គូប៉ុងឥតគិតថ្លៃ',
            'subtitle'    => 'A welcome gift for new gardeners.',
            'subtitle_km' => 'អំណោយស្វាគមន៍សម្រាប់អ្នកដាំដុះថ្មី។',
        ],
        [
            'icon'        => 'truck.box',
            'title'       => 'Free delivery',
            'title_km'    => 'ដឹកជញ្ជូនឥតគិតថ្លៃ',
            'subtitle'    => 'On any address within 3 km.',
            'subtitle_km' => 'សម្រាប់អាសយដ្ឋានណាមួយក្នុងចម្ងាយ 3 គីឡូម៉ែត្រ។',
        ],
    ];

    public function up(): void
    {
        if (Schema::hasTable('perks')) {
            return;
        }

        Schema::create('perks', function (Blueprint $table) {
            $table->increments('id');
            $table->string('icon', 50);
            $table->string('title', 60);
            $table->string('title_km', 60)->nullable();
            $table->string('subtitle', 150);
            $table->string('subtitle_km', 150)->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        foreach (self::CURRENT as $index => $perk) {
            DB::table('perks')->insert($perk + [
                'sort_order' => $index + 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('perks');
    }
};
