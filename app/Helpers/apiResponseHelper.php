<?php

use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;

function successResponse($data = null, $message = 'Operation successful.', int $httpCode = Response::HTTP_OK): JsonResponse
{
    return response()->json([
        'status' => true,
        'message' => $message,
        'data' => $data
    ], $httpCode);
}

function errorResponse($message = 'Something was wrong!', int $httpCode = Response::HTTP_INTERNAL_SERVER_ERROR, array|string|null $data = null): JsonResponse
{
    $data = $data ? (is_string($data) ? ['data' => $data] : $data) : [];
    return response()->json([
        'status' => false,
        'message' => $message,
        ...$data
    ], $httpCode);
}

function citsmp(string $method, string $url, array $data = [])
{
    $method = strtolower($method);
    try {
        $headers = setCitsmpHeader($data);
    } catch (Exception $e) {
        throw new Exception($e->getMessage(), $e->getCode());
    }
    if (in_array($method, ['get', 'post', 'put', 'patch', 'delete']) && count($headers) == 2) {
        $fullUrl = config('citsmp.url') . $url;
        return Http::withHeaders($headers)->$method($fullUrl, $data)->json();
    } else {
        throw new InvalidArgumentException("Invalid HTTP method: $method");
    }
}


function setCitsmpHeader(array $data = []): array
{
    $query = http_build_query($data);
    $data = [];
    $data['Request-time'] = Carbon::now()->toString();
    $data['Authorization'] = md5(config('citsmp.key') . $query . $data['Request-time'] . config('citsmp.secret'));
    return $data;
}
