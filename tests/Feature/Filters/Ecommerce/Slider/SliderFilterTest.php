<?php

namespace Tests\Feature\Filters\Ecommerce\Slider;

use App\Filters\Ecommerce\Slider\SliderFilter;
use App\Models\Ecommerce\Slider\Slider;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SliderFilterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropAllTables();

        Schema::create('sliders', function (Blueprint $table) {
            $table->id();
            $table->string('heading')->nullable();
            $table->integer('status')->default(1);
            $table->unsignedBigInteger('tenant_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        DB::table('sliders')->insert([
            ['heading' => 'iPhone Duo', 'status' => 11],
            ['heading' => 'Galaxy S26 Ultra', 'status' => 11],
            ['heading' => 'Main Hero', 'status' => 1],
        ]);
    }

    public function test_search_matches_the_heading(): void
    {
        $this->assertSame(['iPhone Duo'], $this->filtered(['search' => 'duo']));
    }

    public function test_search_combines_with_the_status_filter(): void
    {
        $this->assertSame(['Galaxy S26 Ultra'], $this->filtered(['search' => 'galaxy', 'status' => '11']));
        $this->assertSame([], $this->filtered(['search' => 'galaxy', 'status' => '1']));
    }

    /**
     * @param  array<string, string>  $query
     * @return list<string>
     */
    private function filtered(array $query): array
    {
        request()->merge($query);

        return Slider::query()->filters(new SliderFilter)->orderBy('id')->pluck('heading')->all();
    }
}
