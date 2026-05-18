<script setup>
import axios from 'axios';
import { computed, onMounted, ref } from 'vue';
import { Head } from '@inertiajs/vue3';

const methodOptions = [
    { value: 'bisection', label: 'Biseccion' },
    { value: 'false_position', label: 'Regla Falsa' },
    { value: 'newton', label: 'Newton' },
    { value: 'secant', label: 'Secante' },
    { value: 'multiple_roots', label: 'Raices Multiples' },
    { value: 'muller', label: 'Muller' },
    { value: 'linear_interpolation', label: 'Interpolacion Lineal' },
    { value: 'lagrange_interpolation', label: 'Interpolacion Lagrange' },
    { value: 'equation_solver', label: 'Ecuaciones 3x3' },
];

const form = ref({
    method: 'bisection',
    function: '',
    a: '',
    b: '',
    xi: '',
    xi_1: '',
    x0: '',
    x1: '',
    x2: '',
    x: '',
    y0: '',
    y1: '',
    y2: '',
    a11: '',
    a12: '',
    a13: '',
    b1: '',
    a21: '',
    a22: '',
    a23: '',
    b2: '',
    a31: '',
    a32: '',
    a33: '',
    b3: '',
    z0: '',
    f_prime: '',
    f_double_prime: '',
    x0_1: '',
    x0_2: '',
    x0_3: '',
    x0_4: '',
    tolerance: 0.001,
    max_iterations: 100,
});

const loading = ref(false);
const errorMessage = ref('');
const result = ref(null);
const history = ref([]);
const historyStorageKey = 'metnum-history-v1';

