<?php

namespace App\Http\Middleware;

use App\Support\MenuPeran;
use App\Support\NotifikasiPeran;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Props yang tersedia di semua halaman (usePage().props).
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'app' => [
                'nama' => config('app.name'),
            ],
            'flash' => function () use ($request) {
                $status = $request->session()->get('status') ?? $request->session()->get('success');
                $error = $request->session()->get('error');
                $warning = $request->session()->get('warning');
                $info = $request->session()->get('info');

                return [
                    'status' => $status,
                    'error' => $error,
                    'warning' => $warning,
                    'info' => $info,
                    'id' => ($status || $error || $warning || $info) ? uniqid('fl_', true) : null,
                ];
            },
            'auth' => [
                'user' => $user ? [
                    'id_pengguna' => $user->id_pengguna,
                    'name' => $user->nama_lengkap,
                    'nama_lengkap' => $user->nama_lengkap,
                    'email' => $user->email,
                    'username' => $user->username,
                    'peran' => $user->peran?->nama_peran,
                    'semua_peran' => $user->namaSemuaPeran(),
                    'peran_label' => collect($user->namaSemuaPeran())->sort()->implode(' + '),
                ] : null,
            ],
            'tanggal' => now()->locale('id')->translatedFormat('j F Y'),
            'peranAktif' => fn () => $user ? MenuPeran::peranAktif($user, $request) : null,
            'menu' => fn () => $user ? MenuPeran::untuk($user, $request) : [],
            'notifikasi' => fn () => $user ? NotifikasiPeran::untuk($user) : ['total' => 0, 'items' => []],
        ];
    }
}
