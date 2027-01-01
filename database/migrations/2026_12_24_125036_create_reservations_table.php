<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reservations', function (Blueprint $table) {
            $table->id();

            // 予約するペット
            $table->foreignId('pet_id')
                ->constrained()
                ->restrictOnDelete();

            // 利用するメニュー
            $table->foreignId('menu_id')
                ->constrained()
                ->restrictOnDelete();

            // ホテルはチェックイン・チェックアウト日時を保存
            $table->dateTime('start_at');
            $table->dateTime('end_at');

            // confirmed / arrived / completed / cancelled
            $table->string('status', 20)->default('confirmed');

            $table->text('note')->nullable(); // 飼い主からの備考

            $table->timestamps();

            // メニューごとの空き状況を調べやすくする
            $table->index(['menu_id', 'status', 'start_at', 'end_at']);

            // 同じペットの予約を調べやすくする
            $table->index(['pet_id', 'start_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reservations');
    }
};