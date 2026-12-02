<?php

declare(strict_types=1);

namespace App\Modules\Lookup\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Lookup\Support\LookupAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /lookups/{lookup}: the rows a form's dropdown needs (see LookupAccess for who may read which).
 */
class LookupController extends Controller
{
    public function show(Request $request, string $lookup, ?string $id = null): JsonResponse
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(401);
        }
        $definition = LookupAccess::definitions()[$lookup] ?? null;
        if ($definition === null || ($definition['model'] === null) !== ($id === null)) {
            abort(404);
        }
        $access = LookupAccess::access($lookup, $user);
        if ($access === null) {
            abort(403, 'Forbidden.');
        }

        $inner = $request->duplicate([...$request->query(), ...$definition['query']]);
        $inner->setUserResolver(fn () => $user);
        $arguments = ['request' => $inner];
        if ($definition['model'] !== null) {
            $model = $definition['model'];
            $arguments[lcfirst(class_basename($model))] = $model::query()->findOrFail($id);
        }
        /** @var JsonResponse $response */
        $response = app()->call([app($definition['controller']), $definition['method']], $arguments);
        // A document's own party: the form shows all of it (addresses, credit limit, balance).
        if ($access === 'full' || $definition['model'] !== null || $response->getStatusCode() >= 400) {
            return $response;
        }

        $payload = $response->getData(true);
        if (is_array($payload) && array_key_exists('data', $payload)) {
            $payload['data'] = LookupAccess::trim($payload['data']);
        }

        return $response->setData($payload);
    }
}
