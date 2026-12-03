<?php

use App\Http\Controllers\Api\AttachmentController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin');

// Attachment download for the admin panel (session auth); same policy as the API.
Route::get('files/{attachment}', [AttachmentController::class, 'download'])
    ->middleware('auth')
    ->name('attachments.download');

Route::get('files/{attachment}/signed', [AttachmentController::class, 'signed'])
    ->middleware('signed')
    ->name('attachments.signed');
