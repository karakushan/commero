<?php

namespace Commero\Http\Controllers;

use Commero\Exceptions\NovaPoshtaException;
use Commero\Models\ShippingMethod;
use Commero\Services\NovaPoshtaService;
use Commero\Services\NovaPostService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CheckoutDeliveryController extends Controller
{
    public function cities(Request $request, NovaPoshtaService $novaPoshtaService, NovaPostService $novaPostService): JsonResponse
    {
        $validated = $request->validate([
            'query' => ['required', 'string', 'min:2', 'max:255'],
            'shipping_method_id' => ['nullable', 'integer'],
        ]);

        $country = $this->internationalCountry($validated['shipping_method_id'] ?? null);

        return $this->respond(fn (): array => $country
            ? $novaPostService->searchSettlements($country, $validated['query'])
            : $novaPoshtaService->searchSettlements($validated['query']));
    }

    public function warehouses(Request $request, NovaPoshtaService $novaPoshtaService, NovaPostService $novaPostService): JsonResponse
    {
        $validated = $request->validate([
            'city_ref' => ['required', 'string', 'max:255'],
            'shipping_method_id' => ['nullable', 'integer'],
        ]);

        $country = $this->internationalCountry($validated['shipping_method_id'] ?? null);

        return $this->respond(fn (): array => $country
            ? $novaPostService->getWarehouses($country, $validated['city_ref'])
            : $novaPoshtaService->getWarehouses($validated['city_ref']));
    }

    private function internationalCountry(mixed $shippingMethodId): ?string
    {
        if (! $shippingMethodId) {
            return null;
        }

        return ShippingMethod::query()
            ->where('is_active', true)
            ->find((int) $shippingMethodId)
            ?->novaPostCountryCode();
    }

    /**
     * @param  callable(): array  $resolver
     */
    private function respond(callable $resolver): JsonResponse
    {
        try {
            return response()->json(['data' => $resolver()]);
        } catch (NovaPoshtaException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'data' => [],
            ], 422);
        }
    }
}
