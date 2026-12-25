<?php

// Маршруты системы бронирования переговорных комнат.


use App\Controllers\BookingApiController;
use App\Controllers\RoomApiController;
use App\Controllers\UserApiController;

// REST API системы бронирования.

// Бронирования.
$router->get('/api/bookings', [BookingApiController::class, 'index']);
$router->get('/api/bookings/{id}', [BookingApiController::class, 'show']);
$router->post('/api/bookings', [BookingApiController::class, 'store']);
$router->put('/api/bookings/{id}', [BookingApiController::class, 'update']);
$router->patch('/api/bookings/{id}', [BookingApiController::class, 'update']);
$router->delete('/api/bookings/{id}', [BookingApiController::class, 'destroy']);

// Переговорные комнаты.
$router->get('/api/rooms', [RoomApiController::class, 'index']);
$router->get('/api/rooms/{id}/bookings', [RoomApiController::class, 'bookings']);
$router->get('/api/rooms/{id}', [RoomApiController::class, 'show']);
$router->post('/api/rooms', [RoomApiController::class, 'store']);
$router->put('/api/rooms/{id}', [RoomApiController::class, 'update']);
$router->patch('/api/rooms/{id}', [RoomApiController::class, 'update']);
$router->delete('/api/rooms/{id}', [RoomApiController::class, 'destroy']);

// Пользователи.
$router->get('/api/users', [UserApiController::class, 'index']);
$router->get('/api/users/{id}', [UserApiController::class, 'show']);
$router->post('/api/users', [UserApiController::class, 'store']);
$router->put('/api/users/{id}', [UserApiController::class, 'update']);
$router->patch('/api/users/{id}', [UserApiController::class, 'update']);
$router->delete('/api/users/{id}', [UserApiController::class, 'destroy']);

// Авторизация (лабораторная №9).
$router->post('/api/login', [\App\Controllers\AuthController::class, 'login']);
$router->get('/api/me', [\App\Controllers\AuthController::class, 'me']);
$router->post('/api/logout', [\App\Controllers\AuthController::class, 'logout']);

$router->get('/api/reports/summary', [\App\Controllers\ReportApiController::class, 'summary']);

$router->post('/api/reports', [\App\Controllers\AsyncApiController::class, 'create']);
$router->get('/api/reports/{id}/download', [\App\Controllers\AsyncApiController::class, 'download']);
$router->get('/api/reports/{id}', [\App\Controllers\AsyncApiController::class, 'show']);
$router->get('/api/notifications', [\App\Controllers\AsyncApiController::class, 'notifications']);
$router->get('/api/queue/stats', [\App\Controllers\AsyncApiController::class, 'stats']);

$router->get('/api/events', [\App\Controllers\EventApiController::class, 'index']);
$router->get('/api/debug/error', [\App\Controllers\EventApiController::class, 'debugError']);

$router->get('/api/search', [\App\Controllers\SearchApiController::class, 'index']);
$router->get('/api/search/suggest', [\App\Controllers\SearchApiController::class, 'suggest']);

// ЛР15: функции AI адаптированы к предметной области бронирований.
$router->get('/api/ai/status', [\App\Controllers\AiApiController::class,'status']);
$router->post('/api/bookings/{id}/ai/summary', [\App\Controllers\AiApiController::class,'summary']);
$router->post('/api/ai/describe', [\App\Controllers\AiApiController::class,'describe']);
$router->post('/api/bookings/{id}/ai/classify', [\App\Controllers\AiApiController::class,'classify']);
$router->post('/api/bookings/{id}/ai/agenda', [\App\Controllers\AiApiController::class,'agenda']);
$router->post('/api/ai/ask', [\App\Controllers\AiApiController::class,'ask']);
$router->post('/api/rooms/{id}/ai/summary', [\App\Controllers\AiApiController::class,'createRoomSummary']);
$router->get('/api/ai/jobs/{id}', [\App\Controllers\AiApiController::class,'job']);
