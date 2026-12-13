<?php

use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\PlaceController;
use App\Http\Controllers\Api\PostController;
use App\Http\Controllers\Api\ReaderController;
use App\Http\Controllers\Api\WebmentionController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\SparqlController;

Route::get('/user', fn (Request $request) => $request->user())->middleware('auth:sanctum');

Route::get('/posts', [PostController::class, 'index'])->name('posts.index');
Route::get('/posts/{slug}', [PostController::class, 'show'])->name('posts.show');

Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
Route::get('/places.geojson', [PlaceController::class, 'geojson'])->name('places.geojson');
Route::get('/reader', [ReaderController::class, 'index'])->name('reader');

Route::get('/webmentions/received', [WebmentionController::class, 'received'])->name('webmentions.received');
Route::get('/webmentions/sent', [WebmentionController::class, 'sent'])->name('webmentions.sent');

Route::get('/sparql/queries', [SparqlController::class, 'index']);
Route::get('/sparql/queries/{name}', [SparqlController::class, 'show'])
    ->where('name', '[0-9a-z-]+')
    ->middleware('throttle:30,1');
