<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ActivityController extends Controller
{
    public function __invoke(Request $request): Response
    {
        return Inertia::render('Activity', [
            'activities' => Activity::where('user_id', $request->user()->id)->latest('id')->simplePaginate(50)
                ->through(fn (Activity $activity) => $activity->only('id', 'site_id', 'site_name', 'message', 'created_at')),
        ]);
    }
}
