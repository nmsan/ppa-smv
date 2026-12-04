<?php

declare(strict_types=1);

namespace App\Reporting\IO\Http\Controllers;

use App\Foundation\IO\Http\Controllers\Controller;
use App\Reporting\UseCases\GetDashboardInteractor;
use DateTimeInterface;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request, GetDashboardInteractor $dashboard): Response
    {
        $data = $dashboard->execute($request->user());

        if (isset($data['activity'])) {
            $data['activity'] = array_map(fn (array $a) => ['at' => $a['at']->format(DateTimeInterface::ATOM)] + $a, $data['activity']);
        }

        return Inertia::render('dashboard', ['dashboard' => $data]);
    }
}
