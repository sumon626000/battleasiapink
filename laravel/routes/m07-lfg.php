<?php

// Module 07 — Squad Finder (LFG) + persistent squads. Owned by the M07 build.

use App\Http\Controllers\Api\M07\AdminLfgController;
use App\Http\Controllers\Api\M07\LfgController;
use App\Http\Controllers\Api\M07\SquadController;
use App\Http\Middleware\M07Throttle;
use Illuminate\Support\Facades\Route;

// ---- player: Squad Finder ----
Route::middleware('jwt.auth')->prefix('v2/lfg')->group(function () {
    Route::get('config', [LfgController::class, 'config']);
    Route::get('posts', [LfgController::class, 'index'])->middleware(M07Throttle::class.':120,1');
    Route::post('posts', [LfgController::class, 'store'])->middleware(M07Throttle::class.':20,1');
    Route::get('mine', [LfgController::class, 'mine']);
    Route::get('applications/mine', [LfgController::class, 'myApplications']);
    Route::post('applications/{id}/accept', [LfgController::class, 'accept'])->whereNumber('id')->middleware(M07Throttle::class.':60,1');
    Route::post('applications/{id}/decline', [LfgController::class, 'decline'])->whereNumber('id')->middleware(M07Throttle::class.':60,1');
    Route::post('applications/{id}/withdraw', [LfgController::class, 'withdraw'])->whereNumber('id')->middleware(M07Throttle::class.':60,1');
    Route::get('posts/{id}', [LfgController::class, 'show'])->whereNumber('id');
    Route::post('posts/{id}/close', [LfgController::class, 'close'])->whereNumber('id');
    Route::get('posts/{id}/applications', [LfgController::class, 'applications'])->whereNumber('id');
    Route::post('posts/{id}/apply', [LfgController::class, 'apply'])->whereNumber('id')->middleware(M07Throttle::class.':30,1');
    Route::post('posts/{id}/report', [LfgController::class, 'report'])->whereNumber('id')->middleware(M07Throttle::class.':10,1');
});

// ---- player: squads ----
Route::middleware('jwt.auth')->prefix('v2/squads')->group(function () {
    Route::get('/', [SquadController::class, 'index'])->middleware(M07Throttle::class.':120,1');
    Route::post('/', [SquadController::class, 'store'])->middleware(M07Throttle::class.':10,1');
    Route::get('mine', [SquadController::class, 'mine']);
    Route::get('invites/mine', [SquadController::class, 'myInvites']);
    Route::post('invites/{inviteId}/accept', [SquadController::class, 'acceptInvite'])->whereNumber('inviteId')->middleware(M07Throttle::class.':30,1');
    Route::post('invites/{inviteId}/decline', [SquadController::class, 'declineInvite'])->whereNumber('inviteId')->middleware(M07Throttle::class.':30,1');
    Route::post('invites/{inviteId}/revoke', [SquadController::class, 'revokeInvite'])->whereNumber('inviteId')->middleware(M07Throttle::class.':30,1');
    Route::get('{id}', [SquadController::class, 'show'])->whereNumber('id');
    Route::put('{id}', [SquadController::class, 'update'])->whereNumber('id')->middleware(M07Throttle::class.':30,1');
    Route::post('{id}/logo', [SquadController::class, 'logo'])->whereNumber('id')->middleware(M07Throttle::class.':10,1');
    Route::get('{id}/invites', [SquadController::class, 'invites'])->whereNumber('id');
    Route::post('{id}/invites', [SquadController::class, 'invite'])->whereNumber('id')->middleware(M07Throttle::class.':30,1');
    Route::post('{id}/invite-link', [SquadController::class, 'inviteLink'])->whereNumber('id')->middleware(M07Throttle::class.':10,1');
    Route::get('{id}/join-preview', [SquadController::class, 'joinPreview'])->whereNumber('id')->middleware(M07Throttle::class.':60,1');
    Route::post('{id}/join', [SquadController::class, 'join'])->whereNumber('id')->middleware(M07Throttle::class.':20,1');
    Route::post('{id}/apply', [SquadController::class, 'apply'])->whereNumber('id')->middleware(M07Throttle::class.':20,1');
    Route::get('{id}/requests', [SquadController::class, 'requests'])->whereNumber('id');
    Route::post('{id}/leave', [SquadController::class, 'leave'])->whereNumber('id');
    Route::post('{id}/kick', [SquadController::class, 'kick'])->whereNumber('id')->middleware(M07Throttle::class.':30,1');
    Route::post('{id}/transfer', [SquadController::class, 'transfer'])->whereNumber('id')->middleware(M07Throttle::class.':10,1');
    Route::put('{id}/members/{userId}', [SquadController::class, 'memberRole'])->whereNumber('id')->whereNumber('userId')->middleware(M07Throttle::class.':30,1');
    Route::post('{id}/disband', [SquadController::class, 'disband'])->whereNumber('id')->middleware(M07Throttle::class.':5,1');
    Route::get('{id}/chat', [SquadController::class, 'chat'])->whereNumber('id')->middleware(M07Throttle::class.':120,1');
    Route::post('{id}/chat', [SquadController::class, 'chatSend'])->whereNumber('id')->middleware(M07Throttle::class.':20,1');
    Route::post('{id}/report', [SquadController::class, 'report'])->whereNumber('id')->middleware(M07Throttle::class.':10,1');
});

// ---- admin ----
Route::middleware('jwt.admin')->prefix('v3/lfg')->group(function () {
    Route::get('stats', [AdminLfgController::class, 'stats']);
    Route::get('posts', [AdminLfgController::class, 'posts']);
    Route::post('posts/{id}/remove', [AdminLfgController::class, 'removePost'])->whereNumber('id');
    Route::get('squads', [AdminLfgController::class, 'squads']);
    Route::get('squads/{id}', [AdminLfgController::class, 'squad'])->whereNumber('id');
    Route::post('squads/{id}/disband', [AdminLfgController::class, 'disbandSquad'])->whereNumber('id');
    Route::get('reports', [AdminLfgController::class, 'reports']);
    Route::post('reports/{id}/resolve', [AdminLfgController::class, 'resolveReport'])->whereNumber('id');
    Route::get('roles', [AdminLfgController::class, 'roles']);
    Route::put('roles', [AdminLfgController::class, 'saveRoles']);
});
