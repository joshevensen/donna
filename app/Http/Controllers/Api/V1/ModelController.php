<?php

namespace App\Http\Controllers\Api\V1;

use App\Catalog\Catalog;
use App\Http\Controllers\Controller;
use App\Http\Resources\AiModelResource;
use App\Models\AiModel;
use App\Models\CapabilitySetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ModelController extends Controller
{
    /**
     * The model catalog for `/models`: what each capability uses with its
     * margin and floor, then every model with its status, price and, per
     * capability, its place and latest score.
     */
    public function index(Request $request, Catalog $catalog): JsonResponse
    {
        $current = $catalog->current();

        return response()->json(['data' => [
            'settings' => $catalog->settings()->map(fn (CapabilitySetting $setting): array => [
                'capability' => $setting->capability->value,
                'model_id' => $setting->model->model_id,
                'display_name' => $setting->model->name(),
                'margin' => $setting->margin,
                'floor' => $setting->floor,
            ])->all(),
            'models' => $catalog->models()->map(fn (AiModel $model): array => (new AiModelResource($model, $current))->resolve($request))->all(),
        ]]);
    }
}
