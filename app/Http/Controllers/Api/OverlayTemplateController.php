<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\OverlayTemplate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OverlayTemplateController extends Controller
{
    /**
     * Active overlay styles with whether this user may use each one: free
     * styles always, the rest only with the Pro overlay feature.
     */
    public function index(Request $request): JsonResponse
    {
        $hasPro = in_array(OverlayTemplate::PRO_FEATURE, $request->user()->featureKeys(), true);

        $templates = OverlayTemplate::query()
            ->where('is_active', true)
            ->orderBy('widget')
            ->orderBy('sort_order')
            ->get()
            ->map(fn (OverlayTemplate $template) => [
                'widget' => $template->widget,
                'key' => $template->key,
                'name' => $template->name,
                'description' => $template->description,
                'is_free' => $template->is_free,
                'unlocked' => $template->is_free || $hasPro,
            ]);

        return response()->json([
            'pro_feature' => OverlayTemplate::PRO_FEATURE,
            'has_pro' => $hasPro,
            'templates' => $templates,
        ]);
    }
}
