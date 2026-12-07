<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\MuseRespondRequest;
use App\Services\Muse\MuseResponderService;
use Illuminate\Http\JsonResponse;

class MuseResponderController extends Controller
{
    public function __construct(
        private readonly MuseResponderService $responder,
    ) {}

    /**
     * Generates a guarded MUSE response compatible with `MuseClient`.
     */
    public function respond(MuseRespondRequest $request): JsonResponse
    {
        $result = $this->responder->respond($request->validated());

        return response()->json($result, 200);
    }
}
