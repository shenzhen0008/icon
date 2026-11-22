<?php

namespace App\Modules\Home\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Home\Services\HomeHeroPanelService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class HomeHeroPanelFeedController extends Controller
{
    public function __construct(private readonly HomeHeroPanelService $homeHeroPanelService)
    {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'mode' => ['nullable', 'string', Rule::in(['demo', 'live'])],
            'view' => ['nullable', 'string', Rule::in(['summary'])],
        ]);

        $mode = (string) ($validated['mode'] ?? 'demo');
        $userId = auth('web')->id();

        if ($mode === 'live' && ($validated['view'] ?? null) === 'summary') {
            return response()->json($this->homeHeroPanelService->resolveLiveSummary($userId));
        }

        return response()->json(
            $this->homeHeroPanelService->resolve($mode, $userId)
        );
    }
}
