<?php

namespace App\Services;

use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PDOException;

class ReservationWrite
{
    public function run(Closure $write, string $errorField, string $redirectUrl): void
    {
        $connection = DB::connection();

        try {
            $connection->transaction(function () use ($connection, $write): void {
                // 状態や空き枠を読む前に SQLite の書き込み権を取得する。
                $connection->statement('UPDATE reservations SET id = id WHERE 0 = 1');
                $write();
            });
        } catch (PDOException $exception) {
            // SQLite のコミットが競合で失敗すると PDO にトランザクションが残る場合がある。
            if ($connection->transactionLevel() === 0 && $connection->getPdo()->inTransaction()) {
                $connection->getPdo()->rollBack();
            }

            $sqliteCode = (int) ($exception->errorInfo[1] ?? 0) & 0xFF;
            if (! in_array($sqliteCode, [5, 6], true)) {
                throw $exception;
            }

            throw ValidationException::withMessages([
                $errorField => 'ほかの予約処理と競合しました。予約内容と空き状況をもう一度確認してください。',
            ])->redirectTo($redirectUrl);
        }
    }
}
