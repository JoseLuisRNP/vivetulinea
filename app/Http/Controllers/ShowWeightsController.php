<?php

namespace App\Http\Controllers;

use App\Support\UserTime;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ShowWeightsController extends Controller
{
    public function show(Request $request)
    {
        $range = $request->input('range', '3months');
        $query = auth()->user()->weights();

        // Apply date range filter
        switch ($range) {
            case '1month':
                $query->where('date', '>=', UserTime::today()->subMonth());
                break;
            case '3months':
                $query->where('date', '>=', UserTime::today()->subMonths(3));
                break;
            case '6months':
                $query->where('date', '>=', UserTime::today()->subMonths(6));
                break;
            case '1year':
                $query->where('date', '>=', UserTime::today()->subYear());
                break;
        }

        $weights = $query->orderBy('date')->get();
        $weights = $weights->map(function ($weight, $index) {
            return [
                'id' => $weight->id,
                'index' => $index + 1,
                'value' => (float) $weight->value,
                'date' => $weight->date->format('d/m/Y'),
            ];
        });

        return Inertia::render('WeightInfo', [
            'weights' => $weights,
            'targetWeight' => auth()->user()->target_weight,
            'selectedRange' => $range,
        ]);
    }
}
