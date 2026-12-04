<?php

use App\Events\IO\Http\Controllers\GateController;
use App\Events\IO\Http\Controllers\TicketController;
use App\Events\IO\Http\Controllers\TicketShopController;
use App\Foundation\IO\Http\Controllers\FakeGatewayController;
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

// Buying tickets online. An order's link, like a ticket's, carries a code that cannot be guessed.
Route::controller(TicketShopController::class)->group(function () {
    Route::get('events', 'index')->name('events.index');
    Route::get('events/{event}/tickets', 'show')->name('events.tickets');
    Route::post('events/{event}/orders', 'order')->middleware('throttle:10,1')->name('events.orders.store');
    Route::get('orders/{code}', 'orderPage')->where('code', '[A-Za-z0-9]{32}')->name('orders.show');
    Route::put('orders/{code}/names', 'nameGuests')->where('code', '[A-Za-z0-9]{32}')->middleware('throttle:20,1')->name('orders.names');
    Route::get('orders/{code}/tickets.pdf', 'orderPdf')->where('code', '[A-Za-z0-9]{32}')->name('orders.tickets');
    Route::get('payments/return', 'paymentReturn')->name('payments.return');
    Route::post('payments/notify', 'paymentNotify')->name('payments.notify');
});

// The entrance scanner, for committee members and those who manage the event (Events\UseCases\EventAccess decides).
Route::middleware('auth')->controller(GateController::class)->group(function () {
    Route::get('events/{event}/gate', 'show')->name('events.gate');
    Route::post('events/{event}/gate/admit', 'admit')->middleware('throttle:240,1')->name('events.gate.admit');
});

// The fake payment gateway's page: development and tests only. It moves no money.
if (app()->environment('local', 'testing')) {
    Route::controller(FakeGatewayController::class)->group(function () {
        Route::get('fake-gateway/{reference}', 'show')->name('fake-gateway.show');
        Route::post('fake-gateway/{reference}', 'complete')->name('fake-gateway.complete');
    });
}
