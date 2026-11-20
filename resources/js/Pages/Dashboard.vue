<script setup lang="ts">
  import { Head, router, usePage } from '@inertiajs/vue3';
  import NavBar from '@/Components/Layout/NavBar.vue';
  import { Link } from '@inertiajs/vue3';
  import { computed, onMounted, ref, watch } from 'vue';
  import { times } from '@/data';
  import { watchDebounced, onClickOutside } from '@vueuse/core';
  import { useToast } from 'vue-toastification';
  import {
    roundedPoints,
    getCurrentTimeOfDay,
    parseLocalDate,
    toLocalDateString,
    todayLocalDateString,
  } from '../helpers';
  import SvgIcon from '@/Components/SvgIcon.vue';
  import ziggyRoute from 'ziggy-js';

  interface MealRecipe {
    points: number;
    proteins: number;
    sugars: number;
    fats: number;
    empty_points: number;
  }

  interface Meal {
    id: number;
    name: string;
    points: number;
    quantity: number;
    color: string;
    consumed_at: string;
    oil_no_count: boolean;
    special_no_count: boolean;
    recipe_id: number | null;
    recipe: MealRecipe | null;
  }

  interface Meals {
    [key: string]: Meal[];
  }

  type GuidelineCounter = 'water' | 'fruit' | 'vegetable' | 'sport';

  interface Guideline extends Record<GuidelineCounter, number> {
    id: number;
  }

  const props = defineProps<{
    meals: Meals;
    remainingPoints: number;
    weekPointsConsumedThisDay: number | null;
    weekRemainingPoints: number;
    pointsByColor: Record<string, number>;
    resultSearch: any[];
    noCountDay: boolean;
    guideline: Guideline;
    day: string;
  }>();

  // Local calendar day being shown. It comes from the server so the header
  // and the data always match.
  const dayActive = ref(parseLocalDate(props.day));
  const dayActiveString = computed(() => toLocalDateString(dayActive.value));

  const moveDay = (offset: number) => {
    const next = new Date(dayActive.value);
    next.setDate(next.getDate() + offset);
    dayActive.value = next;
  };

  const nextDay = () => moveDay(1);

  const prevDay = () => moveDay(-1);

  watch(dayActive, () => {
    // Get points of this day
    router.reload({ data: { dayActive: dayActiveString.value } });
  });

  onMounted(() => {
    // Without an explicit day the server guesses "today" from the timezone
    // cookie, which may not exist yet on the very first visit.
    const hasExplicitDay = new URLSearchParams(window.location.search).has('dayActive');
    if (!hasExplicitDay && props.day !== todayLocalDateString()) {
      dayActive.value = parseLocalDate(todayLocalDateString());
    }
  });

  const getTotalPoints = (array: Meal[]) =>
    array ? array.reduce((acc, meal) => acc + meal.points, 0) : 0;

  const oilNoCountQuantity = computed(() => {
    if (!props.noCountDay) return 0;

    return Math.min(
      2,
      Object.values(props.meals).reduce((acc, meal) => {
        const mealsOil = meal.filter((m) => m.oil_no_count);
        return acc + mealsOil.reduce((acc, meal) => acc + meal.quantity, 0);
      }, 0)
    );
  });

  const specialNoCountQuantity = computed(() => {
    if (!props.noCountDay) return 0;

    return Math.min(
      3,
      Object.values(props.meals).reduce((acc, meal) => {
        const mealsSpecial = meal.filter((m) => m.special_no_count);
        return acc + mealsSpecial.reduce((acc, meal) => acc + meal.quantity, 0);
      }, 0)
    );
  });

  const totalPointsPerMeal = computed(() => {
    const result = {} as Record<string, number>;

    times.forEach((time) => {
      result[time] = getTotalPoints(props.meals[time]);
    });

    return result;
  });

  const hasMeals = computed(() => {
    if (!props.meals) return false;
    return Object.values(props.meals).some((mealArray) => mealArray.length > 0);
  });

  const search = ref('');

  watchDebounced(
    search,
    () => {
      router.reload({ only: ['resultSearch'], data: { q: search.value } });
    },
    { debounce: 500 }
  );

  const toast = useToast();

  const noCountProcessing = ref(false);
  const guidelineProcessing = ref(false);
  const pendingDeleteMealIds = ref<Set<number>>(new Set());
  const pendingFavoriteIds = ref<Set<number>>(new Set());

  const startNoCountDay = () => {
    if (hasMeals.value) {
      toast.error('No puedes iniciar el día de no contar si ya has registrado alimentos');
      return;
    }
    if (noCountProcessing.value) return;
    noCountProcessing.value = true;
    router.post(
      ziggyRoute('points.no-count'),
      { date: dayActiveString.value },
      {
        onFinish: () => {
          noCountProcessing.value = false;
        },
      }
    );
  };

  const cancelNoCountDay = () => {
    if (hasMeals.value) {
      toast.error('No puedes cancelar el día de no contar si ya has registrado alimentos');
      return;
    }
    if (noCountProcessing.value) return;
    noCountProcessing.value = true;
    router.post(
      ziggyRoute('points.cancel-no-count'),
      { date: dayActiveString.value },
      {
        onFinish: () => {
          noCountProcessing.value = false;
        },
      }
    );
  };
  const openResults = ref(false);

  watch(search, () => {
    openResults.value = true;
  });
  const resultsWrapper = ref();

  onClickOutside(resultsWrapper, () => {
    if (!openResults.value) return;
    openResults.value = false;
  });

  const page = usePage();

  const user = computed(() => page.props.auth.user);

  const updateGuideline = (property: GuidelineCounter) => {
    if (guidelineProcessing.value) return;
    guidelineProcessing.value = true;
    const updated = {
      ...props.guideline,
      [property]: props.guideline[property] + (property === 'sport' ? 30 : 1),
    };
    router.post(ziggyRoute('guidelines.store', { id: props.guideline.id }), updated, {
      onFinish: () => {
        guidelineProcessing.value = false;
      },
    });
  };

  const deleteMeal = (meal: Meal) => {
    if (pendingDeleteMealIds.value.has(meal.id)) return;
    pendingDeleteMealIds.value.add(meal.id);
    router.delete(ziggyRoute('points.destroy', { id: meal.id }), {
      onFinish: () => {
        pendingDeleteMealIds.value.delete(meal.id);
      },
    });
  };

  const handleToggleFavorite = (foodId: number) => {
    if (pendingFavoriteIds.value.has(foodId)) return;
    pendingFavoriteIds.value.add(foodId);
    router.post(
      ziggyRoute('favorites.toggle', { food: foodId }),
      {},
      {
        preserveState: true,
        preserveScroll: true,
        only: ['resultSearch'],
        onFinish: () => {
          pendingFavoriteIds.value.delete(foodId);
        },
      }
    );
  };
