<?php

namespace App\Http\Controllers;

use App\Models\AboutMe;

class AboutMeController extends Controller
{
    public function show(): AboutMe
    {
        return AboutMe::query()->firstOrFail();
    }
}
