<?php

declare(strict_types=1);

use Crema\ControlDesk\Http\IncidentController;
use Crema\ControlDesk\Http\OverviewController;
use Crema\ControlDesk\Http\PromptController;
use Illuminate\Support\Facades\Route;

// Everybody who signs in may look. Acting needs the right role.
Route::get('/', OverviewController::class)->name('control');
Route::get('/incidents', [IncidentController::class, 'index'])->name('control.incidents');
Route::get('/incidents/{id}', [IncidentController::class, 'show'])->whereUuid('id')->name('control.incident');
Route::get('/prompts', [PromptController::class, 'index'])->name('control.prompts');
Route::get('/prompts/{key}', [PromptController::class, 'show'])->name('control.prompt');
Route::get('/costs', [PromptController::class, 'costs'])->name('control.costs');

Route::middleware('role:operations')->group(function (): void {
    Route::post('/incidents/compare', [IncidentController::class, 'compare'])->name('control.compare');
    Route::post('/incidents/{id}/approve', [IncidentController::class, 'approve'])->whereUuid('id')->name('control.approve');
});
Route::post('/prompts/{key}/{version}/evaluate', [PromptController::class, 'evaluate'])
    ->whereNumber('version')->middleware('role:prompt_author,prompt_approver')->name('control.evaluate');
Route::post('/prompts/{key}/{version}/activate', [PromptController::class, 'activate'])
    ->whereNumber('version')->middleware('role:prompt_approver')->name('control.activate');