</script>

<template>
  <div>
    <Head title="Dashboard" />

    <NavBar>
      <Link
        :href="
          ziggyRoute('calculator', {
            dayActive: dayActiveString,
          })
        "
        class="btn btn-ghost flex items-end text-primary -mr-2"
      >
        <SvgIcon name="calculator" class="w-6 h-6" />
      </Link>
    </NavBar>

    <div
      class="bg-primary flex flex-col items-center w-full p-4 text-primary-content"
      :class="{
        'bg-primary': !noCountDay,
        'bg-secondary': noCountDay,
      }"
    >
      <div class="relative m-2 rounded-md shadow-sm w-full">
        <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">
          <SvgIcon name="search" class="w-5 h-5" />
        </div>
        <input
          id="text"
          v-model="search"
          type="text"
          name="text"
          class="block w-full rounded-md border-0 py-1.5 pl-10 text-gray-900 ring-1 ring-inset ring-primary placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-primary sm:text-sm sm:leading-6"
          placeholder="Buscar alimento"
        />
        <div
          v-show="openResults"
          ref="resultsWrapper"
          class="absolute w-full bg-primary-content text-neutral max-h-48 overflow-auto z-30"
        >
          <div
            v-for="result in resultSearch"
            :key="result.id"
            class="hover:bg-primary hover:text-primary-content flex items-center p-1"
            :class="{
              'bg-pink-100': noCountDay && result.special_no_count,
              'bg-green-100': noCountDay && result.oil_no_count,
            }"
          >
            <Link
              :href="
                ziggyRoute('points.show', {
                  food: result.id,
                  dayActive: dayActiveString,
                  noCountDay,
                  special: specialNoCountQuantity,
                  oil: oilNoCountQuantity,
                })
              "
              class="flex items-center flex-1 min-w-0"
            >
              <div
                class="w-2 h-2 rounded-full mr-2"
                :class="{
                  'bg-blue-500': result.color === 'blue',
                  'bg-green-500': result.color === 'green',
                  'bg-yellow-500': result.color === 'yellow',
                  'bg-red-500': result.color === 'red',
                  'bg-black': result.color === 'black',
                }"
              />
              <div :class="noCountDay && result.no_count ? 'font-bold' : ''">
                {{ result.name }}
              </div>
              <div class="ml-4 text-xs text-gray-400">
                {{ result.points }} puntos / {{ result.quantity }} {{ result.unit?.toLowerCase() }}
              </div>
            </Link>
            <button
              v-if="result.is_favorite !== undefined"
              :disabled="pendingFavoriteIds.has(result.id)"
              class="shrink-0 flex items-center justify-center w-5 h-5 hover:opacity-70 transition-opacity text-yellow-500 ml-2 disabled:opacity-50"
              type="button"
              @click.stop="handleToggleFavorite(result.id)"
            >
              <SvgIcon :name="result.is_favorite ? 'star-filled' : 'star'" class="w-5 h-5" />
            </button>
          </div>
        </div>
      </div>

      <div class="flex justify-between w-full py-4" :class="{ 'items-center': noCountDay }">
        <template v-if="!noCountDay">
          <div class="flex flex-col items-center w-1/3">
            <div class="text-4xl">
              {{ remainingPoints }}
            </div>
            <div class="text-xs">diarios</div>
            <div class="text-xs">restantes</div>
          </div>
        </template>

        <button
          class="border border-primary-content rounded-md flex flex-col items-center justify-center p-2 w-1/3 disabled:opacity-60"
          :class="noCountDay ? 'bg-secondary-focus' : 'bg-primary-focus'"
          :disabled="noCountProcessing"
          @click="noCountDay ? cancelNoCountDay() : startNoCountDay()"
        >
          <SvgIcon name="no-count-day" class="h-10 w-10 fill-current" />
          <span class="text-xs">{{
            noCountDay ? 'Cancelar día de no contar' : 'Iniciar día de no contar'
          }}</span>
        </button>
        <div class="flex flex-col items-center w-1/3">
          <div class="relative text-4xl">
            <div
              v-if="weekPointsConsumedThisDay"
              class="text-xs absolute -top-2 -right-4 rounded-full w-5 h-5 flex items-center justify-center"
              :class="!noCountDay ? 'bg-secondary-focus' : 'bg-primary-focus'"
            >
              {{ weekPointsConsumedThisDay }}
            </div>
            {{ weekRemainingPoints }}
          </div>
          <div class="text-xs">extras</div>
          <div class="text-xs">semanales</div>
        </div>
      </div>
      <div class="m-4 flex justify-evenly w-full text-xs" :class="noCountDay ? 'opacity-0' : ''">
        <div
          class="flex items-center px-1 rounded-full"
          :class="
            (user.sugars ?? 0) <= pointsByColor['green']
              ? 'bg-primary-content text-neutral'
              : 'bg-primary'
          "
        >
          <div class="w-2 h-2 bg-green-500 rounded-full mr-2" />
          <div>{{ roundedPoints(pointsByColor['green'] || 0) }} puntos</div>
        </div>
        <div
          class="flex items-center px-1 rounded-full"
          :class="
            (user.proteins ?? 0) <= pointsByColor['blue']
              ? 'bg-primary-content text-neutral'
              : 'bg-primary'
          "
        >
          <div class="w-2 h-2 bg-blue-500 rounded-full mr-2" />
          <div>{{ roundedPoints(pointsByColor['blue'] || 0) }} puntos</div>
        </div>
        <div
          class="flex items-center px-1 rounded-full"
          :class="
            (user.fats ?? 0) <= pointsByColor['red']
              ? 'bg-primary-content text-neutral'
              : 'bg-primary'
          "
        >
          <div class="w-2 h-2 bg-red-500 rounded-full mr-2" />
          <div>{{ roundedPoints(pointsByColor['red'] || 0) }} puntos</div>
        </div>
        <div class="flex items-center">
          <div class="w-2 h-2 bg-yellow-500 rounded-full mr-2" />
          <div>{{ roundedPoints(pointsByColor['yellow'] || 0) }} puntos</div>
        </div>
      </div>
      <div @click.stop>
        <span class="p-2" @click="prevDay">&lt;</span>
        <span class="p-2"
          >{{ dayActive.getDate() }}/{{ dayActive.getMonth() + 1 }}/{{
            dayActive.getFullYear()
          }}</span
        >
        <span class="p-2" @click="nextDay">&gt;</span>
      </div>
      <div class="m-4 flex justify-evenly w-full text-xl">
        <div
          class="flex rounded-lg"
          :class="[
            guideline.water >= 8
              ? 'bg-primary-content text-neutral'
              : noCountDay
                ? 'bg-secondary'
                : 'bg-primary',
            { 'pointer-events-none opacity-60': guidelineProcessing },
          ]"
          @click="updateGuideline('water')"
        >
          <span class="p-2 flex flex-col justify-center items-center text-base">
            <SvgIcon name="water" class="fill-current h-6 w-6" />
            <span>{{ guideline.water }}</span>
          </span>
        </div>
        <div
          class="flex rounded-lg"
          :class="[
            guideline.fruit >= 2
              ? 'bg-primary-content text-neutral'
              : noCountDay
                ? 'bg-secondary'
                : 'bg-primary',
            { 'pointer-events-none opacity-60': guidelineProcessing },
          ]"
          @click="updateGuideline('fruit')"
        >
          <span class="p-2 flex flex-col justify-center items-center text-base">
            <SvgIcon name="fruit" class="h-6 w-6" />
            <span>{{ guideline.fruit }}</span>
          </span>
        </div>
        <div
          class="flex rounded-lg"
          :class="[
            guideline.vegetable >= 3
              ? 'bg-primary-content text-neutral'
              : noCountDay
                ? 'bg-secondary'
                : 'bg-primary',
            { 'pointer-events-none opacity-60': guidelineProcessing },
          ]"
          @click="updateGuideline('vegetable')"
        >
          <span class="p-2 flex flex-col justify-center items-center text-base">
            <SvgIcon name="vegetable" class="h-6 w-6" />
            <span>{{ guideline.vegetable }}</span>
          </span>
        </div>
        <div
          class="flex rounded-lg"
          :class="[
            guideline.sport >= 30
              ? 'bg-primary-content text-neutral'
              : noCountDay
                ? 'bg-secondary'
                : 'bg-primary',
            { 'pointer-events-none opacity-60': guidelineProcessing },
          ]"
          @click="updateGuideline('sport')"
        >
          <span class="p-2 flex flex-col justify-center items-center text-base">
            <SvgIcon name="sport" class="h-6 w-6" />
            <span>{{ guideline.sport }}</span>
          </span>
        </div>
      </div>
      <Link v-if="noCountDay" :href="route('food.no-count')" class="border p-2 rounded-lg">
        Listado de alimentos
      </Link>
    </div>
    <div>
      <div v-for="time in times" :key="time" class="collapse collapse-arrow bg-base-200">
        <input type="checkbox" checked class="peer w-full" />
        <div
          class="collapse-title bg-primary-content text-primary peer-checked:bg-primary-content peer-checked:text-primary flex justify-between items-center"
        >
          {{ time }}
          <div class="flex">
            <Link
              :href="ziggyRoute('recipes.index', { time, dayActive: dayActiveString })"
              class="text-primary-content rounded-full h-3 w-3 flex items-center justify-center p-3 z-10 mr-2"
            >
              <div class="flex justify-between items-center text-primary">
                <SvgIcon name="recipe-book" class="w-6 h-6 fill-current" />
              </div>
            </Link>
            <Link
              :href="
                ziggyRoute('my-foods.index', {
                  time: time || getCurrentTimeOfDay(),
                  dayActive: dayActiveString,
                  noCountDay,
                })
              "
              class="text-primary-content bg-primary rounded-full h-3 w-3 flex items-center justify-center p-3 z-10"
            >
              +
            </Link>
          </div>
        </div>
        <div
          class="collapse-content bg-primary-content text-primary peer-checked:bg-primary-content peer-checked:text-primary"
        >
          <ul class="ml-4 text-neutral">
            <li v-for="meal in meals[time]" :key="meal.id" class="border-b py-2">
              <div class="flex items-center">
                <div
                  class="w-2 h-2 rounded-full mr-2"
                  :class="{
                    'bg-blue-500': meal.color === 'blue',
                    'bg-green-500': meal.color === 'green',
                    'bg-yellow-500': meal.color === 'yellow' && !meal.recipe_id,
                    'bg-red-500': meal.color === 'red',
                    'bg-black': meal.color === 'black',
                    'bg-gradient-to-r from-blue-500 via-70% via-green-500 to-red-500':
                      meal.color === 'yellow' && meal.recipe_id,
                  }"
                />
                <div class="flex justify-between w-full items-center">
                  <div>
                    <div class="text-sm">
                      {{ meal.name }}
                    </div>
                    <div class="flex text-xs">
                      <div v-if="meal.quantity" class="text-xs mr-4">
                        {{ meal.quantity }}
                        <span v-if="meal.recipe_id">{{
                          meal.quantity === 1 ? 'ración' : 'raciones'
                        }}</span>
                      </div>
                      <div v-if="meal.recipe" class="flex items-center">
                        <span class="w-2 h-2 rounded-full bg-green-500 mr-2" />
                        {{ roundedPoints((meal.recipe.sugars * meal.points) / meal.recipe.points) }}
                        <span class="w-2 h-2 rounded-full bg-blue-500 mr-2 ml-2" />
                        {{
                          roundedPoints((meal.recipe.proteins * meal.points) / meal.recipe.points)
                        }}
                        <span class="w-2 h-2 rounded-full bg-red-500 mr-2 ml-2" />
                        {{ roundedPoints((meal.recipe.fats * meal.points) / meal.recipe.points) }}
                        <span class="w-2 h-2 rounded-full bg-yellow-500 mr-2 ml-2" />
                        {{
                          roundedPoints(
                            (meal.recipe.empty_points * meal.points) / meal.recipe.points
                          )
                        }}
                      </div>
                    </div>
                  </div>
                  <div class="flex">
                    <div class="text-sm mr-2">{{ meal.points }} puntos</div>
                    <button
                      class="btn btn-xs btn-error btn-outline"
                      :disabled="pendingDeleteMealIds.has(meal.id)"
                      @click="deleteMeal(meal)"
                    >
                      Borrar
                    </button>
                  </div>
                </div>
              </div>
            </li>
          </ul>
          <div class="text-neutral text-right py-2">
            Total: <span class="font-bold">{{ totalPointsPerMeal[time] }} puntos</span>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
