<?php

use App\Http\Controllers\ActivityPub\ActorController;
use App\Http\Controllers\ActivityPub\WebFingerController;
use App\Http\Controllers\FeedController;
use App\Http\Controllers\PostPageController;
use App\Http\Controllers\WebmentionController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ActivityPub\OutboxController;
use App\Http\Controllers\ActivityPub\FollowersController;
use App\Http\Controllers\ActivityPub\InboxController;
use App\Http\Controllers\DataController;

Route::get('/', fn () => response()->json([
    'name' => 'WebTopics Blog API',
    'frontend' => config('blog.frontend_url'),
]));

Route::get('/feed.xml', [FeedController::class, 'index'])->name('feed');
Route::get('/categories/{category}/feed.xml', [FeedController::class, 'category'])->name('feed.category');

Route::post('/webmention', [WebmentionController::class, 'store'])
    ->withoutMiddleware(PreventRequestForgery::class)
    ->middleware('throttle:30,1')
    ->name('webmention.receive');

Route::get('/posts/{slug}', [PostPageController::class, 'show'])->name('post-page.show');

Route::get('/.well-known/webfinger', WebFingerController::class)->name('ap.webfinger');

Route::get('/ap/actor', ActorController::class)->name('ap.actor');
Route::get('/ap/followers', FollowersController::class)->name('ap.followers');

Route::get('/ap/outbox', OutboxController::class)->name('ap.outbox');
Route::post('/ap/inbox', InboxController::class)
    ->withoutMiddleware(PreventRequestForgery::class)
    ->middleware('throttle:60,1')
    ->name('ap.inbox');

Route::get('/data/blog.ttl', [DataController::class, 'turtle'])->name('data.turtle');

