<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // 電話番号は先頭の0やハイフンを扱える文字列で保存
            $table->string('phone', 30)->nullable();

            // 新しい会員は飼い主として登録
            $table->string('role', 20)->default('customer');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // この変更を取り消したときに追加項目を削除
            $table->dropColumn(['phone', 'role']);
        });
    }
};