const hasResult = computed(() => result.value !== null);
const resultSteps = computed(() => result.value?.steps ?? result.value?.iterations ?? []);
const usesInterval = computed(() => ['bisection', 'false_position'].includes(form.value.method));
const usesNewton = computed(() => form.value.method === 'newton');
const usesSecant = computed(() => form.value.method === 'secant');
const usesMultipleRoots = computed(() => form.value.method === 'multiple_roots');
const usesMuller = computed(() => form.value.method === 'muller');
const usesLinearInterpolation = computed(() => form.value.method === 'linear_interpolation');
const usesLagrangeInterpolation = computed(() => form.value.method === 'lagrange_interpolation');
const usesInterpolation = computed(() => usesLinearInterpolation.value || usesLagrangeInterpolation.value);
const usesEquationSolver = computed(() => form.value.method === 'equation_solver');
const isMultipleRootsResult = computed(() => result.value?.method === 'multiple_roots');
const isInterpolationResult = computed(() => ['linear_interpolation', 'lagrange_interpolation'].includes(result.value?.method));
const isEquationSolverResult = computed(() => result.value?.method === 'equation_solver');
const multipleResults = computed(() => result.value?.results ?? []);
const tableColumns = computed(() => {
    const map = {
        bisection: [
            { key: 'iteration', label: 'i' },
            { key: 'a', label: 'a' },
            { key: 'b', label: 'b' },
            { key: 'xr', label: 'xr' },
            { key: 'f_a', label: 'f(a)' },
            { key: 'f_b', label: 'f(b)' },
            { key: 'f_xr', label: 'f(xr)' },
            { key: 't', label: 'T' },
        ],
        false_position: [
            { key: 'iteration', label: 'i' },
            { key: 'a', label: 'a' },
            { key: 'b', label: 'b' },
            { key: 'xr', label: 'xr' },
            { key: 'f_a', label: 'f(a)' },
            { key: 'f_b', label: 'f(b)' },
            { key: 'f_xr', label: 'f(xr)' },
            { key: 't', label: 'T' },
        ],
        newton: [
            { key: 'iteration', label: 'i' },
            { key: 'xi', label: 'xi' },
            { key: 'f_xi', label: 'f(xi)' },
            { key: 'f_prime_xi', label: "f'(xi)" },
            { key: 'xr', label: 'xr' },
            { key: 't', label: 'T' },
        ],
        secant: [
            { key: 'iteration', label: 'i' },
            { key: 'xi_1', label: 'xi_1' },
            { key: 'xi', label: 'xi' },
            { key: 'f_xi_1', label: 'f(xi_1)' },
            { key: 'f_xi', label: 'f(xi)' },
            { key: 'xr', label: 'xr' },
            { key: 't', label: 'T' },
        ],
        muller: [
            { key: 'iteration', label: 'i' },
            { key: 'x0', label: 'x0' },
            { key: 'x1', label: 'x1' },
            { key: 'x2', label: 'x2' },
            { key: 'f_x0', label: 'f(x0)' },
            { key: 'f_x1', label: 'f(x1)' },
            { key: 'f_x2', label: 'f(x2)' },
            { key: 'h0', label: 'h0' },
            { key: 'h1', label: 'h1' },
            { key: 'd0', label: 'd0' },
            { key: 'd1', label: 'd1' },
            { key: 'a', label: 'a' },
            { key: 'b', label: 'b' },
            { key: 'c', label: 'c' },
            { key: 'x3', label: 'x3' },
            { key: 'err', label: 'Err' },
        ],
        linear_interpolation: [
            { key: 'x', label: 'x' },
            { key: 'x1', label: 'x1' },
            { key: 'y1', label: 'y1' },
            { key: 'x2', label: 'x2' },
            { key: 'y2', label: 'y2' },
            { key: 'y', label: 'y' },
        ],
        lagrange_interpolation: [
            { key: 'i', label: 'i' },
            { key: 'x0', label: 'x0' },
            { key: 'y0', label: 'y0' },
            { key: 'x1', label: 'x1' },
            { key: 'y1', label: 'y1' },
            { key: 'l0', label: 'L0' },
            { key: 'l1', label: 'L1' },
            { key: 'f_x', label: 'f(x)' },
        ],
        equation_solver: [
            { key: 'iteration', label: 'i' },
            { key: 'x', label: 'x' },
            { key: 'y', label: 'y' },
            { key: 'z', label: 'z' },
            { key: 'ex', label: 'Ex' },
            { key: 'ey', label: 'Ey' },
            { key: 'ez', label: 'Ez' },
        ],
    };

    return map[result.value?.method] ?? map.bisection;
});
const multipleRootsChartPoints = computed(() => (isMultipleRootsResult.value ? (result.value?.chart_points ?? []) : []));
const chartWidth = 640;
const chartHeight = 260;
const chartPadding = 26;
const chartBounds = computed(() => {
    const points = multipleRootsChartPoints.value;

    if (!points.length) {
        return { minX: -1, maxX: 1, minY: -1, maxY: 1 };
    }

    let minX = points[0].x;
    let maxX = points[0].x;
    let minY = points[0].y;
    let maxY = points[0].y;

    for (const point of points) {
        if (point.x < minX) minX = point.x;
        if (point.x > maxX) maxX = point.x;
        if (point.y < minY) minY = point.y;
        if (point.y > maxY) maxY = point.y;
    }

    if (minX === maxX) {
        minX -= 1;
        maxX += 1;
    }

    if (minY === maxY) {
        minY -= 1;
        maxY += 1;
    }

    return { minX, maxX, minY, maxY };
});
const mapChartX = (x) => {
    const { minX, maxX } = chartBounds.value;
    return chartPadding + ((x - minX) / (maxX - minX)) * (chartWidth - (chartPadding * 2));
};
const mapChartY = (y) => {
    const { minY, maxY } = chartBounds.value;
    return chartHeight - chartPadding - ((y - minY) / (maxY - minY)) * (chartHeight - (chartPadding * 2));
};
const chartPolyline = computed(() => multipleRootsChartPoints.value.map((point) => `${mapChartX(point.x)},${mapChartY(point.y)}`).join(' '));
const zeroAxisY = computed(() => {
    const { minY, maxY } = chartBounds.value;

    if (0 < minY || 0 > maxY) {
        return null;
    }

    return mapChartY(0);
});

onMounted(() => {
    try {
        const rawHistory = localStorage.getItem(historyStorageKey);

        if (rawHistory) {
            history.value = JSON.parse(rawHistory);
        }
    } catch {
        history.value = [];
    }
});

const persistHistory = () => {
    localStorage.setItem(historyStorageKey, JSON.stringify(history.value));
};

const addToHistory = (payload) => {
    history.value.unshift(payload);
    history.value = history.value.slice(0, 12);
    persistHistory();
};

const loadHistoryItem = (item) => {
    form.value = {
        method: item.method,
        function: item.function,
        a: item.a,
        b: item.b,
        xi: item.xi,
        xi_1: item.xi_1,
        x0: item.x0,
        x1: item.x1,
        x2: item.x2,
        x: item.x,
        y0: item.y0,
        y1: item.y1,
        y2: item.y2,
        a11: item.a11,
        a12: item.a12,
        a13: item.a13,
        b1: item.b1,
        a21: item.a21,
        a22: item.a22,
        a23: item.a23,
        b2: item.b2,
        a31: item.a31,
        a32: item.a32,
        a33: item.a33,
        b3: item.b3,
        z0: item.z0,
        f_prime: item.f_prime,
        f_double_prime: item.f_double_prime,
        x0_1: item.x0_1,
        x0_2: item.x0_2,
        x0_3: item.x0_3,
        x0_4: item.x0_4,
        tolerance: item.tolerance,
        max_iterations: item.max_iterations,
    };
};

