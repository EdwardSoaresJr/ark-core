<?php

declare(strict_types=1);

namespace App\Ark\Operations\Vendors\Http;

use App\Ark\Operations\Vendors\Actions\DeactivateVendor;
use App\Ark\Operations\Vendors\Actions\ReactivateVendor;
use App\Ark\Operations\Vendors\Actions\UpsertVendor;
use App\Ark\Operations\Vendors\Enums\VendorCategory;
use App\Ark\Operations\Vendors\Vendor;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class VendorSettingsController
{
    public function index(Request $request): View
    {
        $status = $request->string('status')->toString() ?: 'active';
        $q = trim($request->string('q')->toString());

        $vendors = Vendor::query()
            ->when($status === 'active', fn ($query) => $query->active())
            ->when($status === 'inactive', fn ($query) => $query->inactive())
            ->when($q !== '', function ($query) use ($q): void {
                $like = '%'.$q.'%';
                $query->where(function ($inner) use ($like): void {
                    $inner->where('name', 'like', $like)
                        ->orWhere('account_number', 'like', $like)
                        ->orWhere('contact_name', 'like', $like)
                        ->orWhere('phone', 'like', $like)
                        ->orWhere('email', 'like', $like);
                });
            })
            ->orderBy('name')
            ->paginate(40)
            ->withQueryString();

        return view('operations.settings.vendors', [
            'vendors' => $vendors,
            'status' => $status,
            'q' => $q,
            'categories' => VendorCategory::cases(),
            'editing' => null,
        ]);
    }

    public function create(): View
    {
        return view('operations.settings.vendors-form', [
            'vendor' => new Vendor,
            'categories' => VendorCategory::cases(),
        ]);
    }

    public function store(Request $request, UpsertVendor $upsert): RedirectResponse
    {
        $vendor = $upsert->handle($this->validated($request));

        return redirect()
            ->route('operations.settings.vendors.index')
            ->with('status', 'Vendor “'.$vendor->displayName().'” saved.');
    }

    public function edit(Vendor $vendor): View
    {
        return view('operations.settings.vendors-form', [
            'vendor' => $vendor,
            'categories' => VendorCategory::cases(),
        ]);
    }

    public function update(Request $request, Vendor $vendor, UpsertVendor $upsert): RedirectResponse
    {
        $vendor = $upsert->handle($this->validated($request), $vendor);

        return redirect()
            ->route('operations.settings.vendors.index')
            ->with('status', 'Vendor “'.$vendor->displayName().'” updated.');
    }

    public function deactivate(Vendor $vendor, DeactivateVendor $deactivate): RedirectResponse
    {
        $deactivate->handle($vendor);

        return redirect()
            ->route('operations.settings.vendors.index', request()->query())
            ->with('status', 'Vendor deactivated. Historical repair-order links are kept.');
    }

    public function reactivate(Vendor $vendor, ReactivateVendor $reactivate): RedirectResponse
    {
        $reactivate->handle($vendor);

        return redirect()
            ->route('operations.settings.vendors.index', ['status' => 'active'])
            ->with('status', 'Vendor reactivated.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'category' => ['nullable', 'string', Rule::in(VendorCategory::values())],
            'account_number' => ['nullable', 'string', 'max:255'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:64'],
            'email' => ['nullable', 'email', 'max:255'],
            'website' => ['nullable', 'string', 'max:255'],
            'ordering_portal_url' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);
    }
}
