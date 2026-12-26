<?php

namespace App\Exceptions;

use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * The list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     */
    public function register(): void
    {
        $this->reportable(function (Throwable $e) {
            //
        });

        $this->renderable(function (\Illuminate\Http\Exceptions\PostTooLargeException $e, $request) {
            $message = 'The uploaded files are too large for one request. Refresh the admin Settings page and upload the APK again.';
            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 413);
            }
            if ($request->is('admin/sitesettings/*')) {
                return response('<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Upload too large</title></head><body><h1>Upload too large</h1><p>'.e($message).'</p><p><a href="'.e(url('admin/sitesettings')).'#set-app">Return to app settings</a></p></body></html>', 413);
            }
        });
    }
    
}
