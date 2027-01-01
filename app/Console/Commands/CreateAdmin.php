<?php

namespace App\Console\Commands;

use App\Http\Requests\RegisterRequest;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class CreateAdmin extends Command
{
    protected $signature = 'app:create-admin';

    protected $description = '対話式で管理者を作成します';

    public function handle(): int
    {
        if (! $this->input->isInteractive()) {
            $this->error('このコマンドは対話式で実行してください。');

            return self::FAILURE;
        }

        // パスワードは画面に表示せずに入力する
        $name = $this->ask('氏名');
        $email = $this->ask('メールアドレス');
        $password = $this->secret('パスワード', false);
        $confirmation = $this->secret('パスワード確認', false);

        // 会員登録と同じ入力条件で検証する
        $request = new RegisterRequest;
        $validator = Validator::make([
            'name' => is_string($name) ? trim($name) : $name,
            'email' => is_string($email) ? trim($email) : $email,
            'password' => $password,
            'password_confirmation' => $confirmation,
        ], $request->rules(), $request->messages());

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $data = $validator->validated();
        $user = new User([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
        ]);
        // 権限は一括代入せずに設定する
        $user->role = 'admin';
        $user->save();

        $this->info('管理者を作成しました。');

        return self::SUCCESS;
    }
}
