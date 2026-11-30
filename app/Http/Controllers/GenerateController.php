<?php

namespace App\Http\Controllers;

use App\Services\PixelforgePricing;
use Inertia\Inertia;
use Inertia\Response;

class GenerateController
{
    public function __invoke(PixelforgePricing $pricing): Response
    {
        return Inertia::render('Generate', ['pricing' => $pricing->cached()]);
    }
}
