<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The banners at the top of Home, managed from the admin panel. */
return new class extends Migration
{
    // the four images the app has always shown, so nothing changes until an admin edits them
    private const CURRENT = [
        'photo1.png' => 'The best selling plants of the month: creeping fig, golden pothos, phalaenopsis orchid and peace lily.',
        'photo2.png' => "Plant Farm. Fresh plants are nature's quiet reminder that growth begins with patience, light and care.",
        'photo3.png' => '30% off all aquatic plants.',
        'photo4.png' => 'What do plants need? Explore more to make your plants healthier.',
    ];

    public function up(): void
    {
        if (Schema::hasTable('banners')) {
            return;
        }

        // carried-over databases have signed ids, and MySQL wants the foreign key to match
        $plantId = collect(Schema::getColumns('plants'))->firstWhere('name', 'id');
        $unsigned = str_contains($plantId['type'] ?? '', 'unsigned');

        Schema::create('banners', function (Blueprint $table) use ($unsigned) {
            $table->increments('id');
            $table->string('image');
            $table->string('description', 150);
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->integer('plant_id', unsigned: $unsigned)->nullable();
            $table->timestamps();

            // the banner outlives the plant it opened
            $table->foreign('plant_id')->references('id')->on('plants')->nullOnDelete();
        });

        $order = 0;

        foreach (self::CURRENT as $image => $description) {
            DB::table('banners')->insert([
                'image'       => $image,
                'description' => $description,
                'sort_order'  => ++$order,
                'created_at'  => now(),
                'updated_at'  => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('banners');
    }
};
