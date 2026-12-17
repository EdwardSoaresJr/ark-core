<?php

namespace App\Ark\Operations\Settings;

use App\Ark\Operations\Payments\CardProcessorPreference;
use App\Ark\Platform\SaasProviderConfigurationGate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

final class ShopCardProcessorPreferenceController
{
    public function __invoke(Request $request, CardProcessorPreference $preference): RedirectResponse
    {
        if (! SaasProviderConfigurationGate::allowsCardCaptureSettings()) {
            return SaasProviderConfigurationGate::refuseCardCaptureSettings();
        }

        $data = $request->validate([
            'processor' => ['required', 'string', Rule::in(['ark_pay', 'square'])],
        ]);

        try {
            $preference->choose($data['processor']);
        } catch (RuntimeException $exception) {
            return redirect()
                ->route('operations.settings.shop.edit', ['section' => 'payments'])
                ->withErrors(['processor' => $exception->getMessage()]);
        }

        return redirect()
            ->route('operations.settings.shop.edit', ['section' => 'payments'])
            ->with('status', 'Card processor for new payments saved. A payment already started stays with the processor that started it.');
    }
}