const clearHistory = () => {
    history.value = [];
    localStorage.removeItem(historyStorageKey);
};

const calculate = async () => {
    loading.value = true;
    errorMessage.value = '';

    try {
        const response = await axios.post('/metnum/calculate', form.value);
        result.value = response.data;

        addToHistory({
            method: form.value.method,
            function: form.value.function,
            a: form.value.a,
            b: form.value.b,
            xi: form.value.xi,
            xi_1: form.value.xi_1,
            x0: form.value.x0,
            x1: form.value.x1,
            x2: form.value.x2,
            x: form.value.x,
            y0: form.value.y0,
            y1: form.value.y1,
            y2: form.value.y2,
            a11: form.value.a11,
            a12: form.value.a12,
            a13: form.value.a13,
            b1: form.value.b1,
            a21: form.value.a21,
            a22: form.value.a22,
            a23: form.value.a23,
            b2: form.value.b2,
            a31: form.value.a31,
            a32: form.value.a32,
            a33: form.value.a33,
            b3: form.value.b3,
            z0: form.value.z0,
            f_prime: form.value.f_prime,
            f_double_prime: form.value.f_double_prime,
            x0_1: form.value.x0_1,
            x0_2: form.value.x0_2,
            x0_3: form.value.x0_3,
            x0_4: form.value.x0_4,
            tolerance: form.value.tolerance,
            max_iterations: form.value.max_iterations,
            success: response.data.success,
            root: response.data.root
                ?? response.data.results?.[0]?.root
                ?? response.data.y
                ?? (
                    response.data.solution
                        ? `(${response.data.solution.x}, ${response.data.solution.y}, ${response.data.solution.z})`
                        : null
                ),
            solution: response.data.solution ?? null,
            message: response.data.message,
            at: new Date().toISOString(),
        });
    } catch (error) {
        result.value = null;
        errorMessage.value = error?.response?.data?.message ?? 'No se pudo calcular la raiz.';
    } finally {
        loading.value = false;
    }
};

const historySummary = (item) => {
    if (['bisection', 'false_position'].includes(item.method)) {
        return `a=${item.a}, b=${item.b}`;
    }

    if (item.method === 'newton') {
        return `xi=${item.xi}, f'(x)=${item.f_prime}`;
    }

    if (item.method === 'secant') {
        return `xi_1=${item.xi_1}, xi=${item.xi}`;
    }

    if (item.method === 'muller') {
        return `x0=${item.x0}, x1=${item.x1}, x2=${item.x2}`;
    }

    if (item.method === 'multiple_roots') {
        return `x0=[${[item.x0_1, item.x0_2, item.x0_3, item.x0_4].filter((value) => value !== '' && value !== null && value !== undefined).join(', ')}]`;
    }

    if (item.method === 'linear_interpolation') {
        return `x=${item.x}, x1=${item.x1}, y1=${item.y1}, x2=${item.x2}, y2=${item.y2}`;
    }

    if (item.method === 'lagrange_interpolation') {
        return `x=${item.x}, x0=${item.x0}, y0=${item.y0}, x1=${item.x1}, y1=${item.y1}`;
    }

    if (item.method === 'equation_solver') {
        return `x0=${item.x0 ?? 0}, y0=${item.y0 ?? 0}, z0=${item.z0 ?? 0}`;
    }

    return '';
};
</script>

