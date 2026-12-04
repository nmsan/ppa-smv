<?php

use App\Events\IO\Http\Controllers\TicketController;
use App\Website\IO\Http\Controllers\PageController;
use Illuminate\Support\Facades\Route;

Route::controller(PageController::class)->group(function () {
    Route::get('/', 'home')->name('home');
    Route::get('college/history', 'history')->name('college.history');
    Route::get('college/principals', 'principals')->name('college.principals');
    Route::get('association/goals', 'goals')->name('association.goals');
    Route::get('association/office-bearers', 'officeBearers')->name('association.office-bearers');
    Route::get('membership', 'membership')->name('membership');
    Route::get('projects', 'projects')->name('projects');
    Route::get('projects/sponsors', 'sponsors')->name('projects.sponsors');
    Route::get('projects/donors', 'donors')->name('projects.donors');
    Route::get('projects/{project}', 'project')->whereUlid('project')->name('projects.show');
    Route::get('news', 'news')->name('news');
    Route::get('news/{item}', 'newsItem')->whereUlid('item')->name('news.show');
    Route::get('contact', 'contact')->name('contact');
});

// A ticket's own link: what its QR code holds. Throttled, though the 32-character code cannot be guessed.
Route::controller(TicketController::class)
    ->middleware('throttle:60,1')
    ->where(['code' => '[A-Za-z0-9]{32}'])
    ->group(function () {
        Route::get('t/{code}', 'show')->name('tickets.show');
        Route::get('t/{code}.png', 'png')->name('tickets.png');
        Route::get('t/{code}.pdf', 'pdf')->name('tickets.pdf');
    });
