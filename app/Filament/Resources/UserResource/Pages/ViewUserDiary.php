<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use App\Services\DashboardService;
use App\Support\UserTime;
use Filament\Resources\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;

class ViewUserDiary extends Page
{
    protected static string $resource = UserResource::class;

    protected string $view = 'filament.resources.user-resource.pages.view-user-diary';

    public $record;

    public $selectedDate;

    public function mount($record): void
    {
        $this->record = static::getResource()::getModel()::findOrFail($record);

        abort_unless($this->record->canSeeDiary(auth()->user()), 403);
        $this->selectedDate = UserTime::day(request('date'))->toDateString();
    }

    public function getTitle(): string|Htmlable
    {
        return 'Diario de '.$this->record->name;
    }

    public function getHeading(): string|Htmlable
    {
        return 'Diario de '.$this->record->name;
    }

    public function updatedSelectedDate(): void
    {
        // Livewire will automatically re-render when selectedDate changes
    }

    public function getMealsProperty()
    {
        $date = UserTime::day($this->selectedDate);

        return $this->record->meals()
            ->with('recipe')
            ->whereDate('consumed_at', $date->toDateString())
            ->get()
            ->groupBy('time_of_day');
    }

    public function getTotalPointsByMealProperty()
    {
        $totals = [];
        $times = ['Desayuno', 'Media mañana', 'Almuerzo', 'Merienda', 'Cena'];

        foreach ($times as $time) {
            $meals = $this->meals->get($time, collect());
            $totals[$time] = $meals->sum('points');
        }

        return $totals;
    }

    public function getPointsByColorProperty()
    {
        return app(DashboardService::class)->calculatePointsByColor($this->meals->flatten());
    }

    public function formatPoints($points): string
    {
        $rounded = max(round($points * 2) / 2, 0);
        if ($rounded == intval($rounded)) {
            return (string) intval($rounded);
        }

        return number_format($rounded, 1);
    }

    public function getTotalDayPointsProperty()
    {
        return collect($this->totalPointsByMeal)->sum();
    }

    public function getDisplayedTotalPointsProperty()
    {
        $total = $this->totalDayPoints;
        $dailyPoints = $this->record->daily_points ?? 0;

        // Si se pasa del límite, mostrar el límite como total
        return $total > $dailyPoints ? $dailyPoints : $total;
    }

    public function getExtraPointsProperty()
    {
        $total = $this->totalDayPoints;
        $dailyPoints = $this->record->daily_points ?? 0;

        // Calcular puntos extras si se pasa del límite
        return $total > $dailyPoints ? $total - $dailyPoints : 0;
    }

    public function hasExceededDailyPoints(): bool
    {
        return $this->totalDayPoints > ($this->record->daily_points ?? 0);
    }

    public function getWeeklyExtraPointsProperty()
    {
        return app(DashboardService::class)->weeklyPointsExceeded($this->record, UserTime::day($this->selectedDate));
    }

    public function previousDay(): void
    {
        $this->selectedDate = UserTime::day($this->selectedDate)->subDay()->toDateString();
    }

    public function nextDay(): void
    {
        $this->selectedDate = UserTime::day($this->selectedDate)->addDay()->toDateString();
    }

    public function userWeeklyPoints(): int
    {
        return $this->record->weekly_points ?? 0;
    }

    public function userDailyPoints(): int
    {
        return $this->record->daily_points ?? 0;
    }

    protected function getHeaderActions(): array
    {
        return [
            //
        ];
    }
}
