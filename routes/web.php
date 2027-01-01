<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AdminMenuController;
use App\Http\Controllers\AdminPetController;
use App\Http\Controllers\AdminReservationController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\MenuController;
use App\Http\Controllers\PetController;
use App\Http\Controllers\RegisterController;
use App\Http\Controllers\ReservationController;
use App\Http\Controllers\ReservationImageController;
use Illuminate\Support\Facades\Route;

// トップページの表示先
Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/menus', [MenuController::class, 'index'])->name('menus.index');

// 未ログインの人だけが会員登録できる
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:5,1')->name('register.store');
});

Route::get('/reservations', [ReservationController::class, 'index'])
    ->middleware('auth')
    ->name('reservations.index');
Route::get('/reservations/create', [ReservationController::class, 'create'])
    ->middleware('auth')
    ->name('reservations.create');
Route::post('/reservations/confirm', [ReservationController::class, 'confirm'])
    ->middleware('auth')
    ->name('reservations.confirm');
Route::post('/reservations', [ReservationController::class, 'store'])
    ->middleware('auth')
    ->name('reservations.store');
Route::get('/reservations/drafts/{draft}/image/{token}', [ReservationImageController::class, 'preview'])
    ->whereUuid(['draft', 'token'])->middleware('auth')->name('reservations.drafts.image');
Route::get('/reservations/{reservation}/cut-image', [ReservationImageController::class, 'show'])
    ->whereNumber('reservation')->middleware('auth')->name('reservations.cut-image');
Route::patch('/reservations/{reservation}/cancel', [ReservationController::class, 'cancel'])
    ->whereNumber('reservation')
    ->middleware('auth')
    ->name('reservations.cancel');

// ログイン中の人だけがログアウトできる
Route::post('/logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');

// 管理者だけが管理画面を使える
Route::middleware(['auth', 'can:access-admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [AdminController::class, 'index'])->name('index');
    Route::get('/reservations', [AdminReservationController::class, 'index'])->name('reservations.index');
    Route::get('/menus', [AdminMenuController::class, 'index'])->name('menus.index');
    Route::get('/menus/create', [AdminMenuController::class, 'create'])->name('menus.create');
    Route::post('/menus', [AdminMenuController::class, 'store'])->name('menus.store');
    Route::get('/menus/{menu}/edit', [AdminMenuController::class, 'edit'])->whereNumber('menu')->name('menus.edit');
    Route::patch('/menus/{menu}', [AdminMenuController::class, 'update'])->whereNumber('menu')->name('menus.update');
    Route::patch('/menus/{menu}/end', [AdminMenuController::class, 'end'])->whereNumber('menu')->name('menus.end');
    Route::delete('/menus/{menu}', [AdminMenuController::class, 'destroy'])->whereNumber('menu')->name('menus.destroy');
    Route::patch('/reservations/{reservation}/status', [AdminReservationController::class, 'updateStatus'])
        ->whereNumber('reservation')->name('reservations.status.update');
    Route::get('/pets/{pet}/record', [AdminPetController::class, 'record'])->whereNumber('pet')->name('pets.record');
    Route::post('/pets/{pet}/care-records', [AdminPetController::class, 'storeCareRecord'])
        ->whereNumber('pet')->name('pets.care-records.store');
    Route::get('/pets/{pet}/photo', [AdminPetController::class, 'photo'])->whereNumber('pet')->name('pets.photo');
});

// ログイン中の会員だけがペットを登録・確認できる
Route::middleware('auth')->group(function () {
    Route::get('/pets', [PetController::class, 'index'])->name('pets.index');
    Route::get('/pets/create', [PetController::class, 'create'])->name('pets.create');
    Route::post('/pets', [PetController::class, 'store'])->name('pets.store');
    Route::get('/pets/{pet}/photo', [PetController::class, 'photo'])->name('pets.photo');
    Route::get('/pets/{pet}/edit', [PetController::class, 'edit'])->name('pets.edit');
    Route::patch('/pets/{pet}', [PetController::class, 'update'])->name('pets.update');
    Route::delete('/pets/{pet}', [PetController::class, 'destroy'])->name('pets.destroy');
    Route::get('/pets/{pet}', [PetController::class, 'show'])->name('pets.show');
});
