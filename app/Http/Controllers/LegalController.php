<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

final class LegalController extends Controller
{
    public function __invoke(string $documento = 'terminos'): View
    {
        return view('legal', ['documento' => $documento]);
    }
}
