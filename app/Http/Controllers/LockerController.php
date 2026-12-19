<?php

namespace App\Http\Controllers;

use App\Http\Requests\AssignLockerRequest;
use App\Http\Requests\StoreLockerRequest;
use App\Http\Requests\UpdateLockerStatusRequest;
use App\Models\Locker;
use App\Models\Parcel;
use App\Services\LockerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class LockerController extends Controller
{
    public function __construct(private LockerService $lockers) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Locker::class);

        $search = substr($request->string('q')->trim()->value(), 0, 100);
        $status = $request->string('status')->value();
        $status = in_array($status, Locker::STATUSES, true) ? $status : '';

        $counts = Locker::query()
            ->selectRaw('status, COUNT(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status');

        $lockers = Locker::query()
            ->with(['activeAssignment.parcel:id,tracking_number,recipient_name,status'])
            ->when($search !== '', fn ($query) => $query->where(fn ($matches) => $matches
                ->whereLike('code', '%'.$search.'%')
                ->orWhereLike('location', '%'.$search.'%')))
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->orderBy('code')
            ->get();

        $total = $counts->sum();

        return view('portal', [
            'page' => 'lockers',
            'data' => compact('lockers', 'counts', 'total', 'search', 'status'),
        ]);
    }

    public function store(StoreLockerRequest $request): RedirectResponse
    {
        $locker = $this->lockers->create($request->validated());

        return redirect()
            ->route('lockers.index')
            ->with('status', 'Virtual locker '.$locker->code.' created.');
    }

    public function updateStatus(UpdateLockerStatusRequest $request, Locker $locker): RedirectResponse
    {
        $validated = $request->validated();

        $updated = $this->lockers->updateStatus(
            $locker,
            $validated['status'],
            $validated['notes'] ?? null,
            array_key_exists('notes', $validated),
        );

        return redirect()
            ->route('lockers.index')
            ->with('status', 'Locker '.$updated->code.' status updated to '.$updated->status.'.');
    }

    public function assign(AssignLockerRequest $request, Parcel $parcel): RedirectResponse
    {
        $locker = Locker::query()->findOrFail((int) $request->validated('locker_id'));
        Gate::authorize('assign', $locker);

        $assignment = $this->lockers->assignToParcel($parcel, $locker, $request->user());

        return redirect()
            ->route('parcels.show', $parcel)
            ->with('status', 'Assigned locker '.$assignment->locker->code.' to parcel '.$parcel->tracking_number.'.');
    }
}
