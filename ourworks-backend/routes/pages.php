<?php

use App\Http\Controllers\Pages\HomePageController;
use App\Http\Controllers\Pages\RobotsController;
use App\Http\Controllers\Pages\SitemapController;
use App\Http\Controllers\Pages\TagPageController;
use App\Http\Controllers\Pages\WorkPageController;
use Illuminate\Support\Facades\Route;

/*
 * Pages served on the frontend's domain for search engines and link previews.
 * No session or cookies: crawlers fetch these by the thousand.
 */

Route::get('/', HomePageController::class)->name('pages.home');
Route::get('/works', HomePageController::class)->name('pages.works');
Route::get('/robots.txt', RobotsController::class)->name('pages.robots');
Route::get('/sitemap.xml', SitemapController::class)->name('pages.sitemap');
Route::get('/works/{id}', WorkPageController::class)->whereNumber('id')->name('pages.work');
Route::get('/tags/{id}', TagPageController::class)->whereNumber('id')->name('pages.tag');
