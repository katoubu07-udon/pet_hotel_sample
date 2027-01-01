<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pets', function (Blueprint $table) {
            $table->id();

            // このペットの飼い主。ペットがいる会員の削除を制限
            $table->foreignId('user_id')
                ->constrained()
                ->restrictOnDelete();

            $table->string('name', 100);               // 名前
            $table->string('breed', 100)->nullable();  // 犬種
            $table->string('gender', 20)->nullable();  // 性別
            $table->date('birthday')->nullable();      // 誕生日

            // 体重をkg単位で保存。例：3.25
            $table->decimal('weight', 6, 2)->nullable();

            $table->text('personality')->nullable(); // 性格・扱う際の注意
            $table->text('food')->nullable();        // 食事
            $table->text('allergy')->nullable();     // アレルギー

            // 警告表示に使うワクチン情報
            $table->date('vaccine_date')->nullable();
            $table->date('vaccine_expires_at')->nullable();

            // 写真ファイルの保存先
            $table->string('photo_path')->nullable();

            $table->timestamps();

            // 削除日時を記録し、過去の予約とのつながりを残す
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        // この変更を取り消すときにテーブルを削除
        Schema::dropIfExists('pets');
    }
};