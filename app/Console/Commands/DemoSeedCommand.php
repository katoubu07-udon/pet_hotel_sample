<?php

namespace App\Console\Commands;

use App\Services\DemoDate;
use App\Services\DemoPlan;
use App\Services\DemoSeed;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;
use Throwable;

class DemoSeedCommand extends Command
{
    protected $signature = 'app:demo-seed {--date= : 日本時間の基準日（YYYY-MM-DD）}';

    protected $description = 'デモ環境に架空データを初回登録します';

    public function handle(DemoPlan $planner, DemoSeed $seed): int
    {
        if (! $this->input->isInteractive()) {
            $this->error('このコマンドは対話式で実行してください。');

            return self::FAILURE;
        }

        try {
            $day = DemoDate::parse($this->option('date'), $this->input->hasParameterOption('--date'));
            $seed->assertDestination();
            $seed->assertEmpty();
        } catch (Throwable $exception) {
            $this->error($exception instanceof InvalidArgumentException ? $exception->getMessage() : 'デモ環境を確認できません。接続先とマイグレーション状態を確認してください。');

            return self::FAILURE;
        }

        $this->call('app:demo-plan', ['--date' => $day->toDateString()]);
        if (! $this->confirm('この計画をデモ環境に登録しますか？', false)) {
            $this->info('登録を中止しました。');

            return self::SUCCESS;
        }

        $admin = $this->secret('管理者用パスワード', false);
        $adminConfirmation = $this->secret('管理者用パスワード確認', false);
        $owner = $this->secret('飼い主用パスワード', false);
        $ownerConfirmation = $this->secret('飼い主用パスワード確認', false);
        if (! is_string($admin) || mb_strlen($admin) < 8 || $admin !== $adminConfirmation
            || ! is_string($owner) || mb_strlen($owner) < 8 || $owner !== $ownerConfirmation) {
            $this->error('パスワードは8文字以上で、確認入力と一致させてください。');

            return self::FAILURE;
        }

        try {
            $ids = $seed->save($planner->build($day), Hash::make($admin), Hash::make($owner));
        } catch (Throwable $exception) {
            $this->error($exception instanceof InvalidArgumentException ? $exception->getMessage() : '登録に失敗しました。変更は取り消されました。');

            return self::FAILURE;
        }

        foreach ($ids as $type => $items) {
            foreach ($items as $key => $id) {
                $this->line("{$type} {$key} → {$id}");
            }
        }
        $this->info('デモデータを登録しました。');

        return self::SUCCESS;
    }
}