<template>
    <Head title="MetNum" />

    <div class="min-h-screen bg-slate-950 text-slate-100">
        <div
            class="absolute inset-0 bg-[radial-gradient(circle_at_top,_rgba(56,189,248,0.18),_transparent_50%)]"
        />

        <div class="relative mx-auto w-full max-w-6xl px-4 py-10 sm:px-6 lg:px-8">
            <div class="mb-8">
                <h1 class="text-3xl font-semibold tracking-tight sm:text-4xl">
                    MetNum
                </h1>
                <p class="mt-2 max-w-2xl text-sm text-slate-300 sm:text-base">
                    Calculo numerico de raices, interpolaciones y ecuaciones con Biseccion, Regla Falsa, Newton, Secante, Muller, Raices Multiples, Interpolacion Lineal, Lagrange y Gauss-Seidel 3x3.
                </p>
            </div>

            <div class="grid gap-6 lg:grid-cols-3">
                <section class="rounded-xl border border-slate-800 bg-slate-900/80 p-5 shadow-xl lg:col-span-2">
                    <h2 class="text-lg font-medium text-slate-100">Calculo</h2>

                    <form class="mt-4 grid gap-4 sm:grid-cols-2" @submit.prevent="calculate">
                        <label class="sm:col-span-2">
                            <span class="mb-1 block text-sm text-slate-300">Metodo</span>
                            <select
                                v-model="form.method"
                                class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 focus:border-cyan-400 focus:outline-none"
                            >
                                <option v-for="option in methodOptions" :key="option.value" :value="option.value">
                                    {{ option.label }}
                                </option>
                            </select>
                        </label>

                        <label v-if="!usesInterpolation && !usesEquationSolver" class="sm:col-span-2">
                            <span class="mb-1 block text-sm text-slate-300">Funcion f(x)</span>
                            <input
                                v-model="form.function"
                                type="text"
                                placeholder="x^3 - x - 2"
                                class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 placeholder-slate-500 focus:border-cyan-400 focus:outline-none"
                                required
                            />
                        </label>

                        <label v-if="usesInterpolation" class="sm:col-span-2">
                            <span class="mb-1 block text-sm text-slate-300">x</span>
                            <input
                                v-model.number="form.x"
                                type="number"
                                step="any"
                                class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 focus:border-cyan-400 focus:outline-none"
                                :required="usesInterpolation"
                            />
                        </label>

                        <template v-if="usesEquationSolver">
                            <label>
                                <span class="mb-1 block text-sm text-slate-300">a11</span>
                                <input v-model.number="form.a11" type="number" step="any" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 focus:border-cyan-400 focus:outline-none" :required="usesEquationSolver" />
                            </label>
                            <label>
                                <span class="mb-1 block text-sm text-slate-300">a12</span>
                                <input v-model.number="form.a12" type="number" step="any" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 focus:border-cyan-400 focus:outline-none" :required="usesEquationSolver" />
                            </label>
                            <label>
                                <span class="mb-1 block text-sm text-slate-300">a13</span>
                                <input v-model.number="form.a13" type="number" step="any" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 focus:border-cyan-400 focus:outline-none" :required="usesEquationSolver" />
                            </label>
                            <label>
                                <span class="mb-1 block text-sm text-slate-300">b1</span>
                                <input v-model.number="form.b1" type="number" step="any" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 focus:border-cyan-400 focus:outline-none" :required="usesEquationSolver" />
                            </label>

                            <label>
                                <span class="mb-1 block text-sm text-slate-300">a21</span>
                                <input v-model.number="form.a21" type="number" step="any" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 focus:border-cyan-400 focus:outline-none" :required="usesEquationSolver" />
                            </label>
                            <label>
                                <span class="mb-1 block text-sm text-slate-300">a22</span>
                                <input v-model.number="form.a22" type="number" step="any" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 focus:border-cyan-400 focus:outline-none" :required="usesEquationSolver" />
                            </label>
                            <label>
                                <span class="mb-1 block text-sm text-slate-300">a23</span>
                                <input v-model.number="form.a23" type="number" step="any" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 focus:border-cyan-400 focus:outline-none" :required="usesEquationSolver" />
                            </label>
                            <label>
                                <span class="mb-1 block text-sm text-slate-300">b2</span>
                                <input v-model.number="form.b2" type="number" step="any" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 focus:border-cyan-400 focus:outline-none" :required="usesEquationSolver" />
                            </label>

                            <label>
                                <span class="mb-1 block text-sm text-slate-300">a31</span>
                                <input v-model.number="form.a31" type="number" step="any" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 focus:border-cyan-400 focus:outline-none" :required="usesEquationSolver" />
                            </label>
                            <label>
                                <span class="mb-1 block text-sm text-slate-300">a32</span>
                                <input v-model.number="form.a32" type="number" step="any" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 focus:border-cyan-400 focus:outline-none" :required="usesEquationSolver" />
                            </label>
                            <label>
                                <span class="mb-1 block text-sm text-slate-300">a33</span>
                                <input v-model.number="form.a33" type="number" step="any" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 focus:border-cyan-400 focus:outline-none" :required="usesEquationSolver" />
                            </label>
                            <label>
                                <span class="mb-1 block text-sm text-slate-300">b3</span>
                                <input v-model.number="form.b3" type="number" step="any" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 focus:border-cyan-400 focus:outline-none" :required="usesEquationSolver" />
                            </label>

                            <label>
                                <span class="mb-1 block text-sm text-slate-300">x0 (opcional)</span>
                                <input v-model.number="form.x0" type="number" step="any" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 focus:border-cyan-400 focus:outline-none" />
                            </label>
                            <label>
                                <span class="mb-1 block text-sm text-slate-300">y0 (opcional)</span>
                                <input v-model.number="form.y0" type="number" step="any" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 focus:border-cyan-400 focus:outline-none" />
                            </label>
                            <label>
                                <span class="mb-1 block text-sm text-slate-300">z0 (opcional)</span>
                                <input v-model.number="form.z0" type="number" step="any" class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 focus:border-cyan-400 focus:outline-none" />
                            </label>
                        </template>

                        <label v-if="usesInterval">
                            <span class="mb-1 block text-sm text-slate-300">a</span>
                            <input
                                v-model.number="form.a"
                                type="number"
                                step="any"
                                class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 focus:border-cyan-400 focus:outline-none"
                                :required="usesInterval"
                            />
                        </label>

                        <label v-if="usesInterval">
                            <span class="mb-1 block text-sm text-slate-300">b</span>
                            <input
                                v-model.number="form.b"
                                type="number"
                                step="any"
                                class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 focus:border-cyan-400 focus:outline-none"
                                :required="usesInterval"
                            />
                        </label>

                        <label v-if="usesNewton || usesSecant">
                            <span class="mb-1 block text-sm text-slate-300">xi</span>
                            <input
                                v-model.number="form.xi"
                                type="number"
                                step="any"
                                class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 focus:border-cyan-400 focus:outline-none"
                                :required="usesNewton || usesSecant"
                            />
                        </label>

                        <label v-if="usesSecant">
                            <span class="mb-1 block text-sm text-slate-300">xi_1</span>
                            <input
                                v-model.number="form.xi_1"
                                type="number"
                                step="any"
                                class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 focus:border-cyan-400 focus:outline-none"
                                :required="usesSecant"
                            />
                        </label>

                        <label v-if="usesMuller">
                            <span class="mb-1 block text-sm text-slate-300">x0</span>
                            <input
                                v-model.number="form.x0"
                                type="number"
                                step="any"
                                class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 focus:border-cyan-400 focus:outline-none"
                                :required="usesMuller"
                            />
                        </label>

                        <label v-if="usesMuller">
                            <span class="mb-1 block text-sm text-slate-300">x1</span>
                            <input
                                v-model.number="form.x1"
                                type="number"
                                step="any"
                                class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 focus:border-cyan-400 focus:outline-none"
                                :required="usesMuller"
                            />
                        </label>

                        <label v-if="usesMuller">
                            <span class="mb-1 block text-sm text-slate-300">x2</span>
                            <input
                                v-model.number="form.x2"
                                type="number"
                                step="any"
                                class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 focus:border-cyan-400 focus:outline-none"
                                :required="usesMuller"
                            />
                        </label>

                        <label v-if="usesLinearInterpolation || usesLagrangeInterpolation">
                            <span class="mb-1 block text-sm text-slate-300">x1</span>
                            <input
                                v-model.number="form.x1"
                                type="number"
                                step="any"
                                class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 focus:border-cyan-400 focus:outline-none"
                                :required="usesLinearInterpolation || usesLagrangeInterpolation"
                            />
                        </label>

                        <label v-if="usesLinearInterpolation">
                            <span class="mb-1 block text-sm text-slate-300">y1</span>
                            <input
                                v-model.number="form.y1"
                                type="number"
                                step="any"
                                class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 focus:border-cyan-400 focus:outline-none"
                                :required="usesLinearInterpolation"
                            />
                        </label>

                        <label v-if="usesLinearInterpolation">
                            <span class="mb-1 block text-sm text-slate-300">x2</span>
                            <input
                                v-model.number="form.x2"
                                type="number"
                                step="any"
                                class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 focus:border-cyan-400 focus:outline-none"
                                :required="usesLinearInterpolation"
                            />
                        </label>

                        <label v-if="usesLinearInterpolation">
                            <span class="mb-1 block text-sm text-slate-300">y2</span>
                            <input
                                v-model.number="form.y2"
                                type="number"
                                step="any"
                                class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 focus:border-cyan-400 focus:outline-none"
                                :required="usesLinearInterpolation"
                            />
                        </label>

                        <label v-if="usesLagrangeInterpolation">
                            <span class="mb-1 block text-sm text-slate-300">x0</span>
                            <input
                                v-model.number="form.x0"
                                type="number"
                                step="any"
                                class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 focus:border-cyan-400 focus:outline-none"
                                :required="usesLagrangeInterpolation"
                            />
                        </label>

                        <label v-if="usesLagrangeInterpolation">
                            <span class="mb-1 block text-sm text-slate-300">y0</span>
                            <input
                                v-model.number="form.y0"
                                type="number"
                                step="any"
                                class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 focus:border-cyan-400 focus:outline-none"
                                :required="usesLagrangeInterpolation"
                            />
                        </label>

                        <label v-if="usesLagrangeInterpolation">
                            <span class="mb-1 block text-sm text-slate-300">y1</span>
                            <input
                                v-model.number="form.y1"
                                type="number"
                                step="any"
                                class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 focus:border-cyan-400 focus:outline-none"
                                :required="usesLagrangeInterpolation"
                            />
                        </label>

                        <label v-if="usesNewton || usesMultipleRoots" class="sm:col-span-2">
                            <span class="mb-1 block text-sm text-slate-300">Funcion derivada f'(x)</span>
                            <input
                                v-model="form.f_prime"
                                type="text"
                                placeholder="3*x^2 - 2"
                                class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 placeholder-slate-500 focus:border-cyan-400 focus:outline-none"
                                :required="usesNewton || usesMultipleRoots"
                            />
                        </label>

                        <label v-if="usesMultipleRoots" class="sm:col-span-2">
                            <span class="mb-1 block text-sm text-slate-300">Funcion segunda derivada f''(x)</span>
                            <input
                                v-model="form.f_double_prime"
                                type="text"
                                placeholder="6*x"
                                class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 placeholder-slate-500 focus:border-cyan-400 focus:outline-none"
                                :required="usesMultipleRoots"
                            />
                        </label>

                        <label v-if="usesMultipleRoots">
                            <span class="mb-1 block text-sm text-slate-300">x0_1</span>
                            <input
                                v-model.number="form.x0_1"
                                type="number"
                                step="any"
                                class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 focus:border-cyan-400 focus:outline-none"
                            />
                        </label>

                        <label v-if="usesMultipleRoots">
                            <span class="mb-1 block text-sm text-slate-300">x0_2</span>
                            <input
                                v-model.number="form.x0_2"
                                type="number"
                                step="any"
                                class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 focus:border-cyan-400 focus:outline-none"
                            />
                        </label>

                        <label v-if="usesMultipleRoots">
                            <span class="mb-1 block text-sm text-slate-300">x0_3</span>
                            <input
                                v-model.number="form.x0_3"
                                type="number"
                                step="any"
                                class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 focus:border-cyan-400 focus:outline-none"
                            />
                        </label>

                        <label v-if="usesMultipleRoots">
                            <span class="mb-1 block text-sm text-slate-300">x0_4</span>
                            <input
                                v-model.number="form.x0_4"
                                type="number"
                                step="any"
                                class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 focus:border-cyan-400 focus:outline-none"
                            />
                        </label>

                        <label>
                            <span class="mb-1 block text-sm text-slate-300">Tolerancia</span>
                            <input
                                v-model.number="form.tolerance"
                                type="number"
                                step="0.000001"
                                min="0.000001"
                                class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 focus:border-cyan-400 focus:outline-none"
                            />
                        </label>

                        <label>
                            <span class="mb-1 block text-sm text-slate-300">Max iteraciones</span>
                            <input
                                v-model.number="form.max_iterations"
                                type="number"
                                min="1"
                                max="1000"
                                class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 focus:border-cyan-400 focus:outline-none"
                            />
                        </label>

                        <div class="sm:col-span-2">
                            <button
                                type="submit"
                                :disabled="loading"
                                class="inline-flex w-full items-center justify-center rounded-lg bg-cyan-500 px-4 py-2.5 text-sm font-medium text-slate-950 transition hover:bg-cyan-400 disabled:cursor-not-allowed disabled:opacity-60 sm:w-auto"
                            >
                                {{ loading ? 'Calculando...' : 'Calcular' }}
                            </button>
                        </div>
                    </form>

                    <p v-if="errorMessage" class="mt-4 rounded-lg border border-red-500/30 bg-red-500/10 px-3 py-2 text-sm text-red-200">
                        {{ errorMessage }}
                    </p>

                    <div v-if="hasResult" class="mt-5 rounded-lg border border-slate-800 bg-slate-950/70 p-4">
                        <h3 class="text-sm font-medium text-slate-200">Resultado</h3>
                        <div v-if="!isMultipleRootsResult && !isInterpolationResult && !isEquationSolverResult" class="mt-2 grid gap-2 text-sm text-slate-300 sm:grid-cols-2">
                            <p><span class="text-slate-400">Metodo:</span> {{ result.method }}</p>
                            <p><span class="text-slate-400">Exito:</span> {{ result.success ? 'Si' : 'No' }}</p>
                            <p><span class="text-slate-400">Raiz:</span> {{ result.root ?? 'N/A' }}</p>
                            <p><span class="text-slate-400">Iteraciones:</span> {{ result.iterations }}</p>
                            <p><span class="text-slate-400">Tolerancia:</span> {{ result.tolerance }}</p>
                            <p class="sm:col-span-2"><span class="text-slate-400">Mensaje:</span> {{ result.message }}</p>
                        </div>

                        <div v-else-if="isInterpolationResult" class="mt-2 grid gap-2 text-sm text-slate-300 sm:grid-cols-2">
                            <p><span class="text-slate-400">Metodo:</span> {{ result.method }}</p>
                            <p><span class="text-slate-400">Exito:</span> {{ result.success ? 'Si' : 'No' }}</p>
                            <p><span class="text-slate-400">x:</span> {{ result.x }}</p>
                            <p><span class="text-slate-400">y:</span> {{ result.y ?? 'N/A' }}</p>
                            <p><span class="text-slate-400">Filas:</span> {{ resultSteps.length }}</p>
                            <p class="sm:col-span-2"><span class="text-slate-400">Mensaje:</span> {{ result.message }}</p>
                        </div>

                        <div v-else-if="isEquationSolverResult" class="mt-2 grid gap-2 text-sm text-slate-300 sm:grid-cols-2">
                            <p><span class="text-slate-400">Metodo:</span> {{ result.method }}</p>
                            <p><span class="text-slate-400">Exito:</span> {{ result.success ? 'Si' : 'No' }}</p>
                            <p><span class="text-slate-400">x:</span> {{ result.solution?.x ?? 'N/A' }}</p>
                            <p><span class="text-slate-400">y:</span> {{ result.solution?.y ?? 'N/A' }}</p>
                            <p><span class="text-slate-400">z:</span> {{ result.solution?.z ?? 'N/A' }}</p>
                            <p><span class="text-slate-400">Tolerancia:</span> {{ result.tolerance }}</p>
                            <p><span class="text-slate-400">Iteraciones:</span> {{ resultSteps.length }}</p>
                            <p class="sm:col-span-2"><span class="text-slate-400">Mensaje:</span> {{ result.message }}</p>
                        </div>

                        <div v-else class="mt-2 grid gap-2 text-sm text-slate-300 sm:grid-cols-2">
                            <p><span class="text-slate-400">Metodo:</span> {{ result.method }}</p>
                            <p><span class="text-slate-400">Exito global:</span> {{ result.success ? 'Si' : 'No' }}</p>
                            <p><span class="text-slate-400">Tolerancia:</span> {{ result.tolerance }}</p>
                            <p><span class="text-slate-400">Tablas generadas:</span> {{ multipleResults.length }}</p>
                            <p v-if="result.message" class="sm:col-span-2"><span class="text-slate-400">Mensaje:</span> {{ result.message }}</p>
                        </div>
                    </div>

                    <div v-if="!isMultipleRootsResult && resultSteps.length" class="mt-6 overflow-x-auto rounded-lg border border-slate-800">
                        <table class="min-w-full text-left text-xs sm:text-sm">
                            <thead class="bg-slate-900 text-slate-300">
                                <tr>
                                    <th v-for="column in tableColumns" :key="`head-${column.key}`" class="px-3 py-2">
                                        {{ column.label }}
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="row in resultSteps"
                                    :key="row.iteration"
                                    class="border-t border-slate-800 text-slate-200"
                                >
                                    <td v-for="column in tableColumns" :key="`row-${row.iteration}-${column.key}`" class="px-3 py-2">
                                        {{ row[column.key] ?? '-' }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div v-if="isMultipleRootsResult && multipleResults.length" class="mt-6 space-y-5">
                        <article v-for="(run, index) in multipleResults" :key="`mr-${index}`" class="rounded-lg border border-slate-800 bg-slate-950/50 p-4">
                            <div class="mb-3 flex flex-wrap items-center justify-between gap-2 text-sm text-slate-300">
                                <p>Inicial: {{ run.initial_value }}</p>
                                <p>Exito: {{ run.success ? 'Si' : 'No' }}</p>
                                <p>Raiz: {{ run.root ?? 'N/A' }}</p>
                            </div>
                            <p class="mb-3 text-xs text-slate-400">{{ run.message }}</p>

                            <div class="overflow-x-auto rounded-lg border border-slate-800">
                                <table class="min-w-full text-left text-xs sm:text-sm">
                                    <thead class="bg-slate-900 text-slate-300">
                                        <tr>
                                            <th class="px-3 py-2">i</th>
                                            <th class="px-3 py-2">xi</th>
                                            <th class="px-3 py-2">f(xi)</th>
                                            <th class="px-3 py-2">f'(xi)</th>
                                            <th class="px-3 py-2">f''(xi)</th>
                                            <th class="px-3 py-2">xr</th>
                                            <th class="px-3 py-2">T</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="row in run.iterations" :key="`mr-row-${index}-${row.iteration}`" class="border-t border-slate-800 text-slate-200">
                                            <td class="px-3 py-2">{{ row.iteration }}</td>
                                            <td class="px-3 py-2">{{ row.xi }}</td>
                                            <td class="px-3 py-2">{{ row.f_xi }}</td>
                                            <td class="px-3 py-2">{{ row.f_prime_xi }}</td>
                                            <td class="px-3 py-2">{{ row.f_double_prime_xi }}</td>
                                            <td class="px-3 py-2">{{ row.xr }}</td>
                                            <td class="px-3 py-2">{{ row.t }}</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </article>
                    </div>

                    <div v-if="isMultipleRootsResult && multipleRootsChartPoints.length" class="mt-6 rounded-lg border border-slate-800 bg-slate-950/60 p-3">
                        <h4 class="mb-2 text-sm font-medium text-slate-200">Grafica f(x)</h4>
                        <svg viewBox="0 0 640 260" class="h-64 w-full">
                            <rect x="0" y="0" width="640" height="260" fill="transparent" />
                            <line
                                :x1="chartPadding"
                                :y1="chartHeight - chartPadding"
                                :x2="chartWidth - chartPadding"
                                :y2="chartHeight - chartPadding"
                                stroke="#334155"
                                stroke-width="1"
                            />
                            <line
                                :x1="chartPadding"
                                :y1="chartPadding"
                                :x2="chartPadding"
                                :y2="chartHeight - chartPadding"
                                stroke="#334155"
                                stroke-width="1"
                            />
                            <line
                                v-if="zeroAxisY !== null"
                                :x1="chartPadding"
                                :y1="zeroAxisY"
                                :x2="chartWidth - chartPadding"
                                :y2="zeroAxisY"
                                stroke="#64748b"
                                stroke-dasharray="4 3"
                                stroke-width="1"
                            />
                            <polyline :points="chartPolyline" fill="none" stroke="#22d3ee" stroke-width="2" />
                        </svg>
                    </div>
                </section>

                <aside class="rounded-xl border border-slate-800 bg-slate-900/80 p-5 shadow-xl">
                    <div class="flex items-center justify-between">
                        <h2 class="text-lg font-medium text-slate-100">Historial</h2>
                        <button
                            type="button"
                            class="text-xs text-slate-300 underline decoration-slate-500 underline-offset-4 hover:text-white"
                            @click="clearHistory"
                        >
                            Limpiar
                        </button>
                    </div>

                    <div class="mt-4 space-y-3">
                        <div
                            v-for="(item, index) in history"
                            :key="`${item.at}-${index}`"
                            class="rounded-lg border border-slate-800 bg-slate-950/60 p-3"
                        >
                            <p class="text-xs text-slate-400">{{ new Date(item.at).toLocaleString() }}</p>
                            <p class="mt-1 text-sm text-slate-200">{{ item.method }} | f(x)={{ item.function }}</p>
                            <p class="mt-1 text-xs text-slate-300">{{ historySummary(item) }}, raiz={{ item.root ?? 'N/A' }}</p>
                            <button
                                type="button"
                                class="mt-2 text-xs text-cyan-300 hover:text-cyan-200"
                                @click="loadHistoryItem(item)"
                            >
                                Cargar
                            </button>
                        </div>

                        <p v-if="history.length === 0" class="text-sm text-slate-400">
                            Todavia no hay calculos guardados.
                        </p>
                    </div>
                </aside>
            </div>
        </div>
    </div>
</template>
