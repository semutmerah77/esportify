<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

use App\Http\Middleware\CheckAdminPengajuanDeadline;
use App\Http\Middleware\CheckAdminPembatalanDeadline;
use App\Http\Middleware\CekStatusAkun;
use App\Http\Middleware\UpdateTerakhirAktif;
use App\Http\Middleware\CekTurnamenDalamPeninjauan;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {

        // Autentikasi API: jangan arahkan request API ke route login.
        $middleware->redirectGuestsTo(
            fn (Request $request) => $request->is('api/*') ? null : '/login'
        );

        // Fase 3 PB-12: akun yang sedang disuspend tidak dapat memakai sesi yang masih aktif.
        $middleware->appendToGroup('api', CekStatusAkun::class);

        // Alias middleware.
        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,

            // Pemeriksaan tenggat keputusan pengajuan Admin.
            'admin.pengajuan.deadline' => CheckAdminPengajuanDeadline::class,
            
            // PB-25: pengajuan pembatalan turnamen > 3 hari belum diproses.
            'admin.pembatalan.deadline' => CheckAdminPembatalanDeadline::class,

            // Revisi Asprak: status online Player di Chat (hanya grup route Player).
            'terakhir.aktif' => UpdateTerakhirAktif::class,

            // Revisi PB-18/PB-19 (R17.15): turnamen Dalam Peninjauan dibekukan (hanya grup route Player).
            'turnamen.peninjauan' => CekTurnamenDalamPeninjauan::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Semua error di /api/* (termasuk belum login) dikembalikan sebagai JSON,
        // walaupun request dibuka langsung dari browser tanpa header Accept: application/json.
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request, \Throwable $e) => $request->is('api/*') || $request->expectsJson()
        );

        $exceptions->render(function (\Spatie\Permission\Exceptions\UnauthorizedException $e, Request $request) {
            if (!$request->is('api/*') && !$request->expectsJson()) {
                return null;
            }

            $permission = $e->getRequiredPermissions();

            return response()->json([
                'success' => false,
                'message' => $permission
                    ? 'Kamu tidak memiliki izin (permission) untuk mengakses fitur ini.'
                    : 'Kamu tidak memiliki akses ke halaman ini.',
                'kode' => $permission ? 'tidak_punya_permission' : 'tidak_punya_akses',
                'permission' => $permission,
            ], 403);
        });
    })
    ->create();