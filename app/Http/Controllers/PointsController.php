<?php

namespace App\Http\Controllers;

use App\Models\Food;
use App\Models\Guideline;
use App\Support\UserTime;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class PointsController extends Controller
{
    public function show($food = null)
    {
        if ($food) {
            $food = \request('recipe') ? auth()->user()->recipes()->find($food) : Food::find($food);
        }

        return Inertia::render('Points', [
            'food' => $food,
        ]);
    }

    public function store()
    {
        $this->validate(\request(), [
            'points' => 'required|numeric',
            'quantity' => 'required|numeric',
            'name' => 'string',
            'color' => Rule::in(['yellow', 'blue', 'green', 'red', 'black']),
            'time_of_day' => Rule::in(['Desayuno', 'Media mañana', 'Almuerzo', 'Merienda', 'Cena']),
            'consumed_at' => 'required|date',
            'recipe_id' => ['nullable', Rule::exists('recipes', 'id')->where('user_id', auth()->id())],
        ]);

        auth()->user()->meals()->create([
            'points' => \request('points'),
            'quantity' => \request('quantity'),
            'name' => \request('name'),
            'color' => \request('color'),
            'time_of_day' => \request('time_of_day'),
            'consumed_at' => UserTime::consumedAt(\request('consumed_at')),
            'special_no_count' => \request('special_no_count') ?? false,
            'oil_no_count' => \request('oil_no_count') ?? false,
            'recipe_id' => \request('recipe_id'),
        ]);

        return redirect()->route('dashboard')->with('success', 'Puntos registrados correctamente');
    }

    public function destroy($meal)
    {
        auth()->user()->meals()->find($meal)?->delete();

        return redirect()->back()->with('success', 'Alimento borrado');
    }

    public function noCountDay()
    {
        $this->validate(\request(), [
            'date' => 'required|date',
        ]);

        auth()->user()->noCountDays()->create([
            'date' => UserTime::day(\request('date')),
        ]);

        return redirect()->back()->with('message', 'Día de no contar puntos iniciado correctamente');
    }

    public function cancelNoCountDay()
    {
        $this->validate(\request(), [
            'date' => 'required|date',
        ]);

        auth()->user()->noCountDays()->whereDate('date', UserTime::day(\request('date'))->toDateString())->get()->each->delete();

        return redirect()->back()->with('message', 'Día de no contar puntos cancelado');
    }

    public function storeGuideline(Guideline $guideline)
    {
        $this->authorize('update', $guideline);

        $this->validate(\request(), [
            'water' => 'required|numeric',
            'fruit' => 'required|numeric',
            'vegetable' => 'required|numeric',
            'sport' => 'required|numeric',
        ]);

        $guideline->update([
            'water' => \request('water') > 20 ? 0 : \request('water'),
            'fruit' => \request('fruit') > 10 ? 0 : \request('fruit'),
            'vegetable' => \request('vegetable') > 10 ? 0 : \request('vegetable'),
            'sport' => \request('sport') > 300 ? 0 : \request('sport'),
        ]);

        return redirect()->back();
    }

    public function noCountFood()
    {
        $search = \request('q');
        $color = \request('color');
        $user = auth()->user();

        return Inertia::render('NoCountFoodList', [
            'foods' => Food::query()
                ->where(function ($q) {
                    $q->where('no_count', true)
                        ->orWhere('special_no_count', true)
                        ->orWhere('oil_no_count', true);
                })
                ->when($search, fn ($q) => $q->where(function ($q) use ($search) {
                    $q->where('name', 'like', "$search%")->orWhere('name', 'like', "%$search%");
                }))
                ->when($color, fn ($q) => $q->where('color', $color))
                ->withExists([
                    'favoritedByUsers as is_favorite' => function ($query) use ($user) {
                        $query->where('users.id', $user->id);
                    },
                ])
                ->orderByDesc('is_favorite')
                ->orderBy('name')
                ->paginate(100)
                ->withQueryString(),
        ]);
    }
}
