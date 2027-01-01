<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menus', function (Blueprint $table) {
            $table->id();

            $table->string('name', 100); // メニュー名
            $table->string('type', 20);  // trimming / shampoo / hotel
            $table->text('description')->nullable(); // 説明

            // 円単位の料金。ホテルは1泊分
            $table->unsignedInteger('price');

            // 所要時間を分単位で保存。ホテルは未設定
            $table->unsignedInteger('duration_minutes')->nullable();

            // 同じ時間帯に受け付けられるペットの数
            $table->unsignedInteger('capacity')->default(1);

            // 受付を停止するときはfalseにする
            $table->boolean('is_active')->default(true);

            $table->timestamps();
        });
    }

    public function down(): void
    {
        // この変更を取り消すときにテーブルを削除
        Schema::dropIfExists('menus');
    }
};