<?php

namespace App\Http\Controllers;

use App\Pages\HomePage;
use Illuminate\Contracts\View\View;

final class HomeController extends Controller
{
    public function __invoke(HomePage $page): View
    {
        return view('home', ['page' => $page->make()]);
    }
}
