<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Package;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PackageController extends Controller
{
    /**
     * Purchasable packages for the desktop "Paket" page, plus the caller's
     * current entitlements so the page can mark what's already active.
     */
    public function index(Request $request): JsonResponse
    {
        $packages = Package::query()
            ->where('is_active', true)
            ->with(['features' => fn ($query) => $query->orderBy('sort_order')])
            ->orderBy('price')
            ->get()
            ->map(fn (Package $package) => [
                'id' => $package->id,
                'name' => $package->name,
                'slug' => $package->slug,
                'description' => $package->description,
                'price' => (int) round((float) $package->price),
                'duration_unit' => $package->duration_unit,
                'duration_label' => $package->durationLabel(),
                'features' => $package->features->map(fn ($feature) => [
                    'key' => $feature->key,
                    'name' => $feature->name,
                ])->values(),
            ]);

        return response()->json([
            'packages' => $packages,
            'entitlements' => $request->user()->entitlements(),
        ]);
    }
}
