<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreParcelRequest;
use App\Http\Requests\UpdateParcelRequest;
use App\Models\Locker;
use App\Models\Parcel;
use App\Services\OtpService;
use App\Services\ParcelService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ParcelController extends Controller
{
    public function __construct(private ParcelService $parcels) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Parcel::class);
        $search = substr($request->string('q')->trim()->value(), 0, 100);
        $status = $request->string('status')->value();
        $status = in_array($status, Parcel::STATUSES, true) ? $status : '';

        $parcels = Parcel::query()
            ->when($search !== '', fn ($query) => $query->where(fn ($matches) => $matches
                ->whereLike('tracking_number', '%'.$search.'%')
                ->orWhereLike('recipient_name', '%'.$search.'%')
                ->orWhereLike('recipient_email', '%'.$search.'%')))
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->latest('id')->paginate(15)
            ->appends(['q' => $search, 'status' => $status]);

        return view('portal', ['page' => 'parcels', 'data' => compact('parcels', 'search', 'status')]);
    }

    public function create(): View
    {
        Gate::authorize('create', Parcel::class);

        return view('portal', ['page' => 'parcel-form']);
    }

    public function store(StoreParcelRequest $request): RedirectResponse
    {
        $parcel = $this->parcels->register($request->validated(), $request->user());

        return redirect()->route('parcels.show', $parcel)->with('status', 'Parcel registered.');
    }

    public function show(Parcel $parcel): View
    {
        Gate::authorize('view', $parcel);

        $assignment = $parcel->activeLockerAssignment()
            ->with('locker:id,code,location,size,status')
            ->first();

        $availableLockers = $assignment === null && $parcel->isEditable()
            ? Locker::query()
                ->where('status', Locker::AVAILABLE)
                ->orderBy('code')
                ->get(['id', 'code', 'location', 'size'])
            : collect();

        return view('portal', [
            'page' => 'parcel',
            'data' => [
                'parcel' => $parcel->load('registrar:id,name'),
                'assignment' => $assignment,
                'previousAssignment' => $assignment ? null : $parcel->lastReleasedAssignment()->with('locker:id,code,location')->first(),
                'deliveryFailed' => $parcel->needsDeliveryRetry(),
                'availableLockers' => $availableLockers,
            ],
        ]);
    }

    public function edit(Parcel $parcel): View
    {
        Gate::authorize('update', $parcel);

        return view('portal', ['page' => 'parcel-form', 'data' => compact('parcel')]);
    }

    public function update(UpdateParcelRequest $request, Parcel $parcel): RedirectResponse
    {
        $this->parcels->update($parcel, $request->validated());

        return $this->deliveryResponse($parcel, 'Parcel updated.');
    }

    public function ready(Request $request, Parcel $parcel): RedirectResponse
    {
        Gate::authorize('ready', $parcel);

        $validated = $request->validate([
            'locker_id' => ['nullable', 'integer', 'exists:lockers,id'],
        ]);

        $lockerId = isset($validated['locker_id']) ? (int) $validated['locker_id'] : null;

        $this->parcels->ready($parcel, $lockerId, $request->user());

        return $this->deliveryResponse($parcel, 'Parcel is ready for pickup.');
    }

    public function retry(Parcel $parcel, OtpService $otps): RedirectResponse
    {
        Gate::authorize('update', $parcel);

        if (! $otps->retryFailedDelivery($parcel)) {
            return redirect()->route('parcels.show', $parcel)->withErrors([
                'retry' => 'No retry sent. Check the latest delivery and locker assignment. Wait 60 seconds between codes. Up to three replacements are allowed in 15 minutes.',
            ]);
        }

        return $this->deliveryResponse($parcel, 'Pickup instructions and a new code were sent.');
    }

    private function deliveryResponse(Parcel $parcel, string $message): RedirectResponse
    {
        $response = redirect()->route('parcels.show', $parcel);

        return $parcel->refresh()->needsDeliveryRetry() ? $response : $response->with('status', $message);
    }

    public function cancel(Parcel $parcel): RedirectResponse
    {
        Gate::authorize('cancel', $parcel);
        $this->parcels->cancel($parcel);

        return redirect()->route('parcels.show', $parcel)->with('status', 'Parcel cancelled.');
    }
}
