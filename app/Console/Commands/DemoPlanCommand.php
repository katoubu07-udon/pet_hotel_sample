<?php

namespace App\Console\Commands;

use App\Models\Reservation;
use App\Services\DemoDate;
use App\Services\DemoPlan;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use InvalidArgumentException;

class DemoPlanCommand extends Command
{
    protected $signature = 'app:demo-plan {--date= : 日本時間の基準日（YYYY-MM-DD）}';

    protected $description = '架空の公開デモデータの作成予定を表示します';

    public function handle(DemoPlan $planner): int
    {
        try {
            $day = DemoDate::parse($this->option('date'), $this->input->hasParameterOption('--date'));
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $plan = $planner->build($day);
        $this->info('公開デモのプレビュー　基準日（日本時間） '.$day->toDateString());
        $this->table(['人物ID', '権限', '表示名'], $this->rows($plan['users']));
        $this->table(['ペットID', '飼い主ID', '名前', 'ワクチン期限', '基準日の判定'], $this->rows($plan['pets']));
        $this->table(['メニューID', '種別', '名前', '料金（円）', '所要分', '定員'], $this->rows($plan['menus']));

        foreach ($plan['reservations'] as $id => $r) {
            $label = Reservation::STATUS_LABELS[$r['status']];
            $this->info("予約 {$id}　{$label}　ペット {$r['pet']}　メニュー {$r['menu']}");
            $this->line('  開始 '.$this->stamp($r['start_at']));
            $this->line('  終了 '.$this->stamp($r['end_at']));
            if ($r['pickup_at']) {
                $this->line('  お迎え '.$this->stamp($r['pickup_at']));
            }
        }
        $this->line('stay-cut は stay のホテル滞在中の追加トリミングです。');
        $this->line('visit の来店済みは、基準日の来店を想定したデモ上の状態です。');

        foreach ($plan['histories'] as $id => $h) {
            $this->line("履歴 {$id}　予約 {$h['reservation']}　担当 {$h['actor']}　".Reservation::STATUS_LABELS[$h['from_status']].' → '.Reservation::STATUS_LABELS[$h['to_status']].'　'.$this->stamp($h['changed_at']));
        }
        foreach ($plan['records'] as $id => $r) {
            $this->line("施術記録 {$id}　予約 {$r['reservation']}　担当 {$r['actor']}　".$this->stamp($r['recorded_at']));
            $this->line('  '.$r['content']);
        }

        return self::SUCCESS;
    }

    private function rows(array $items): array
    {
        $rows = [];
        foreach ($items as $id => $item) {
            $rows[] = [$id, ...array_values($item)];
        }

        return $rows;
    }

    private function stamp(CarbonImmutable $time): string
    {
        return $time->format('Y-m-d H:i').' JST / '.$time->utc()->format('Y-m-d H:i').' UTC';
    }
}
