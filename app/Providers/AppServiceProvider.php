<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // ページ番号をBootstrap用の表示にする
        Paginator::useBootstrapFive();

        // 管理者だけに管理画面を許可する
        Gate::define('access-admin', fn (User $user): bool => $user->role === 'admin');
    }
}
