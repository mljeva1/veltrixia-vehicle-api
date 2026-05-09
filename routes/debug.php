<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request;

Route::get('/api/v1/debug/login', function (Request $request) {
    return response()->json([
        'method' => $request->getMethod(),
        'path' => $request->getPathInfo(),
        'headers' => [
            'Content-Type' => $request->header('Content-Type'),
            'Accept' => $request->header('Accept'),
            'X-CSRF-TOKEN' => $request->header('X-CSRF-TOKEN'),
        ],
        'query' => $request->query(),
        'form' => $request->request->all(),
        'json' => $request->json()->all(),
        'session_id' => $request->session()?->getId(),
        'session_data' => $request->session()?->all(),
    ]);
});
