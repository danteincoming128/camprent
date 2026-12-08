<?php

use App\Exceptions\AlurException;
use App\Http\Middleware\EnsureRole;
use Illuminate\Http\Request;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([
        \App\Console\Commands\CampRentDemo::class,
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => EnsureRole::class,
        ]);

        // Tamu yang membuka halaman ber-auth diarahkan ke form login.
        $middleware->redirectGuestsTo(fn () => route('login'));

        // Pengguna yang sudah login dan membuka /login diarahkan ke dashboard sesuai role.
        $middleware->redirectUsersTo(fn () => route('dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Langkah yang ditolak oleh aturan alur (activity diagram) ditampilkan sebagai pesan ramah,
        // bukan halaman error. Untuk permintaan AJAX dikirim JSON 422.
        $exceptions->render(function (AlurException $e, Request $request) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage(), 'node' => $e->node], 422);
            }

            return back()->withInput()->with('error', $e->getMessage())->with('error_node', $e->node);
        });
    })->create();
