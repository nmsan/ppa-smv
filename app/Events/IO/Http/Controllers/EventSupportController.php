<?php

declare(strict_types=1);

namespace App\Events\IO\Http\Controllers;

use App\Events\UseCases\AddSponsorshipPackageInteractor;
use App\Events\UseCases\DeleteSponsorshipPackageInteractor;
use App\Events\UseCases\GetEventSupportInteractor;
use App\Events\UseCases\LinkFundraisingEventInteractor;
use App\Events\UseCases\MarkBenefitDeliveredInteractor;
use App\Events\UseCases\RecordEventContributionInteractor;
use App\Events\UseCases\RecordSponsorshipPledgeInteractor;
use App\Events\UseCases\Requests\BenefitDeliveredRequest;
use App\Events\UseCases\Requests\EventContributionRequest;
use App\Events\UseCases\Requests\LinkFundraisingEventRequest;
use App\Events\UseCases\Requests\SponsorshipPackageRequest;
use App\Events\UseCases\Requests\SponsorshipPledgeRequest;
use App\Events\UseCases\Requests\VoidExpenseRequest;
use App\Events\UseCases\UpdateSponsorshipPackageInteractor;
use App\Events\UseCases\VoidEventContributionInteractor;
use App\Events\UseCases\VoidSponsorshipPledgeInteractor;
use App\Foundation\Entities\Money;
use App\Foundation\IO\Http\Controllers\Controller;
use App\Fundraising\Entities\ContributionType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** An event's Sponsors & donations tab. Each action calls one interactor. */
class EventSupportController extends Controller
{
    public function index(Request $request, string $event, GetEventSupportInteractor $get): Response
    {
        return Inertia::render('admin/events/sponsors', $get->execute($request->user(), $event, $request->string('supporter')->toString()));
    }

    public function link(Request $request, string $event, LinkFundraisingEventInteractor $link): RedirectResponse
    {
        $link->execute($request->user(), $event, LinkFundraisingEventRequest::validateAndCreate($request->all()));

        return back()->with('success', 'Linked. Its sponsorships and donations now show here.');
    }

    public function addPackage(Request $request, string $event, AddSponsorshipPackageInteractor $add): RedirectResponse
    {
        $package = $add->execute($request->user(), $event, SponsorshipPackageRequest::validateAndCreate($request->all()));

        return back()->with('success', "{$package->name} package added.");
    }

    public function updatePackage(Request $request, string $event, string $package, UpdateSponsorshipPackageInteractor $update): RedirectResponse
    {
        $saved = $update->execute($request->user(), $event, $package, SponsorshipPackageRequest::validateAndCreate($request->all()));

        return back()->with('success', "{$saved->name} package saved.");
    }

    public function deletePackage(Request $request, string $event, string $package, DeleteSponsorshipPackageInteractor $delete): RedirectResponse
    {
        $delete->execute($request->user(), $event, $package);

        return back()->with('success', 'Package removed.');
    }

    public function pledge(Request $request, string $event, RecordSponsorshipPledgeInteractor $record): RedirectResponse
    {
        $pledge = $record->execute($request->user(), $event, SponsorshipPledgeRequest::validateAndCreate($request->all()));

        return back()->with('success', "Pledge of {$this->money($pledge->amount_cents)} from {$pledge->supporter->name} recorded.");
    }

    public function voidPledge(Request $request, string $event, string $pledge, VoidSponsorshipPledgeInteractor $void): RedirectResponse
    {
        $void->execute($request->user(), $event, $pledge, VoidExpenseRequest::validateAndCreate($request->all()));

        return back()->with('success', 'Pledge voided. It no longer counts as owed.');
    }

    public function benefit(Request $request, string $event, string $benefit, MarkBenefitDeliveredInteractor $mark): RedirectResponse
    {
        $saved = $mark->execute($request->user(), $event, $benefit, BenefitDeliveredRequest::validateAndCreate($request->all()));

        return back()->with('success', $saved->delivered_at === null ? 'Marked as not given yet.' : 'Marked as given.');
    }

    public function contribute(Request $request, string $event, RecordEventContributionInteractor $record): RedirectResponse
    {
        $data = EventContributionRequest::validateAndCreate($request->all());
        $line = $record->execute($request->user(), $event, $data);
        $what = $line->type === ContributionType::Sponsorship ? 'Sponsorship' : 'Donation';
        $thanks = $data->sendThanks && $line->supporter->email !== null ? ' A thank-you email has gone to them.' : '';

        return back()->with('success', "{$what} of {$this->money($line->amount_cents)} from {$line->supporter->name} recorded.{$thanks}");
    }

    public function voidContribution(Request $request, string $event, string $contribution, VoidEventContributionInteractor $void): RedirectResponse
    {
        $void->execute($request->user(), $event, $contribution, VoidExpenseRequest::validateAndCreate($request->all()));

        return back()->with('success', 'Voided. It no longer counts.');
    }

    private function money(int $cents): string
    {
        return Money::fromCents($cents)->format();
    }
}
