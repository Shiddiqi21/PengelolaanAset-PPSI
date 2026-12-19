<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ModulBelumTersediaController extends Controller
{
    public function __invoke(Request $request): Response
    {
        return Inertia::render('Modul/Menunggu', [
            'judul' => (string) $request->route('judul', 'Halaman'),
        ]);
    }
}
