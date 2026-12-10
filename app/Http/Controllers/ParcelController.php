<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreParcelRequest;
use App\Http\Requests\UpdateParcelRequest;
use App\Models\Parcel;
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

        return view('portal', ['page' => 'parcel', 'data' => ['parcel' => $parcel->load('registrar:id,name')]]);
    }

    public function edit(Parcel $parcel): View
    {
        Gate::authorize('update', $parcel);

        return view('portal', ['page' => 'parcel-form', 'data' => compact('parcel')]);
    }

    public function update(UpdateParcelRequest $request, Parcel $parcel): RedirectResponse
    {
        $this->parcels->update($parcel, $request->validated());

        return redirect()->route('parcels.show', $parcel)->with('status', 'Parcel updated.');
    }

    public function ready(Parcel $parcel): RedirectResponse
    {
        Gate::authorize('ready', $parcel);
        $this->parcels->ready($parcel);

        return redirect()->route('parcels.show', $parcel)->with('status', 'Parcel is ready for pickup.');
    }

    public function cancel(Parcel $parcel): RedirectResponse
    {
        Gate::authorize('cancel', $parcel);
        $this->parcels->cancel($parcel);

        return redirect()->route('parcels.show', $parcel)->with('status', 'Parcel cancelled.');
    }
}
